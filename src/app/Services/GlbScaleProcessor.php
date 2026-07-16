<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ModelProcessingException;
use App\Support\GlbHeaderValidator;
use Illuminate\Support\Facades\Process;

class GlbScaleProcessor
{
    public function __construct(private readonly GlbHeaderValidator $headerValidator) {}

    /** @return array{x:float,y:float,z:float} */
    public function measure(string $path): array
    {
        $this->headerValidator->validate($path);

        return $this->run(['measure', $path]);
    }

    /** @return array{x:float,y:float,z:float} */
    public function bake(string $inputPath, string $outputPath, float $factor): array
    {
        $bounds = $this->run(['bake', $inputPath, $outputPath, (string) $factor]);
        $this->headerValidator->validate($outputPath);

        return $bounds;
    }

    /** @param list<string> $arguments
     * @return array{x:float,y:float,z:float}
     */
    private function run(array $arguments): array
    {
        $script = base_path('scripts/model-pipeline/model-scale.mjs');
        $result = Process::timeout(120)->run(['node', $script, ...$arguments]);
        if ($result->failed()) {
            throw new ModelProcessingException(trim($result->errorOutput()) ?: 'Không thể xử lý mô hình GLB.');
        }

        $decoded = json_decode(trim($result->output()), true);
        $bounds = $decoded['bounds'] ?? null;
        if (! is_array($bounds)) {
            throw new ModelProcessingException('Công cụ GLB không trả về kích thước hợp lệ.');
        }

        foreach (['x', 'y', 'z'] as $axis) {
            $value = $bounds[$axis] ?? null;
            if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value <= 0) {
                throw new ModelProcessingException('Mô hình có bounding box rỗng hoặc không hợp lệ.');
            }
            $bounds[$axis] = (float) $value;
        }

        return $bounds;
    }
}
