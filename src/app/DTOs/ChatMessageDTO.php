<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Http\Requests\Chatbot\ChatRequest;

final readonly class ChatMessageDTO
{
    public function __construct(
        public string $message,
        public array $history,
    ) {}

    public static function fromRequest(ChatRequest $request): self
    {
        return new self(
            message: $request->validated('message'),
            history: $request->validated('history', []),
        );
    }
}
