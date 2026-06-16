<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Payment\StripeGateway;
use Illuminate\Http\Request;
use Tests\TestCase;

class StripeGatewayTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';

    private string $payload = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_1"}}}';

    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.stripe.webhook_secret' => self::SECRET]);
        config(['payment.stripe.webhook_tolerance' => 300]);
    }

    private function requestWithSignature(int $timestamp, ?string $signature = null): Request
    {
        $signature ??= hash_hmac('sha256', "{$timestamp}.{$this->payload}", self::SECRET);
        $header = "t={$timestamp},v1={$signature}";

        return Request::create(
            '/api/webhooks/payment/stripe',
            'POST',
            [],
            [],
            [],
            ['HTTP_STRIPE_SIGNATURE' => $header, 'CONTENT_TYPE' => 'application/json'],
            $this->payload,
        );
    }

    public function test_accepts_a_valid_recent_signature(): void
    {
        $gateway = new StripeGateway();

        $this->assertTrue($gateway->verifyCallback($this->requestWithSignature(time())));
    }

    public function test_rejects_a_replayed_old_timestamp_even_with_valid_signature(): void
    {
        $gateway = new StripeGateway();

        // Correctly signed, but the timestamp is well outside the 300s tolerance.
        $oldTimestamp = time() - 1000;

        $this->assertFalse($gateway->verifyCallback($this->requestWithSignature($oldTimestamp)));
    }

    public function test_rejects_a_tampered_signature(): void
    {
        $gateway = new StripeGateway();

        $this->assertFalse($gateway->verifyCallback($this->requestWithSignature(time(), 'deadbeef')));
    }
}
