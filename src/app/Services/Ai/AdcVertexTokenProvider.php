<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiServiceUnavailableException;
use Google\Auth\ApplicationDefaultCredentials;
use Google\Auth\FetchAuthTokenInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdcVertexTokenProvider implements VertexTokenProvider
{
    private const SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    private const CACHE_KEY = 'vertex:access_token';

    public function __construct(private ?FetchAuthTokenInterface $credentials = null) {}

    public function getToken(): string
    {
        // Tokens live ~1h; cache for 50 min to stay comfortably inside that window.
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(50), function (): string {
            try {
                $creds = $this->credentials ?? ApplicationDefaultCredentials::getCredentials(self::SCOPE);
                $token = $creds->fetchAuthToken();
            } catch (Throwable $e) {
                Log::error('[AI] vertex token fetch failed', ['error' => $e->getMessage()]);

                throw new AiServiceUnavailableException;
            }

            if (empty($token['access_token'])) {
                Log::error('[AI] vertex token fetch returned no access_token');

                throw new AiServiceUnavailableException;
            }

            return $token['access_token'];
        });
    }
}
