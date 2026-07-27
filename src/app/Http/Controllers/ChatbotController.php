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

        $result = $this->service->chat($dto->message, $request->user(), $dto->history);

        return response()->json(['data' => $result]);
    }
}
