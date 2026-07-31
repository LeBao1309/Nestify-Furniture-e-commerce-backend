<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_contains_categories_and_active_products_only(): void
    {
        config(['app.frontend_url' => 'https://nestify.test']);
        $category = Category::factory()->create(['slug' => 'phong-khach']);
        Product::factory()->for($category)->create(['slug' => 'sofa-active']);
        Product::factory()->archived()->for($category)->create(['slug' => 'sofa-archived']);

        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('https://nestify.test/c/phong-khach', false)
            ->assertSee('https://nestify.test/p/sofa-active', false)
            ->assertDontSee('sofa-archived');
    }

    public function test_robots_declares_private_paths_and_sitemap(): void
    {
        config(['app.frontend_url' => 'https://nestify.test']);
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Disallow: /admin', false)
            ->assertSee('Sitemap: https://nestify.test/sitemap.xml', false);
    }
}
