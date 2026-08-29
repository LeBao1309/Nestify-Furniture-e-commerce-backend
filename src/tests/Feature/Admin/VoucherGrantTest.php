<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\Voucher;
use App\Notifications\VoucherGrantedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VoucherGrantTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_grants_private_voucher_idempotently_and_customer_is_notified(): void
    {
        Notification::fake();
        $admin = $this->makeSuperAdmin();
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $voucher = Voucher::factory()->create(['is_public' => false, 'status' => 'active']);

        $this->actingAs($admin)->postJson("/api/admin/vouchers/{$voucher->id}/grant", ['user_id' => $customer->id])
            ->assertOk()->assertJsonPath('meta.already_granted', false);
        $this->actingAs($admin)->postJson("/api/admin/vouchers/{$voucher->id}/grant", ['user_id' => $customer->id])
            ->assertOk()->assertJsonPath('meta.already_granted', true);

        $this->assertDatabaseCount('user_vouchers', 1);
        $this->assertDatabaseHas('user_vouchers', [
            'user_id' => $customer->id, 'voucher_id' => $voucher->id, 'source' => 'admin',
        ]);
        Notification::assertSentToTimes($customer, VoucherGrantedNotification::class, 1);
    }

    public function test_private_voucher_is_only_available_to_and_usable_by_assigned_customer(): void
    {
        Notification::fake();
        $admin = $this->makeSuperAdmin();
        $recipient = User::factory()->create(['email_verified_at' => now()]);
        $other = User::factory()->create(['email_verified_at' => now()]);
        $voucher = Voucher::factory()->create([
            'is_public' => false, 'status' => 'active', 'min_order_value' => 0,
        ]);

        $this->actingAs($admin)->postJson("/api/admin/vouchers/{$voucher->id}/grant", ['user_id' => $recipient->id])->assertOk();

        $this->actingAs($recipient)->getJson('/api/me/vouchers')
            ->assertOk()->assertJsonPath('data.0.voucher.code', $voucher->code)
            ->assertJsonPath('data.0.source', 'admin');
        $this->actingAs($other)->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
            ->assertStatus(409)->assertJsonPath('error.code', 'VOUCHER_NOT_APPLICABLE');
    }

    public function test_public_voucher_does_not_require_assignment(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $voucher = Voucher::factory()->create([
            'is_public' => true, 'status' => 'active', 'min_order_value' => 0,
        ]);

        $this->actingAs($customer)->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
            ->assertOk();
    }
}
