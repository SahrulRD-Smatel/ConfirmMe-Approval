<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ApprovalHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::firstOrCreate(['name' => 'staff']);
        Role::firstOrCreate(['name' => 'supervisor']);
    }

    public function test_history_excludes_soft_deleted_documents_and_avoids_null_crash(): void
    {
        $requester = User::factory()->create(['department' => 'Human Resources', 'is_active' => true]);
        $requester->assignRole('staff');

        $supervisor = User::factory()->create(['department' => 'Human Resources', 'is_active' => true]);
        $supervisor->assignRole('supervisor');

        $activeApproved = Document::create([
            'document_number' => 'DOC-TEST-0001',
            'title' => 'STPD Aktif Disetujui',
            'description' => 'Dokumen aktif yang disetujui.',
            'approval_type' => 'only',
            'priority' => 'normal',
            'user_id' => $requester->id,
            'department' => 'Human Resources',
            'status' => 'approved',
        ]);

        DocumentApproval::create([
            'document_id' => $activeApproved->id,
            'approver_id' => $supervisor->id,
            'approver_role' => 'supervisor',
            'approval_order' => 1,
            'status' => 'approved',
            'action_at' => now()->subHour(),
        ]);

        $deletedRejected = Document::create([
            'document_number' => 'DOC-TEST-0002',
            'title' => 'Dokumen Ditolak Lalu Dihapus',
            'description' => 'Dokumen ditolak dan dihapus pemohon.',
            'approval_type' => 'only',
            'priority' => 'normal',
            'user_id' => $requester->id,
            'department' => 'Human Resources',
            'status' => 'rejected',
        ]);

        DocumentApproval::create([
            'document_id' => $deletedRejected->id,
            'approver_id' => $supervisor->id,
            'approver_role' => 'supervisor',
            'approval_order' => 1,
            'status' => 'rejected',
            'action_at' => now(),
        ]);

        $deletedRejected->delete();

        $response = $this->actingAs($supervisor)->get(route('approvals.history'));

        $response->assertOk();
        $response->assertSee('DOC-TEST-0001');
        $response->assertDontSee('DOC-TEST-0002');
        $response->assertViewHas('stats', [
            'approved' => 1,
            'rejected' => 0,
        ]);
    }

    public function test_history_supports_action_and_search_filters_safely(): void
    {
        $requester = User::factory()->create([
            'name' => 'Zaelani Pemohon',
            'department' => 'Human Resources',
            'is_active' => true,
        ]);
        $requester->assignRole('staff');

        $supervisor = User::factory()->create(['department' => 'Human Resources', 'is_active' => true]);
        $supervisor->assignRole('supervisor');

        $docOne = Document::create([
            'document_number' => 'DOC-HIST-0011',
            'title' => 'Pengajuan Perjalanan Dinas Bandung',
            'description' => 'STPD Bandung',
            'approval_type' => 'only',
            'priority' => 'normal',
            'user_id' => $requester->id,
            'department' => 'Human Resources',
            'status' => 'approved',
        ]);

        $docTwo = Document::create([
            'document_number' => 'DOC-HIST-0012',
            'title' => 'Pembelian Perlengkapan Arsip',
            'description' => 'Arsip kantor',
            'approval_type' => 'only',
            'priority' => 'normal',
            'user_id' => $requester->id,
            'department' => 'Human Resources',
            'status' => 'rejected',
        ]);

        DocumentApproval::create([
            'document_id' => $docOne->id,
            'approver_id' => $supervisor->id,
            'approver_role' => 'supervisor',
            'approval_order' => 1,
            'status' => 'approved',
            'action_at' => now()->subMinute(),
        ]);

        DocumentApproval::create([
            'document_id' => $docTwo->id,
            'approver_id' => $supervisor->id,
            'approver_role' => 'supervisor',
            'approval_order' => 1,
            'status' => 'rejected',
            'action_at' => now(),
        ]);

        $this->actingAs($supervisor)
            ->get(route('approvals.history', ['search' => 'Bandung']))
            ->assertOk()
            ->assertSee('DOC-HIST-0011')
            ->assertDontSee('DOC-HIST-0012');

        $this->actingAs($supervisor)
            ->get(route('approvals.history', ['action' => 'rejected']))
            ->assertOk()
            ->assertSee('DOC-HIST-0012')
            ->assertDontSee('DOC-HIST-0011');
    }

    public function test_history_view_renders_safely_even_with_missing_document_or_user_relations(): void
    {
        $orphanApproval = new DocumentApproval([
            'status' => 'rejected',
            'action_at' => now(),
        ]);

        $html = $this->view('approvals.history', [
            'approvals' => new \Illuminate\Pagination\LengthAwarePaginator(
                collect([$orphanApproval]),
                1,
                15
            ),
            'stats' => ['approved' => 0, 'rejected' => 1],
        ]);

        $html->assertSee('-');
    }
}
