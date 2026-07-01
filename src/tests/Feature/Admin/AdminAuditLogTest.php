<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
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

    private function createLog(string $entityType, int $entityId): AuditLog
    {
        return AuditLog::create([
            'user_id'     => $this->admin->id,
            'action'      => 'order.status_transition',
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'old_values'  => ['status' => 'paid'],
            'new_values'  => ['status' => 'processing'],
            'ip_address'  => '127.0.0.1',
        ]);
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_admin_can_list_audit_logs(): void
    {
        $this->createLog('order', 1);
        $this->createLog('payment', 2);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/audit-logs')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'user', 'action', 'entity_type', 'entity_id', 'old_values', 'new_values', 'ip_address', 'created_at']],
                'meta' => ['pagination' => ['total', 'page', 'last_page', 'per_page']],
            ]);
    }

    public function test_admin_can_filter_audit_logs_by_entity_type(): void
    {
        $this->createLog('order', 1);
        $this->createLog('payment', 2);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/audit-logs?entity_type=order')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.entity_type', 'order');
    }

    public function test_admin_sees_empty_list_when_no_logs(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/admin/audit-logs')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_list_audit_logs(): void
    {
        $this->getJson('/api/admin/audit-logs')->assertUnauthorized();
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_customer_without_permission_cannot_list_audit_logs(): void
    {
        $this->actingAs($this->customer)
            ->getJson('/api/admin/audit-logs')
            ->assertForbidden();
    }

    // ── Behavioral events hidden ──────────────────────────────────────────────

    public function test_product_viewed_events_are_hidden_from_admin(): void
    {
        $this->createLog('order', 1);
        AuditLog::create([
            'user_id'     => $this->customer->id,
            'action'      => 'product_viewed',
            'entity_type' => 'product',
            'entity_id'   => 99,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/audit-logs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'order.status_transition');
    }

    public function test_entity_type_filter_still_hides_product_viewed(): void
    {
        $this->createLog('product', 1); // legit admin log on a product (action order.status_transition)
        AuditLog::create([
            'user_id'     => $this->customer->id,
            'action'      => 'product_viewed',
            'entity_type' => 'product',
            'entity_id'   => 1,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/audit-logs?entity_type=product')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'order.status_transition');
    }

    // ── Response shape ────────────────────────────────────────────────────────

    public function test_list_returns_correct_response_structure(): void
    {
        $log = $this->createLog('order', 1);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/admin/audit-logs')
            ->assertOk()
            ->assertJsonPath('data.0.id', $log->id)
            ->assertJsonPath('data.0.user.id', $this->admin->id)
            ->assertJsonPath('data.0.old_values.status', 'paid')
            ->assertJsonPath('data.0.new_values.status', 'processing');

        $response->assertJsonMissingPath('data.0.user.password');
    }
}
