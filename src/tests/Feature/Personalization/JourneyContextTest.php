<?php

declare(strict_types=1);

namespace Tests\Feature\Personalization;

use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class JourneyContextTest extends TestCase
{
    use RefreshDatabase;

    private function product(Category $category, string $slug): Product
    {
        $product = Product::create([
            'category_id' => $category->id,
            'name' => "Sản phẩm {$slug}",
            'slug' => $slug,
            'description' => 'Mô tả',
            'attributes' => [],
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Mặc định',
            'sku' => strtoupper($slug),
            'price' => 1000000,
            'stock_quantity' => 5,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        return $product;
    }

    public function test_context_prioritizes_room_and_returns_explainable_unseen_candidates(): void
    {
        $user = User::factory()->verified()->create();
        $category = Category::create(['name' => 'Ghế', 'slug' => 'ghe']);
        $viewed = $this->product($category, 'ghe-da-xem');
        $saved = $this->product($category, 'ghe-da-luu');
        $candidate = $this->product($category, 'ghe-moi');
        AuditLog::create(['user_id' => $user->id, 'action' => 'product_viewed', 'entity_type' => 'product', 'entity_id' => $viewed->id]);
        $wishlist = Wishlist::create(['user_id' => $user->id]);
        WishlistItem::create([
            'wishlist_id' => $wishlist->id,
            'product_id' => $saved->id,
            'variant_id' => $saved->variants()->first()->id,
            'added_at' => now(),
        ]);
        RoomScene::create([
            'user_id' => $user->id,
            'name' => 'Phòng khách',
            'room_type' => 'living_room',
            'width' => 4,
            'depth' => 5,
            'height' => 2.8,
        ]);

        $response = $this->actingAs($user)->getJson('/api/me/journey-context');

        $response->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.continuation.type', 'room')
            ->assertJsonPath('data.continuation.room.name', 'Phòng khách')
            ->assertJsonPath('data.signals.wishlist_count', 1)
            ->assertJsonPath('data.discovery.0.product.slug', $candidate->slug)
            ->assertJsonPath('data.discovery.0.reason.code', 'considered_category')
            ->assertJsonPath('data.discovery.0.reason.category.slug', 'ghe');

        $slugs = collect($response->json('data.discovery'))->pluck('product.slug');
        $this->assertFalse($slugs->contains($viewed->slug));
        $this->assertFalse($slugs->contains($saved->slug));
    }

    public function test_customer_can_disable_personalization_and_views_stop_recording(): void
    {
        $user = User::factory()->verified()->create();
        $category = Category::create(['name' => 'Ghế', 'slug' => 'ghe']);
        $product = $this->product($category, 'ghe-sofa');

        $this->actingAs($user)
            ->patchJson('/api/me/personalization', ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        $this->actingAs($user)->postJson("/api/products/{$product->slug}/view")->assertNoContent();
        $this->assertDatabaseMissing('audit_logs', ['user_id' => $user->id, 'action' => 'product_viewed']);
        $this->actingAs($user)->getJson('/api/me/journey-context')
            ->assertOk()
            ->assertJsonPath('data.enabled', false)
            ->assertJsonCount(0, 'data.discovery');
    }

    public function test_customer_can_clear_behavioral_history_without_deleting_other_audit_events(): void
    {
        $user = User::factory()->verified()->create();
        AuditLog::create(['user_id' => $user->id, 'action' => 'product_viewed', 'entity_type' => 'product', 'entity_id' => 10]);
        AuditLog::create(['user_id' => $user->id, 'action' => 'profile_updated', 'entity_type' => 'user', 'entity_id' => $user->id]);

        $this->actingAs($user)->deleteJson('/api/me/personalization/history')->assertNoContent();

        $this->assertDatabaseMissing('audit_logs', ['user_id' => $user->id, 'action' => 'product_viewed']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'profile_updated']);
    }
}
