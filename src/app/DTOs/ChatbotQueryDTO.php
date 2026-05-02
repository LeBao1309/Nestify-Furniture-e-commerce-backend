<?php
namespace App\DTOs;
final readonly class ChatbotQueryDTO
{
    public function __construct(
        public string $query,
        public string $sessionId,
    ) {}
}
