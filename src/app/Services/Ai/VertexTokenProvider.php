<?php

declare(strict_types=1);

namespace App\Services\Ai;

interface VertexTokenProvider
{
    /** Returns a valid OAuth2 access token for Vertex AI (scope cloud-platform). */
    public function getToken(): string;
}
