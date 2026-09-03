<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ConfigurePayosWebhookCommand extends Command
{
    protected $signature = 'payments:configure-payos-webhook';

    protected $description = 'Register and verify the configured Nestify webhook URL with PayOS';

    public function handle(): int
    {
        $webhookUrl = (string) config('payment.payos.webhook_url');
        if ($webhookUrl === '' || ! filter_var($webhookUrl, FILTER_VALIDATE_URL)) {
            $this->error('PAYOS_WEBHOOK_URL is missing or invalid.');

            return self::FAILURE;
        }

        try {
            $response = Http::timeout(15)->withHeaders([
                'x-client-id' => config('payment.payos.client_id'),
                'x-api-key' => config('payment.payos.api_key'),
            ])->post('https://api-merchant.payos.vn/confirm-webhook', [
                'webhookUrl' => $webhookUrl,
            ]);
        } catch (ConnectionException $exception) {
            $this->error('Cannot reach PayOS: '.$exception->getMessage());

            return self::FAILURE;
        }

        if ($response->failed() || $response->json('code') !== '00') {
            $this->error(sprintf(
                'PayOS rejected webhook registration (HTTP %d, code %s): %s',
                $response->status(),
                (string) $response->json('code', 'unknown'),
                (string) $response->json('desc', 'unknown error'),
            ));

            return self::FAILURE;
        }

        $this->info('PayOS webhook confirmed: '.$webhookUrl);

        return self::SUCCESS;
    }
}
