<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Http\Requests\Payment\CreatePaymentSessionRequest;

final readonly class PaymentSessionDTO
{
    public function __construct(
        public int    $orderId,
        public string $gateway,
        public string $returnUrl,
    ) {}

    public static function fromRequest(CreatePaymentSessionRequest $request, int $orderId): self
    {
        return new self(
            orderId:   $orderId,
            gateway:   $request->validated('gateway'),
            returnUrl: $request->validated('return_url'),
        );
    }
}
