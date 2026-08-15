<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\ProductVariant;
use Illuminate\Contracts\Validation\Validator;

final class RoomGeometryValidator
{
    /** @param array<int, array<string, mixed>> $items @param array<int, array<string, mixed>> $obstacles */
    public static function validate(Validator $validator, float $width, float $depth, array $items, array $obstacles): void
    {
        $rects = [];
        $variants = ProductVariant::query()
            ->whereIn('id', collect($items)->pluck('variant_id')->filter()->unique())
            ->get()->keyBy('id');

        foreach ($items as $index => $item) {
            $position = $item['position'] ?? [];
            $x = (float) ($position['x'] ?? 0);
            $y = (float) ($position['y'] ?? 0);
            $z = (float) ($position['z'] ?? 0);

            if (abs($y) > 0.000001) {
                $validator->errors()->add("items.$index.position.y", 'Nội thất phải được đặt trên mặt sàn (y = 0).');
            }

            $variant = $variants->get($item['variant_id'] ?? null);
            $confirmed = $variant?->model_scaled_at && $variant->width_cm && $variant->depth_cm;
            $itemWidth = $confirmed ? (float) $variant->width_cm / 100 : 0.0;
            $itemDepth = $confirmed ? (float) $variant->depth_cm / 100 : 0.0;
            [$halfX, $halfZ] = self::rotatedHalfExtents($itemWidth, $itemDepth, (float) data_get($item, 'rotation.y', 0));

            if (abs($x) + $halfX > $width / 2 + 0.000001 || abs($z) + $halfZ > $depth / 2 + 0.000001) {
                $validator->errors()->add("items.$index.position", 'Nội thất phải nằm hoàn toàn bên trong phòng.');
            }

            if ($confirmed) {
                $rects[] = ['key' => "items.$index.position", 'x' => $x, 'z' => $z, 'half_x' => $halfX, 'half_z' => $halfZ];
            }
        }

        foreach ($obstacles as $index => $obstacle) {
            $x = (float) ($obstacle['x'] ?? 0);
            $z = (float) ($obstacle['z'] ?? 0);
            [$halfX, $halfZ] = self::rotatedHalfExtents(
                (float) ($obstacle['width'] ?? 0),
                (float) ($obstacle['depth'] ?? 0),
                (float) ($obstacle['rotation'] ?? 0),
            );

            if (abs($x) + $halfX > $width / 2 + 0.000001 || abs($z) + $halfZ > $depth / 2 + 0.000001) {
                $validator->errors()->add("obstacles.$index", 'Vùng cản phải nằm hoàn toàn bên trong phòng.');
            }
            $rects[] = ['key' => "obstacles.$index", 'x' => $x, 'z' => $z, 'half_x' => $halfX, 'half_z' => $halfZ];
        }

        for ($i = 0; $i < count($rects); $i++) {
            for ($j = $i + 1; $j < count($rects); $j++) {
                if (self::overlaps($rects[$i], $rects[$j])) {
                    $validator->errors()->add($rects[$j]['key'], 'Nội thất và vùng cản không được chồng lấn nhau.');
                }
            }
        }
    }

    /** @return array{float, float} */
    private static function rotatedHalfExtents(float $width, float $depth, float $angle): array
    {
        $cos = abs(cos($angle));
        $sin = abs(sin($angle));
        return [($width * $cos + $depth * $sin) / 2, ($width * $sin + $depth * $cos) / 2];
    }

    /** @param array<string, float|string> $a @param array<string, float|string> $b */
    private static function overlaps(array $a, array $b): bool
    {
        return abs((float) $a['x'] - (float) $b['x']) < (float) $a['half_x'] + (float) $b['half_x'] - 0.000001
            && abs((float) $a['z'] - (float) $b['z']) < (float) $a['half_z'] + (float) $b['half_z'] - 0.000001;
    }
}
