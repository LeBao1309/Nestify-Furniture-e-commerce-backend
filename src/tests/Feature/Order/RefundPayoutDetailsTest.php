<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Refund;
use App\Models\RefundPayoutDetail;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RefundPayoutDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $admin;

    private Refund $refund;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::factory()->verified()->create();
        $this->admin = $this->makeSuperAdmin();
        $order = Order::factory()->cancelled()->create([
            'user_id' => $this->customer->id,
            'status' => OrderStatus::Cancelled,
            'total' => '500000.00',
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'status' => PaymentStatus::Refunded,
            'amount' => '500000.00',
            'paid_amount' => '500000.00',
            'refunded_amount' => '500000.00',
        ]);
        $this->refund = Refund::create([
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'amount' => '500000.00',
            'currency' => 'VND',
            'status' => RefundStatus::Requested,
            'reason' => 'Khách hủy đơn',
            'idempotency_key' => 'payout-details-test',
            'request_fingerprint' => hash('sha256', 'payout-details-test'),
            'requested_at' => now(),
        ]);
    }

    public function test_customer_submits_encrypted_payout_destination_for_own_refund(): void
    {
        $this->actingAs($this->customer)->putJson("/api/refunds/{$this->refund->id}/payout-details", [
            'bank_name' => 'MB Bank',
            'account_holder_name' => 'NGUYEN VAN A',
            'account_number' => '0123456789',
        ])->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.account_number_masked', '******6789');

        $raw = DB::table('refund_payout_details')->where('refund_id', $this->refund->id)->first();
        $this->assertNotSame('0123456789', $raw->account_number);
        $this->assertNotSame('NGUYEN VAN A', $raw->account_holder_name);
        $this->assertSame('6789', $raw->account_number_last4);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'refund.payout_details_submitted',
            'entity_id' => $this->refund->id,
        ]);
        $this->assertStringNotContainsString('0123456789', (string) DB::table('audit_logs')->where('action', 'refund.payout_details_submitted')->value('new_values'));
    }

    public function test_another_customer_cannot_submit_destination_for_the_refund(): void
    {
        $other = User::factory()->verified()->create();
        $this->actingAs($other)->putJson("/api/refunds/{$this->refund->id}/payout-details", [
            'bank_name' => 'ACB', 'account_holder_name' => 'OTHER USER', 'account_number' => '1234567890',
        ])->assertForbidden();
        $this->assertDatabaseCount('refund_payout_details', 0);
    }

    public function test_transfer_is_blocked_until_destination_is_verified(): void
    {
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$this->refund->id}/processing")
            ->assertConflict()->assertJsonPath('error.code', 'REFUND_PAYOUT_DESTINATION_NOT_VERIFIED');

        $this->submitDestination();
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$this->refund->id}/processing")
            ->assertConflict()->assertJsonPath('error.code', 'REFUND_PAYOUT_DESTINATION_NOT_VERIFIED');

        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$this->refund->id}/payout-details/verify")
            ->assertOk()->assertJsonPath('data.payout_destination.status', 'verified');
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$this->refund->id}/processing")
            ->assertOk()->assertJsonPath('data.status', 'processing');
    }

    public function test_correction_requires_full_resubmission_and_destination_locks_after_processing(): void
    {
        $this->submitDestination();
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$this->refund->id}/payout-details/request-correction", [
            'reason' => 'Tên chủ tài khoản không khớp.',
        ])->assertOk()->assertJsonPath('data.payout_destination.status', 'correction_required');

        $this->actingAs($this->customer)->putJson("/api/refunds/{$this->refund->id}/payout-details", [
            'bank_name' => 'ACB', 'account_holder_name' => 'NGUYEN VAN A', 'account_number' => '9876543210',
        ])->assertOk()->assertJsonPath('data.account_number_masked', '******3210');
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$this->refund->id}/payout-details/verify")->assertOk();
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$this->refund->id}/processing")->assertOk();

        $this->actingAs($this->customer)->putJson("/api/refunds/{$this->refund->id}/payout-details", [
            'bank_name' => 'VCB', 'account_holder_name' => 'NGUYEN VAN A', 'account_number' => '1111111111',
        ])->assertConflict()->assertJsonPath('error.code', 'REFUND_PAYOUT_DETAILS_LOCKED');
    }

    public function test_order_staff_without_refund_permission_only_sees_masked_destination(): void
    {
        $this->submitDestination();
        $permission = Permission::firstOrCreate(
            ['slug' => 'manage_orders'],
            ['display_name' => 'Manage Orders'],
        );
        $role = Role::firstOrCreate(['name' => 'order_staff'], ['display_name' => 'Order Staff']);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $staff = User::factory()->verified()->create();
        $staff->roles()->syncWithoutDetaching([$role->id]);

        $this->actingAs($staff)->getJson("/api/admin/orders/{$this->refund->order_id}")
            ->assertOk()
            ->assertJsonPath('data.refunds.0.payout_destination.account_number_masked', '******6789')
            ->assertJsonMissingPath('data.refunds.0.payout_destination.account_number')
            ->assertJsonMissingPath('data.refunds.0.payout_destination.account_holder_name');
    }

    private function submitDestination(): RefundPayoutDetail
    {
        $this->actingAs($this->customer)->putJson("/api/refunds/{$this->refund->id}/payout-details", [
            'bank_name' => 'MB Bank', 'account_holder_name' => 'NGUYEN VAN A', 'account_number' => '0123456789',
        ])->assertOk();

        return RefundPayoutDetail::where('refund_id', $this->refund->id)->firstOrFail();
    }
}
