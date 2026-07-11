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
        public ?string $idempotencyKey = null,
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
            idempotencyKey: $request->validated('idempotency_key'),
        );
    }

    /**
     * Fingerprint the normalized business payload rather than the raw JSON bytes so
     * harmless representation differences (e.g. numeric strings) replay safely.
     */
    public function idempotencyFingerprint(): string
    {
        return hash('sha256', (string) json_encode([
            'address_id'     => $this->addressId,
            'voucher_code'   => $this->voucherCode,
            'source'         => $this->source,
            'scene_id'       => $this->sceneId,
            'notes'          => $this->notes,
            'payment_method' => $this->paymentMethod,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }
}
