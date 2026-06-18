<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_category_cannot_be_its_own_parent(): void
    {
        $cat = Category::factory()->create(['parent_id' => null]);

        $this->actingAs($this->makeSuperAdmin())
            ->patchJson("/api/admin/categories/{$cat->id}", ['parent_id' => $cat->id])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertNull($cat->fresh()->parent_id);
    }

    public function test_a_category_with_children_cannot_become_a_child(): void
    {
        $root  = Category::factory()->create(['parent_id' => null]);
        Category::factory()->create(['parent_id' => $root->id]); // root now has a child
        $other = Category::factory()->create(['parent_id' => null]);

        $this->actingAs($this->makeSuperAdmin())
            ->patchJson("/api/admin/categories/{$root->id}", ['parent_id' => $other->id])
            ->assertStatus(422);

        $this->assertNull($root->fresh()->parent_id);
    }

    public function test_a_category_with_children_cannot_be_deleted(): void
    {
        $root = Category::factory()->create(['parent_id' => null]);
        Category::factory()->create(['parent_id' => $root->id]);

        $this->actingAs($this->makeSuperAdmin())
            ->deleteJson("/api/admin/categories/{$root->id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('categories', ['id' => $root->id]);
    }
}
