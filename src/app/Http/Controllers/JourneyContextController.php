<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\ProductResource;
use App\Services\JourneyContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class JourneyContextController extends Controller
{
    public function __construct(private readonly JourneyContextService $service) {}

    public function show(Request $request): JsonResponse
    {
        abort_if($request->user()->isStaff(), 403);
        $context = $this->service->build($request->user());

        if (($context['continuation']['type'] ?? null) === 'product') {
            $context['continuation']['product'] = (new ProductResource($context['continuation']['product']))->resolve($request);
        }
        $context['discovery'] = collect($context['discovery'])->map(fn (array $candidate) => [
            'product' => (new ProductResource($candidate['product']))->resolve($request),
            'reason' => $candidate['reason'],
        ])->values()->all();

        return response()->json(['data' => $context]);
    }

    public function update(Request $request): JsonResponse
    {
        abort_if($request->user()->isStaff(), 403);
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        $request->user()->update(['personalization_enabled' => $validated['enabled']]);

        return response()->json(['data' => ['enabled' => (bool) $request->user()->personalization_enabled]]);
    }

    public function destroy(Request $request): Response
    {
        abort_if($request->user()->isStaff(), 403);
        $this->service->clearHistory($request->user());

        return response()->noContent();
    }
}
