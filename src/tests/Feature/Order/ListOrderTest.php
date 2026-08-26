<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListOrderTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_list_orders(): void
    {
        $this->getJson('/api/orders')
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_list_own_orders(): void
    {
        $user = User::factory()->verified()->create();
        Order::factory()->count(3)->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'status', 'total', 'items', 'created_at']],
                'meta' => ['total', 'last_page'],
            ])
            ->assertJsonCount(3, 'data');
    }

    public function test_user_cannot_see_other_users_orders(): void
    {
        $user = User::factory()->verified()->create();
        $otherUser = User::factory()->verified()->create();

        Order::factory()->count(2)->create(['user_id' => $otherUser->id]);
        Order::factory()->count(1)->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_orders_are_paginated(): void
    {
        $user = User::factory()->verified()->create();
        Order::factory()->count(15)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->getJson('/api/orders')
            ->assertOk();

        // Default page size is 10
        $this->assertCount(10, $response->json('data'));
        $this->assertEquals(15, $response->json('meta.total'));
        $this->assertEquals(2, $response->json('meta.last_page'));
    }

    public function test_orders_are_sorted_newest_first(): void
    {
        $user = User::factory()->verified()->create();
        $older = Order::factory()->create(['user_id' => $user->id, 'created_at' => now()->subDay()]);
        $newer = Order::factory()->create(['user_id' => $user->id, 'created_at' => now()]);

        $response = $this->actingAs($user)
            ->getJson('/api/orders')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->toArray();
        $this->assertEquals([$newer->id, $older->id], $ids);
    }

    public function test_empty_order_list_returns_empty_data(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    // ─── Response Shape ──────────────────────────────────────────────────────

    public function test_list_does_not_leak_internal_fields(): void
    {
        $user = User::factory()->verified()->create();
        Order::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJsonMissingPath('data.0.user_id')
            ->assertJsonMissingPath('data.0.voucher_id');
    }

    public function test_order_list_exposes_current_shipment_summary_without_detail_lookups(): void
    {
        $user = User::factory()->verified()->create();
        Order::factory()->shipped()->create([
            'user_id' => $user->id,
            'carrier_name' => 'GHTK',
            'tracking_number' => 'GHTK-0099',
        ]);

        $this->actingAs($user)
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'shipped')
            ->assertJsonPath('data.0.fulfillment.carrier_name', 'GHTK')
            ->assertJsonPath('data.0.fulfillment.tracking_number', 'GHTK-0099');
    }
}
