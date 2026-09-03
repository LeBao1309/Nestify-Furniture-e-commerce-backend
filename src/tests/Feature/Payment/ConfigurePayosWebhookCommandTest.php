<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfigurePayosWebhookCommandTest extends TestCase
{
    public function test_it_registers_the_configured_webhook_with_payos(): void
    {
        config([
            'payment.payos.client_id' => 'client-test',
            'payment.payos.api_key' => 'api-test',
            'payment.payos.webhook_url' => 'https://api.nestify.asia/api/webhooks/payment/payos',
        ]);
        Http::fake([
            'https://api-merchant.payos.vn/confirm-webhook' => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => ['webhookUrl' => 'https://api.nestify.asia/api/webhooks/payment/payos'],
            ]),
        ]);

        $this->artisan('payments:configure-payos-webhook')
            ->expectsOutput('PayOS webhook confirmed: https://api.nestify.asia/api/webhooks/payment/payos')
            ->assertSuccessful();

        Http::assertSent(fn ($request) => $request->url() === 'https://api-merchant.payos.vn/confirm-webhook'
            && $request['webhookUrl'] === 'https://api.nestify.asia/api/webhooks/payment/payos'
            && $request->hasHeader('x-client-id', 'client-test')
            && $request->hasHeader('x-api-key', 'api-test'));
    }

    public function test_it_fails_clearly_when_payos_rejects_registration(): void
    {
        config(['payment.payos.webhook_url' => 'https://api.nestify.asia/api/webhooks/payment/payos']);
        Http::fake([
            'https://api-merchant.payos.vn/confirm-webhook' => Http::response([
                'code' => '20',
                'desc' => 'Webhook URL invalid',
            ], 400),
        ]);

        $this->artisan('payments:configure-payos-webhook')
            ->expectsOutputToContain('PayOS rejected webhook registration')
            ->assertFailed();
    }
}
