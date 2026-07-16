<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'model_3d_key',
            'model_source_bounds',
            'model_axis_map',
            'model_reference_dimension',
            'model_reference_axis',
            'model_reference_value_cm',
            'model_scale_factor',
            'width_cm',
            'height_cm',
            'depth_cm',
            'model_scaled_at',
        ];

        $missing = array_filter(
            $columns,
            fn (string $column): bool => ! Schema::hasColumn('product_variants', $column),
        );

        if ($missing === []) {
            return;
        }

        Schema::table('product_variants', function (Blueprint $table) use ($missing) {
            if (in_array('model_3d_key', $missing, true)) {
                $table->string('model_3d_key', 500)->nullable()->after('model_3d_url');
            }
            if (in_array('model_source_bounds', $missing, true)) {
                $table->jsonb('model_source_bounds')->nullable()->after('model_3d_key');
            }
            if (in_array('model_axis_map', $missing, true)) {
                $table->jsonb('model_axis_map')->nullable()->after('model_source_bounds');
            }
            if (in_array('model_reference_dimension', $missing, true)) {
                $table->string('model_reference_dimension', 10)->nullable()->after('model_axis_map');
            }
            if (in_array('model_reference_axis', $missing, true)) {
                $table->string('model_reference_axis', 1)->nullable()->after('model_reference_dimension');
            }
            if (in_array('model_reference_value_cm', $missing, true)) {
                $table->decimal('model_reference_value_cm', 10, 2)->nullable()->after('model_reference_axis');
            }
            if (in_array('model_scale_factor', $missing, true)) {
                $table->decimal('model_scale_factor', 14, 8)->nullable()->after('model_reference_value_cm');
            }
            if (in_array('width_cm', $missing, true)) {
                $table->decimal('width_cm', 10, 2)->nullable()->after('model_scale_factor');
            }
            if (in_array('height_cm', $missing, true)) {
                $table->decimal('height_cm', 10, 2)->nullable()->after('width_cm');
            }
            if (in_array('depth_cm', $missing, true)) {
                $table->decimal('depth_cm', 10, 2)->nullable()->after('height_cm');
            }
            if (in_array('model_scaled_at', $missing, true)) {
                $table->timestamp('model_scaled_at')->nullable()->after('depth_cm');
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter([
            'model_3d_key',
            'model_source_bounds',
            'model_axis_map',
            'model_reference_dimension',
            'model_reference_axis',
            'model_reference_value_cm',
            'model_scale_factor',
            'width_cm',
            'height_cm',
            'depth_cm',
            'model_scaled_at',
        ], fn (string $column): bool => Schema::hasColumn('product_variants', $column)));

        if ($columns !== []) {
            Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
