<?php

declare(strict_types=1);

namespace App\Services;

class DimensionValidationService
{
    /**
     * @return list<string>
     */
    public function warnings(
        string $categorySlug,
        float $widthCm,
        float $heightCm,
        float $depthCm,
        float $scaleFactor,
    ): array {
        $ranges = config("furniture_dimensions.categories.{$categorySlug}")
            ?? config('furniture_dimensions.default');
        $categoryName = $ranges['name'];
        $warnings = [];

        $dimensions = [
            'width_cm' => ['label' => 'Chiều rộng', 'value' => $widthCm],
            'height_cm' => ['label' => 'Chiều cao', 'value' => $heightCm],
            'depth_cm' => ['label' => 'Chiều sâu', 'value' => $depthCm],
        ];

        foreach ($dimensions as $key => $dimension) {
            [$min, $max] = $ranges[$key];
            if ($dimension['value'] < $min || $dimension['value'] > $max) {
                $warnings[] = sprintf(
                    '%s %s cm nằm ngoài khoảng thường gặp %s-%s cm của %s.',
                    $dimension['label'],
                    $this->number($dimension['value']),
                    $this->number((float) $min),
                    $this->number((float) $max),
                    $categoryName,
                );
            }
        }

        if ($scaleFactor < 0.05 || $scaleFactor > 20) {
            $warnings[] = sprintf(
                'Hệ số tỉ lệ %s nằm ngoài khoảng kiểm tra thông thường 0.05-20.',
                $this->number($scaleFactor, 8),
            );
        }

        foreach ($dimensions as $dimension) {
            if ($dimension['value'] < 1 || $dimension['value'] > 1000) {
                $warnings[] = sprintf(
                    '%s %s cm nằm ngoài giới hạn an toàn chung 1-1000 cm.',
                    $dimension['label'],
                    $this->number($dimension['value']),
                );
            }
        }

        $values = [$widthCm, $heightCm, $depthCm];
        $smallest = min($values);
        $largest = max($values);
        if ($smallest > 0 && $largest / $smallest > 20) {
            $warnings[] = sprintf(
                'Tỉ lệ giữa chiều lớn nhất và nhỏ nhất là %s:1, vượt ngưỡng kiểm tra 20:1.',
                $this->number($largest / $smallest),
            );
        }

        return $warnings;
    }

    private function number(float $value, int $precision = 2): string
    {
        return rtrim(rtrim(number_format($value, $precision, '.', ''), '0'), '.');
    }
}
