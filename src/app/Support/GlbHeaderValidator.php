<?php

namespace App\Support;

use InvalidArgumentException;

final class GlbHeaderValidator
{
    public const MAX_BYTES = 104_857_600;

    /** @return array{version: int, declared_length: int, actual_length: int} */
    public function validate(string $path): array
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException('GLB path must be an existing regular file.');
        }

        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'glb') {
            throw new InvalidArgumentException('Only .glb files are accepted.');
        }

        $actualLength = filesize($path);
        if ($actualLength === false || $actualLength > self::MAX_BYTES) {
            throw new InvalidArgumentException('GLB exceeds the 100 MiB spike ceiling.');
        }

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new InvalidArgumentException('GLB cannot be opened.');
        }

        try {
            $header = fread($stream, 12);
        } finally {
            fclose($stream);
        }

        if ($header === false || strlen($header) !== 12) {
            throw new InvalidArgumentException('GLB header must contain 12 bytes.');
        }

        $values = unpack('a4magic/Vversion/Vlength', $header);
        if (($values['magic'] ?? null) !== 'glTF') {
            throw new InvalidArgumentException('Invalid GLB magic.');
        }
        if (($values['version'] ?? null) !== 2) {
            throw new InvalidArgumentException('Unsupported GLB version; version 2 is required.');
        }
        if (($values['length'] ?? null) !== $actualLength) {
            throw new InvalidArgumentException('GLB declared length does not match the file length.');
        }

        return ['version' => 2, 'declared_length' => $values['length'], 'actual_length' => $actualLength];
    }
}
