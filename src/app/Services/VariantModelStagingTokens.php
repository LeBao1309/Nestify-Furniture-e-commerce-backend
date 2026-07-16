<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ProductVariant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class VariantModelStagingTokens
{
    public const TTL_MINUTES = 30;

    /** @return array{token:string,key:string,expires_at:string} */
    public function create(ProductVariant $variant): array
    {
        $token = Str::random(64);
        $key = sprintf('models/staging/%d/%s.glb', $variant->id, (string) Str::uuid());
        $expiresAt = now()->addMinutes(self::TTL_MINUTES);

        Cache::put($this->cacheKey($token), [
            'variant_id' => $variant->id,
            'key' => $key,
            'expires_at' => $expiresAt->toIso8601String(),
            'bounds' => null,
            'measured' => false,
        ], $expiresAt);

        return ['token' => $token, 'key' => $key, 'expires_at' => $expiresAt->toIso8601String()];
    }

    /** @return array<string,mixed>|null */
    public function get(ProductVariant $variant, string $token, bool $mustBeMeasured = false): ?array
    {
        $payload = Cache::get($this->cacheKey($token));
        if (! is_array($payload) || (int) ($payload['variant_id'] ?? 0) !== $variant->id) {
            return null;
        }
        if (now()->greaterThanOrEqualTo($payload['expires_at'] ?? now()->subSecond())) {
            $this->forget($token);

            return null;
        }
        if ($mustBeMeasured && ($payload['measured'] ?? false) !== true) {
            return null;
        }

        return $payload;
    }

    /** @param array{x:float,y:float,z:float} $bounds */
    public function markMeasured(string $token, array $bounds): void
    {
        $payload = Cache::get($this->cacheKey($token));
        if (! is_array($payload)) {
            return;
        }
        $payload['bounds'] = $bounds;
        $payload['measured'] = true;
        Cache::put($this->cacheKey($token), $payload, $payload['expires_at']);
    }

    public function forget(string $token): void
    {
        Cache::forget($this->cacheKey($token));
    }

    private function cacheKey(string $token): string
    {
        return 'variant-model-staging:'.$token;
    }
}
