<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Ký tự nối signature — phải khớp ProductService::SIG_SEP. */
    private const SIG_SEP = "\x01";

    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            // Khóa tổ hợp thuộc tính, dẫn xuất từ attributes theo thứ tự variant_options.
            // NULL = biến thể tự do (sản phẩm không có thuộc tính) hoặc biến thể orphan
            // (không khớp thuộc tính) → KHÔNG bị ràng buộc unique (NULL luôn distinct).
            $table->string('options_key')->nullable()->after('attributes');
        });

        $this->backfillOptionsKeys();

        Schema::table('product_variants', function (Blueprint $table) {
            // Ép "một biến thể / một tổ hợp thuộc tính" cho các biến thể có options_key.
            // Đây là chốt integrity: mọi race giữa Save Product và Add Variant đều bị DB
            // chặn ở đây, không cần lock ứng dụng.
            $table->unique(['product_id', 'options_key'], 'product_variants_product_options_unique');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique('product_variants_product_options_unique');
            $table->dropColumn('options_key');
        });
    }

    /**
     * Tính options_key cho dữ liệu cũ + xử lý orphan:
     * - SP không có thuộc tính → options_key = NULL (biến thể tự do, không ràng buộc).
     * - Biến thể khớp đủ thuộc tính → options_key = signature.
     * - Biến thể orphan (thiếu/sai thuộc tính, vd "Nâu gỗ" khi option hiện là "đỏ")
     *   hoặc trùng tổ hợp với biến thể đã xử lý → options_key = NULL + is_active = false.
     */
    private function backfillOptionsKeys(): void
    {
        foreach (DB::table('products')->select('id', 'variant_options')->cursor() as $product) {
            $options = $this->decodeArray($product->variant_options);

            $seen = [];
            $variants = DB::table('product_variants')
                ->where('product_id', $product->id)
                ->orderBy('id')
                ->get(['id', 'attributes', 'is_active']);

            foreach ($variants as $variant) {
                $attributes = $this->decodeArray($variant->attributes);

                if ($options === []) {
                    // Sản phẩm đơn giản: biến thể tự do, không khóa tổ hợp.
                    continue;
                }

                $key = $this->matchedKey($attributes, $options);

                if ($key === null || isset($seen[$key])) {
                    // Orphan hoặc trùng → gỡ khỏi ràng buộc + ẩn khỏi storefront.
                    DB::table('product_variants')
                        ->where('id', $variant->id)
                        ->update(['options_key' => null, 'is_active' => false]);
                    continue;
                }

                $seen[$key] = true;
                DB::table('product_variants')
                    ->where('id', $variant->id)
                    ->update(['options_key' => $key]);
            }
        }
    }

    /** Signature nếu attributes khớp ĐỦ mọi option với label hợp lệ; null nếu không. */
    private function matchedKey(array $attributes, array $options): ?string
    {
        $parts = [];
        foreach ($options as $option) {
            $name = $option['name'] ?? null;
            $labels = array_column($option['values'] ?? [], 'label');
            $value = $name !== null ? ($attributes[$name] ?? null) : null;

            if ($value === null || ! in_array($value, $labels, true)) {
                return null;
            }
            $parts[] = (string) $value;
        }

        return implode(self::SIG_SEP, $parts);
    }

    private function decodeArray(?string $json): array
    {
        $decoded = json_decode($json ?? '[]', true);

        return is_array($decoded) ? $decoded : [];
    }
};
