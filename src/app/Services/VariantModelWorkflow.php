<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ProductVariant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class VariantModelWorkflow
{
    public function __construct(
        private readonly VariantModelStorage $storage,
        private readonly VariantModelStagingTokens $tokens,
        private readonly GlbScaleProcessor $processor,
        private readonly DimensionValidationService $dimensionValidation,
    ) {}

    /** @return array{presigned_url:string,headers:array<string,mixed>,staging_key:string,staging_token:string,expires_at:string} */
    public function presign(ProductVariant $variant): array
    {
        $staging = $this->tokens->create($variant);

        try {
            $upload = $this->storage->temporaryUploadUrl($staging['key'], Carbon::parse($staging['expires_at']));
        } catch (Throwable $e) {
            $this->tokens->forget($staging['token']);
            throw $e;
        }

        return [
            'presigned_url' => $upload['url'],
            'headers' => $upload['headers'],
            'staging_key' => $staging['key'],
            'staging_token' => $staging['token'],
            'expires_at' => $staging['expires_at'],
        ];
    }

    /** @return array{x:float,y:float,z:float} */
    public function measure(ProductVariant $variant, string $token): array
    {
        $staging = $this->validToken($variant, $token);
        $input = $this->temporaryGlbPath('measure-input');

        try {
            $this->storage->copyToLocal($staging['key'], $input);
            $bounds = $this->processor->measure($input);
            $this->tokens->markMeasured($token, $bounds);

            return $bounds;
        } finally {
            File::delete($input);
        }
    }

    /**
     * @param  array{width:string,height:string,depth:string}  $axisMap
     * @return array{scale_factor:float,width_cm:float,height_cm:float,depth_cm:float,warnings:list<string>,variant?:ProductVariant}
     */
    public function confirm(
        ProductVariant $routeVariant,
        string $token,
        array $axisMap,
        string $referenceDimension,
        float $referenceValueCm,
        bool $confirmed,
    ): array {
        $newlyUploadedKey = null;
        $input = null;
        $output = null;
        $committed = false;

        try {
            $result = DB::transaction(function () use (
                $routeVariant,
                $token,
                $axisMap,
                $referenceDimension,
                $referenceValueCm,
                $confirmed,
                &$newlyUploadedKey,
                &$input,
                &$output,
            ): array {
                // The token is re-read only after the row lock is held. A second
                // confirmation therefore observes the token consumed by the first.
                $variant = ProductVariant::query()
                    ->with('product.category')
                    ->lockForUpdate()
                    ->findOrFail($routeVariant->id);
                $staging = $this->validToken($variant, $token, mustBeMeasured: true);
                $bounds = $staging['bounds'];
                $referenceAxis = $axisMap[$referenceDimension];
                $factor = ($referenceValueCm / 100) / (float) $bounds[$referenceAxis];
                $dimensions = [
                    'width_cm' => (float) $bounds[$axisMap['width']] * $factor * 100,
                    'height_cm' => (float) $bounds[$axisMap['height']] * $factor * 100,
                    'depth_cm' => (float) $bounds[$axisMap['depth']] * $factor * 100,
                ];
                $warnings = $this->dimensionValidation->warnings(
                    $variant->product->category->slug,
                    $dimensions['width_cm'],
                    $dimensions['height_cm'],
                    $dimensions['depth_cm'],
                    $factor,
                );
                $preview = [
                    'scale_factor' => $factor,
                    ...$dimensions,
                    'warnings' => $warnings,
                ];

                if (! $confirmed) {
                    return $preview;
                }

                $input = $this->temporaryGlbPath('confirm-input');
                $output = $this->temporaryGlbPath('confirm-output');
                $this->storage->copyToLocal($staging['key'], $input);
                $this->processor->bake($input, $output, $factor);
                // Re-open the bytes written to disk. This intentionally does not
                // trust the in-memory document used by the bake process.
                $outputBounds = $this->processor->measure($output);
                $this->assertBakedBounds($bounds, $outputBounds, $factor);

                $hash = hash_file('sha256', $output);
                if ($hash === false) {
                    throw new \RuntimeException('Không thể tạo mã kiểm tra cho mô hình đã bake.');
                }
                $newlyUploadedKey = sprintf('models/variants/%d/%s-scaled.glb', $variant->id, $hash);
                $this->storage->putImmutable($newlyUploadedKey, $output);

                $previousKey = $variant->model_3d_key;
                $variant->update([
                    'model_3d_key' => $newlyUploadedKey,
                    'model_3d_url' => $this->storage->publicUrl($newlyUploadedKey),
                    'model_source_bounds' => $bounds,
                    'model_axis_map' => $axisMap,
                    'model_reference_dimension' => $referenceDimension,
                    'model_reference_axis' => $referenceAxis,
                    'model_reference_value_cm' => $referenceValueCm,
                    'model_scale_factor' => $factor,
                    ...$dimensions,
                    'model_scaled_at' => now(),
                ]);

                // Consume while the row lock is still held. A duplicate request
                // waiting on lockForUpdate cannot reuse the token after this point.
                $this->tokens->forget($token);

                return [
                    ...$preview,
                    'variant' => $variant->fresh(),
                    'staging_key' => $staging['key'],
                    'previous_key' => $previousKey,
                ];
            });
            $committed = true;

            if ($confirmed) {
                $this->safeDelete($result['staging_key']);
                if (
                    is_string($result['previous_key'])
                    && str_starts_with($result['previous_key'], 'models/variants/')
                    && $result['previous_key'] !== $newlyUploadedKey
                ) {
                    $this->safeDelete($result['previous_key']);
                }
                unset($result['staging_key'], $result['previous_key']);
            }

            return $result;
        } catch (Throwable $e) {
            if (! $committed && $newlyUploadedKey !== null) {
                $this->safeDelete($newlyUploadedKey);
            }
            throw $e;
        } finally {
            if ($input !== null) {
                File::delete($input);
            }
            if ($output !== null) {
                File::delete($output);
            }
        }
    }

    /** @return array<string,mixed> */
    private function validToken(ProductVariant $variant, string $token, bool $mustBeMeasured = false): array
    {
        $payload = $this->tokens->get($variant, $token, $mustBeMeasured);
        if ($payload === null) {
            throw ValidationException::withMessages([
                'staging_token' => $mustBeMeasured
                    ? 'Phiên tải mô hình chưa được đo, đã hết hạn hoặc không thuộc biến thể này.'
                    : 'Phiên tải mô hình đã hết hạn hoặc không thuộc biến thể này.',
            ]);
        }

        return $payload;
    }

    /**
     * @param  array{x:float,y:float,z:float}  $source
     * @param  array{x:float,y:float,z:float}  $actual
     */
    private function assertBakedBounds(array $source, array $actual, float $factor): void
    {
        foreach (['x', 'y', 'z'] as $axis) {
            $expected = (float) $source[$axis] * $factor;
            $tolerance = max($expected * 0.001, 0.001); // 0.1% or 1 mm.
            if (abs((float) $actual[$axis] - $expected) > $tolerance) {
                throw ValidationException::withMessages([
                    'model' => sprintf(
                        'Kích thước mô hình sau khi bake không khớp ở trục %s.',
                        strtoupper($axis),
                    ),
                ]);
            }
        }
    }

    private function temporaryGlbPath(string $prefix): string
    {
        $directory = storage_path('app/tmp/model-scale');
        File::ensureDirectoryExists($directory);

        return $directory.'/'.$prefix.'-'.Str::uuid().'.glb';
    }

    private function safeDelete(string $key): void
    {
        try {
            $this->storage->delete($key);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
