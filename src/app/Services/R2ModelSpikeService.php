<?php

namespace App\Services;

use App\Support\GlbHeaderValidator;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

final class R2ModelSpikeService
{
    public function __construct(private readonly GlbHeaderValidator $validator) {}

    /** @return array{key: string, url: string, bytes: int, content_type: string} */
    public function upload(string $path, ?string $prefix = null): array
    {
        $header = $this->validator->validate($path);
        $baseUrl = rtrim((string) config('filesystems.disks.r2.url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('R2_PUBLIC_BASE_URL is not configured.');
        }

        $prefix = trim($prefix ?: 'spikes/models', '/');
        if ($prefix === '' || preg_match('#(^|/)\.\.?(/|$)#', $prefix) || ! preg_match('#^[A-Za-z0-9/_-]+$#', $prefix)) {
            throw new InvalidArgumentException('The logical prefix contains unsafe characters.');
        }

        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new RuntimeException('Unable to hash GLB.');
        }
        $key = $prefix.'/'.$hash.'-'.bin2hex(random_bytes(8)).'.glb';
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to open GLB for upload.');
        }

        try {
            $written = $this->disk()->put($key, $stream, [
                'ContentType' => 'model/gltf-binary',
                'CacheControl' => 'public, max-age=31536000, immutable',
            ]);
        } finally {
            fclose($stream);
        }
        if (! $written) {
            throw new RuntimeException('R2 upload failed.');
        }

        $encodedKey = implode('/', array_map('rawurlencode', explode('/', $key)));

        return ['key' => $key, 'url' => $baseUrl.'/'.$encodedKey, 'bytes' => $header['actual_length'], 'content_type' => 'model/gltf-binary'];
    }

    public function delete(string $key): void
    {
        if (! $this->disk()->delete($key)) {
            throw new RuntimeException('R2 cleanup failed.');
        }
    }

    protected function disk(): FilesystemAdapter
    {
        return Storage::disk('r2');
    }
}
