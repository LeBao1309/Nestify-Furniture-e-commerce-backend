<?php
namespace App\DTOs;
final readonly class OrderCreateDTO
{
    public function __construct(
        public int    $addressId,
        public ?string $voucherCode,
        public string  $source,
        public ?int    $sceneId = null,
    ) {}
}
