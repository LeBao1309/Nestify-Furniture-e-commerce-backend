<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class VertexConfigTest extends TestCase
{
    public function test_vertex_config_has_expected_defaults(): void
    {
        $config = require __DIR__.'/../../config/services.php';

        $this->assertSame('asia-southeast1', $config['vertex']['location']);
        $this->assertSame('gemini-2.0-flash', $config['vertex']['chat_model']);
        $this->assertSame('gemini-embedding-001', $config['vertex']['embed_model']);
        $this->assertSame(1536, $config['vertex']['embed_dimensions']);
    }
}
