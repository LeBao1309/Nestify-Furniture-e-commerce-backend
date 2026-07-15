<?php

namespace Tests\Unit\Services;

use App\Services\R2ModelSpikeService;
use App\Support\GlbHeaderValidator;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class R2ModelSpikeServiceTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().'/nestify-service-spike.glb';
        $body = 'fixture';
        file_put_contents($this->path, 'glTF'.pack('V', 2).pack('V', 12 + strlen($body)).$body);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        parent::tearDown();
    }

    public function test_uses_separate_endpoint_and_public_url_configuration(): void
    {
        $this->assertNotSame(config('filesystems.disks.r2.endpoint'), config('filesystems.disks.r2.url'));
        $this->assertTrue(config('filesystems.disks.r2.throw'));
    }

    public function test_uploads_with_glb_metadata_and_collision_resistant_key(): void
    {
        config(['filesystems.disks.r2.url' => 'https://assets.example.test']);
        $disk = Mockery::mock(FilesystemAdapter::class);
        $keys = [];
        $disk->shouldReceive('put')->twice()->withArgs(function ($key, $stream, $options) use (&$keys) {
            $keys[] = $key;

            return is_resource($stream) && $options['ContentType'] === 'model/gltf-binary' && str_contains($options['CacheControl'], 'immutable');
        })->andReturnTrue();
        Storage::shouldReceive('disk')->twice()->with('r2')->andReturn($disk);
        $service = new R2ModelSpikeService(new GlbHeaderValidator);
        $first = $service->upload($this->path);
        $second = $service->upload($this->path);

        $this->assertStringStartsWith('https://assets.example.test/spikes/models/', $first['url']);
        $this->assertSame('model/gltf-binary', $first['content_type']);
        $this->assertNotSame($keys[0], $keys[1]);
    }

    public function test_storage_failure_is_observable(): void
    {
        config(['filesystems.disks.r2.url' => 'https://assets.example.test']);
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andThrow(new RuntimeException('provider unavailable'));
        Storage::shouldReceive('disk')->once()->with('r2')->andReturn($disk);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('provider unavailable');
        (new R2ModelSpikeService(new GlbHeaderValidator))->upload($this->path);
    }
}
