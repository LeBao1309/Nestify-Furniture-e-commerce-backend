<?php

namespace Tests\Unit\Support;

use App\Support\GlbHeaderValidator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class GlbHeaderValidatorTest extends TestCase
{
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            @unlink($path);
        }
    }

    public function test_accepts_glb_v2_with_matching_declared_length(): void
    {
        $result = (new GlbHeaderValidator)->validate($this->fixture('valid.glb'));
        $this->assertSame(['version' => 2, 'declared_length' => 19, 'actual_length' => 19], $result);
    }

    public function test_rejects_invalid_magic(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid GLB magic');
        (new GlbHeaderValidator)->validate($this->fixture('magic.glb', 'nope'));
    }

    public function test_rejects_unsupported_version(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported GLB version');
        (new GlbHeaderValidator)->validate($this->fixture('version.glb', version: 1));
    }

    public function test_rejects_declared_length_mismatch(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('declared length');
        (new GlbHeaderValidator)->validate($this->fixture('length.glb', declaredLength: 999));
    }

    public function test_rejects_non_glb_extension(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GlbHeaderValidator)->validate($this->fixture('invalid.bin'));
    }

    private function fixture(string $name, string $magic = 'glTF', int $version = 2, ?int $declaredLength = null): string
    {
        $path = sys_get_temp_dir().'/nestify-spike-'.bin2hex(random_bytes(4)).'-'.$name;
        $body = 'fixture';
        file_put_contents($path, $magic.pack('V', $version).pack('V', $declaredLength ?? 12 + strlen($body)).$body);
        $this->paths[] = $path;

        return $path;
    }
}
