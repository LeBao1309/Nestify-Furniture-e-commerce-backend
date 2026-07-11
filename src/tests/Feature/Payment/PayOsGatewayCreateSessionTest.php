<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use App\Exceptions\GatewayUnavailableException;
use App\Models\Order;
use App\Models\User;
use App\Services\Payment\PayOsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regression for bug #4 (test-green-not-working): the production checkout returned
 * payment_url = null because createSession sent NO `signature` to PayOS (PayOS
 * requires an HMAC-SHA256 checksum over the 5 ordered fields) and only checked the
 * HTTP status — PayOS reports business errors with HTTP 200 + a `code` in the body,
 * so a rejected request silently produced a null checkoutUrl instead of throwing.
 *
 * The existing CreatePaymentSessionTest mocked the gateway entirely, so the real
 * HTTP contract was never exercised. This test fakes the PayOS HTTP endpoint and
 * asserts the outgoing signature + body-level error handling.
 */
class PayOsGatewayCreateSessionTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://api-merchant.payos.vn/v2/payment-requests';

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payment.payos.client_id', 'client-test');
        config()->set('payment.payos.api_key', 'api-test');
        config()->set('payment.payos.checksum_key', 'checksum-secret');

        $customer = User::factory()->verified()->create();
        $this->order = Order::factory()->create([
            'user_id' => $customer->id,
            'total'   => '500000.00',
        ]);
    }

    public function test_request_includes_correct_payos_signature(): void
    {
        Http::fake([
            self::ENDPOINT => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => ['checkoutUrl' => 'https://pay.payos.vn/web/abc123'],
            ], 200),
        ]);

        $returnUrl = 'https://example.com/checkout/return?order_id='.$this->order->id;
        $result = (new PayOsGateway())->createSession($this->order, $returnUrl);

        $this->assertSame('https://pay.payos.vn/web/abc123', $result['payment_url']);

        $amount    = (int) $this->order->total;
        $orderCode = $this->order->id;
        // payOS appends its documented `cancel`/`status` return parameters. Passing
        // the original URL preserves the existing order_id query parameter instead
        // of producing `?order_id=1?status=cancelled`.
        $cancelUrl = $returnUrl;
        $desc      = "Don hang #{$orderCode}";

        // PayOS create-link signature: the 5 required fields, alphabetically ordered.
        $signedString = "amount={$amount}&cancelUrl={$cancelUrl}&description={$desc}"
            ."&orderCode={$orderCode}&returnUrl={$returnUrl}";
        $expected = hash_hmac('sha256', $signedString, 'checksum-secret');

        Http::assertSent(function (ClientRequest $request) use ($expected, $returnUrl) {
            $body = $request->data();

            return $request->url() === self::ENDPOINT
                && ($body['signature'] ?? null) === $expected
                && ($body['returnUrl'] ?? null) === $returnUrl
                && ($body['cancelUrl'] ?? null) === $returnUrl;
        });
    }

    public function test_throws_when_payos_returns_business_error_with_http_200(): void
    {
        // PayOS reports rejections as HTTP 200 + a non-"00" code (no checkoutUrl).
        Http::fake([
            self::ENDPOINT => Http::response([
                'code' => '20',
                'desc' => 'Invalid signature',
                'data' => null,
            ], 200),
        ]);

        $this->expectException(GatewayUnavailableException::class);

        (new PayOsGateway())->createSession($this->order, 'https://example.com/return');
    }

    public function test_throws_when_checkout_url_missing(): void
    {
        Http::fake([
            self::ENDPOINT => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => [],
            ], 200),
        ]);

        $this->expectException(GatewayUnavailableException::class);

        (new PayOsGateway())->createSession($this->order, 'https://example.com/return');
    }

    public function test_throws_on_http_failure(): void
    {
        Http::fake([
            self::ENDPOINT => Http::response(['desc' => 'server down'], 500),
        ]);

        $this->expectException(GatewayUnavailableException::class);

        (new PayOsGateway())->createSession($this->order, 'https://example.com/return');
    }

    public function test_converts_a_transport_connection_failure_to_gateway_unavailable(): void
    {
        Http::fake([
            self::ENDPOINT => Http::failedConnection('connection timed out'),
        ]);

        $this->expectException(GatewayUnavailableException::class);

        (new PayOsGateway())->createSession($this->order, 'https://example.com/return');
    }
}
