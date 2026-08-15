<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VoucherCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin    = $this->makeSuperAdmin();
        $this->customer = User::factory()->create();
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_admin_can_list_vouchers(): void
    {
        Voucher::factory()->count(3)->create();

        $this->actingAs($this->admin)
            ->getJson('/api/admin/vouchers')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'code', 'type', 'value', 'status']]]);
    }

    public function test_admin_can_create_fixed_voucher(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/admin/vouchers', [
                'code'               => 'SAVE50K',
                'type'               => 'fixed',
                'value'              => 50000,
                'min_order_value'    => 200000,
                'max_usage_total'    => 100,
                'max_usage_per_user' => 1,
            ])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'code', 'type', 'value', 'status']])
            ->assertJsonPath('data.code', 'SAVE50K')
            ->assertJsonPath('data.type', 'fixed');

        $this->assertDatabaseHas('vouchers', ['code' => 'SAVE50K', 'type' => 'fixed']);
    }

    public function test_admin_can_create_a_multi_million_fixed_voucher(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/admin/vouchers', [
                'code'               => 'SAVE2690K',
                'type'               => 'fixed',
                'value'              => 2690000,
                'min_order_value'    => 0,
                'max_usage_total'    => 100,
                'max_usage_per_user' => 100,
                'status'             => 'active',
            ])
            ->assertCreated()
            ->assertJsonPath('data.value', '2690000.00');

        $this->assertDatabaseHas('vouchers', ['code' => 'SAVE2690K', 'value' => 2690000]);
    }

    public function test_percentage_voucher_cannot_exceed_one_hundred_percent(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/admin/vouchers', [
                'code'               => 'TOO-MUCH',
                'type'               => 'percentage',
                'value'              => 101,
                'max_usage_total'    => 10,
                'max_usage_per_user' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_admin_can_create_percentage_voucher(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/admin/vouchers', [
                'code'               => 'SUMMER20',
                'type'               => 'percentage',
                'value'              => 20,
                'max_discount'       => 200000,
                'max_usage_total'    => 50,
                'max_usage_per_user' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'percentage');
    }

    public function test_admin_can_show_voucher(): void
    {
        $voucher = Voucher::factory()->create();

        $this->actingAs($this->admin)
            ->getJson("/api/admin/vouchers/{$voucher->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $voucher->id)
            ->assertJsonPath('data.code', $voucher->code);
    }

    public function test_admin_can_update_voucher(): void
    {
        $voucher = Voucher::factory()->create(['status' => 'active']);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/vouchers/{$voucher->id}", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('vouchers', ['id' => $voucher->id, 'status' => 'inactive']);
    }

    public function test_admin_can_delete_voucher(): void
    {
        $voucher = Voucher::factory()->create();

        $this->actingAs($this->admin)
            ->deleteJson("/api/admin/vouchers/{$voucher->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('vouchers', ['id' => $voucher->id]);
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_list_vouchers(): void
    {
        $this->getJson('/api/admin/vouchers')->assertUnauthorized();
    }

    public function test_guest_cannot_create_voucher(): void
    {
        $this->postJson('/api/admin/vouchers', [])->assertUnauthorized();
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_customer_without_permission_cannot_list_vouchers(): void
    {
        $this->actingAs($this->customer)
            ->getJson('/api/admin/vouchers')
            ->assertForbidden();
    }

    public function test_customer_without_permission_cannot_create_voucher(): void
    {
        $this->actingAs($this->customer)
            ->postJson('/api/admin/vouchers', [
                'code'            => 'HACK',
                'type'            => 'fixed',
                'value'           => 50000,
                'max_usage_total' => 1,
            ])
            ->assertForbidden();
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_create_voucher_fails_without_required_fields(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/admin/vouchers', [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_create_voucher_fails_with_invalid_type(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/admin/vouchers', [
                'code'            => 'TEST01',
                'type'            => 'invalid_type',
                'value'           => 50000,
                'max_usage_total' => 10,
                'max_usage_per_user' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_create_voucher_fails_with_duplicate_code(): void
    {
        Voucher::factory()->create(['code' => 'DUPE']);

        $this->actingAs($this->admin)
            ->postJson('/api/admin/vouchers', [
                'code'               => 'DUPE',
                'type'               => 'fixed',
                'value'              => 50000,
                'max_usage_total'    => 10,
                'max_usage_per_user' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.fields.code.0', 'Mã voucher đã tồn tại.');
    }

    // ── Not found ─────────────────────────────────────────────────────────────

    public function test_show_voucher_not_found(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/admin/vouchers/99999')
            ->assertNotFound();
    }

    public function test_update_voucher_not_found(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/admin/vouchers/99999', ['status' => 'inactive'])
            ->assertNotFound();
    }

    public function test_delete_voucher_not_found(): void
    {
        $this->actingAs($this->admin)
            ->deleteJson('/api/admin/vouchers/99999')
            ->assertNotFound();
    }

    // ── Response shape ────────────────────────────────────────────────────────

    public function test_create_voucher_returns_correct_response_structure(): void
    {
        $response = $this->actingAs($this->admin)
            ->postJson('/api/admin/vouchers', [
                'code'               => 'STRUCT01',
                'type'               => 'fixed',
                'value'              => 30000,
                'max_usage_total'    => 10,
                'max_usage_per_user' => 1,
            ])
            ->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'id', 'code', 'type', 'value', 'max_discount',
                    'min_order_value', 'max_usage_total', 'current_usage',
                    'max_usage_per_user', 'starts_at', 'expires_at',
                    'status', 'created_at',
                ],
            ]);

        $response->assertJsonMissingPath('data.deleted_at');
    }

    public function test_list_returns_pagination_structure(): void
    {
        Voucher::factory()->count(5)->create();

        $this->actingAs($this->admin)
            ->getJson('/api/admin/vouchers?per_page=2')
            ->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta'])
            ->assertJsonPath('meta.per_page', 2);
    }
}
