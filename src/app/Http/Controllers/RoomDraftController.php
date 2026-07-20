<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\CreateRoomSceneDTO;
use App\Http\Requests\RoomScene\StoreRoomSceneRequest;
use App\Http\Resources\RoomSceneResource;
use App\Models\RoomDraft;
use App\Models\ProductVariant;
use App\Http\Resources\ProductVariantResource;
use App\Services\RoomSceneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RoomDraftController extends Controller
{
    public function __construct(private readonly RoomSceneService $service) {}

    public function store(StoreRoomSceneRequest $request): JsonResponse
    {
        $token = Str::random(64);
        RoomDraft::create([
            'token_hash' => hash('sha256', $token),
            'payload' => $request->validated(),
            'expires_at' => now()->addDays(30),
        ]);

        // The opaque token is returned once; only its hash is retained server-side.
        return response()->json(['data' => ['token' => $token, 'expires_at' => now()->addDays(30)->toIso8601String()]], 201);
    }

    public function show(string $token): JsonResponse
    {
        $draft = $this->activeDraft($token);

        return response()->json(['data' => $this->presentDraft($draft)]);
    }

    public function update(StoreRoomSceneRequest $request, string $token): JsonResponse
    {
        $draft = $this->activeDraft($token);
        $draft->update(['payload' => $request->validated(), 'expires_at' => now()->addDays(30)]);

        return response()->json(['data' => ['expires_at' => $draft->expires_at->toIso8601String()]]);
    }

    public function claim(Request $request, string $token): JsonResponse
    {
        $scene = DB::transaction(function () use ($request, $token) {
            $draft = RoomDraft::query()
                ->where('token_hash', hash('sha256', $token))
                ->whereNull('claimed_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->firstOrFail();

            $scene = $this->service->create(CreateRoomSceneDTO::fromArray($draft->payload), $request->user());
            // Claim is deliberately one-shot so a leaked continuation link cannot clone a room later.
            $draft->update(['claimed_at' => now()]);

            return $scene;
        });

        return response()->json(['data' => new RoomSceneResource($scene)], 201);
    }

    private function activeDraft(string $token): RoomDraft
    {
        return RoomDraft::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('claimed_at')
            ->where('expires_at', '>', now())
            ->firstOrFail();
    }

    private function presentDraft(RoomDraft $draft): array
    {
        $payload = $draft->payload;
        $variants = ProductVariant::query()
            ->with('product.media.asset')
            ->whereIn('id', collect($payload['items'] ?? [])->pluck('variant_id'))
            ->get()
            ->keyBy('id');

        $payload['id'] = null;
        $payload['items'] = collect($payload['items'] ?? [])->map(function (array $item) use ($variants) {
            $variant = $variants->get((int) $item['variant_id']);

            return [
                'variant' => $variant ? (new ProductVariantResource($variant))->resolve() : null,
                'position' => $item['position'] ?? ['x' => 0, 'y' => 0, 'z' => 0],
                'rotation' => $item['rotation'] ?? ['x' => 0, 'y' => 0, 'z' => 0],
                'scale' => $item['scale'] ?? ['x' => 1, 'y' => 1, 'z' => 1],
            ];
        })->values()->all();

        return $payload;
    }
}
