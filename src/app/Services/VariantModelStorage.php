<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class VariantModelStorage
{
    /** @return array{url:string,headers:array<string,mixed>} */
    public function temporaryUploadUrl(string $key, \DateTimeInterface $expiresAt): array
    {
        return $this->disk()->temporaryUploadUrl($key, $expiresAt, [
            'ContentType' => 'model/gltf-binary',
        ]);
    }

    public function copyToLocal(string $key, string $localPath): void
    {
        $input = $this->disk()->readStream($key);
        if (! is_resource($input)) {
            throw new RuntimeException('Unable to read staged model from R2.');
        }

        $output = fopen($localPath, 'wb');
        if ($output === false) {
            fclose($input);
            throw new RuntimeException('Unable to create local model file.');
        }

        try {
            stream_copy_to_stream($input, $output);
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    public function putImmutable(string $key, string $localPath): void
    {
        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to read baked model.');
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
            throw new RuntimeException('Unable to upload baked model to R2.');
        }
    }

    public function delete(string $key): void
    {
        $this->disk()->delete($key);
    }

    public function publicUrl(string $key): string
    {
        $baseUrl = rtrim((string) config('filesystems.disks.r2.url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('R2_PUBLIC_BASE_URL is not configured.');
        }

        return $baseUrl.'/'.implode('/', array_map('rawurlencode', explode('/', $key)));
    }

    protected function disk(): FilesystemAdapter
    {
        return Storage::disk('r2');
    }
}
