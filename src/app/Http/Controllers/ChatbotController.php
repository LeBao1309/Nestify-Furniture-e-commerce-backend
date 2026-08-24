<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\ChatMessageDTO;
use App\Http\Requests\Chatbot\ChatRequest;
use App\Services\ChatbotService;
use Illuminate\Http\JsonResponse;

class ChatbotController extends Controller
{
    public function __construct(
        private readonly ChatbotService $service,
    ) {}

    public function chat(ChatRequest $request): JsonResponse
    {
        $dto = ChatMessageDTO::fromRequest($request);

        // The route is public, but a valid bearer token may still identify a customer.
        // Never trust a client-provided user id; Sanctum is the only optional identity source.
        $user = $request->user('sanctum');
        $guestKey = 'guest:'.hash('sha256', (string) $request->ip());
        $result = $this->service->chat($dto->message, $user, $dto->history, $guestKey);

        return response()->json(['data' => $result]);
    }
}
