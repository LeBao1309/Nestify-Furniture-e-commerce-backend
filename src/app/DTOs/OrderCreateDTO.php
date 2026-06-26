<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Http\Requests\Order\CreateOrderRequest;

final readonly class OrderCreateDTO
{
    public function __construct(
        public int     $addressId,
        public ?string $voucherCode,
        public string  $source,
        public ?int    $sceneId = null,
        public ?string $notes = null,
        public string  $paymentMethod = 'payos',
    ) {}

    public static function fromRequest(CreateOrderRequest $request): self
    {
        return new self(
            addressId:     (int) $request->validated('address_id'),
            voucherCode:   $request->validated('voucher_code'),
            source:        $request->validated('source'),
            sceneId:       $request->validated('scene_id') ? (int) $request->validated('scene_id') : null,
            notes:         $request->validated('notes'),
            paymentMethod: $request->validated('payment_method') ?? 'payos',
        );
    }
}
