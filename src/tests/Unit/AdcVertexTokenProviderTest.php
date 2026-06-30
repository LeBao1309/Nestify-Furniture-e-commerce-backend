<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Ai\AdcVertexTokenProvider;
use Google\Auth\FetchAuthTokenInterface;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AdcVertexTokenProviderTest extends TestCase
{
    public function test_it_returns_the_access_token_and_caches_it(): void
    {
        Cache::flush();
        $calls = 0;
        $creds = new class($calls) implements FetchAuthTokenInterface {
            public function __construct(public int &$calls) {}
            public function fetchAuthToken(?callable $httpHandler = null): array
            {
                $this->calls++;

                return ['access_token' => 'abc123', 'expires_in' => 3600];
            }
            public function getCacheKey() { return 'x'; }
            public function getLastReceivedToken() { return null; }
        };

        $provider = new AdcVertexTokenProvider($creds);

        $this->assertSame('abc123', $provider->getToken());
        $this->assertSame('abc123', $provider->getToken()); // second call hits cache
        $this->assertSame(1, $calls); // underlying credentials fetched only once
    }
}
