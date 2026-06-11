<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;

class PaymentGatewayRegistry
{
    /** @var array<string, PaymentGateway> */
    private array $gateways = [];

    public function register(PaymentGateway $gateway): void
    {
        $this->gateways[$gateway->slug()] = $gateway;
    }

    public function get(string $slug): PaymentGateway
    {
        return $this->gateways[$slug]
            ?? throw new \InvalidArgumentException("Unknown payment gateway: {$slug}");
    }
}
