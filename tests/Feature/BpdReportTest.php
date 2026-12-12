<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BpdExpense;
use App\Models\BpdPeriod;
use App\Models\BpdTopup;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Rap2hpoutre\FastExcel\FastExcel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BpdReportTest extends TestCase
{
    private User $admin;
    private User $bpdManager;
    private User $otherSupervisor;
    private User $financeUser;
    private User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'mail.default' => 'array',
            'workflow.email_notifications.enabled' => false,
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createIsolatedSchema();
        Storage::fake('local');
        Storage::fake('public');

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget('system_feature_module_bpd');

        DB::table('system_features')->insert([
            ['key' => 'module_bpd', 'name' => 'Laporan BPD', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_finance', 'name' => 'Modul Finance', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_hris', 'name' => 'Modul HRIS', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_loan', 'name' => 'Modul Pinjaman', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);

        foreach ([
            'manage-users', 'manage-roles', 'manage-features', 'view-reports', 'export-reports',
            'manage-budget', 'view-finance-documents', 'create-document', 'view-document',
            'approve-document', 'view-bpd-report', 'manage-bpd-report', 'export-bpd-report',
        ] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions(['manage-users', 'manage-roles', 'manage-features', 'view-reports', 'export-reports']);

        $spvRole = Role::firstOrCreate(['name' => 'supervisor', 'guard_name' => 'web']);
        $spvRole->syncPermissions(['create-document', 'view-document', 'approve-document']);

        $financeRole = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $financeRole->syncPermissions(['view-reports', 'export-reports', 'manage-budget', 'view-finance-documents']);

        $staffRole = Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staffRole->syncPermissions(['create-document', 'view-document']);

        $this->admin = User::create([
            'name' => 'Admin System',
            'email' => 'admin@confirmme.test',
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
            'department' => 'IT',
            'position' => 'Administrator',
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $this->bpdManager = User::create([
            'name' => 'Juniar Test',
            'email' => 'juniar.hrd@confirmme.test',
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
            'department' => 'Human Resources',
            'position' => 'Supervisor HRD',
            'is_active' => true,
        ]);
        $this->bpdManager->assignRole('supervisor');
        $this->bpdManager->givePermissionTo(['view-bpd-report', 'manage-bpd-report', 'export-bpd-report']);

        $this->otherSupervisor = User::create([
            'name' => 'Supervisor IT',
            'email' => 'spv.it@confirmme.test',
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
            'department' => 'IT',
            'position' => 'Supervisor IT',
            'is_active' => true,
        ]);
        $this->otherSupervisor->assignRole('supervisor');

        $this->financeUser = User::create([
            'name' => 'Finance Manager',
            'email' => 'finance@confirmme.test',
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
            'department' => 'Finance',
            'position' => 'Manager Finance',
            'is_active' => true,
        ]);
        $this->financeUser->assignRole('finance');

        $this->staffUser = User::create([
            'name' => 'Staff Umum',
            'email' => 'staff@confirmme.test',
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
            'department' => 'Operations',
            'position' => 'Staff',
            'is_active' => true,
        ]);
        $this->staffUser->assignRole('staff');
    }

    public function test_bpd_report_access_is_strictly_isolated_via_dynamic_direct_permissions(): void
    {
        // Other supervisor with same "supervisor" role, finance user, staff, and even admin without direct permission get 403
        $this->actingAs($this->otherSupervisor)->get('/reports/bpd')->assertStatus(403);
        $this->actingAs($this->financeUser)->get('/reports/bpd')->assertStatus(403);
        $this->actingAs($this->staffUser)->get('/reports/bpd')->assertStatus(403);
        $this->actingAs($this->admin)->get('/reports/bpd')->assertStatus(403);

        // BPD manager with direct permissions gets 200 and sees Laporan BPD in sidebar, without Laporan Keuangan
        $resp = $this->actingAs($this->bpdManager)->get('/reports/bpd');
        $resp->assertStatus(200);
        $resp->assertSee('Laporan BPD');
        $resp->assertDontSee('Laporan Keuangan');

        // Read-only BPD user (view-bpd-report without manage/export) cannot mutate or export
        $readOnly = User::create([
            'name' => 'Viewer HR',
            'email' => 'viewer.hr@confirmme.test',
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
            'department' => 'Human Resources',
            'is_active' => true,
        ]);
        $readOnly->assignRole('supervisor');
        $readOnly->givePermissionTo('view-bpd-report');

        $this->actingAs($readOnly)->get('/reports/bpd?mode=yearly&year=2025')->assertStatus(200);
        $this->actingAs($readOnly)->post('/reports/bpd/topups', [])->assertStatus(403);
        $this->actingAs($readOnly)->get('/reports/bpd/export-pdf')->assertStatus(403);

        // When module_bpd toggle is deactivated, all BPD routes return 403
        DB::table('system_features')->where('key', 'module_bpd')->update(['is_active' => false]);
        Cache::forget('system_feature_module_bpd');

        $this->actingAs($this->bpdManager)->get('/reports/bpd')->assertStatus(403);
    }

    public function test_admin_can_assign_and_preserve_direct_user_permissions_dynamically(): void
    {
        $this->actingAs($this->otherSupervisor)->get('/reports/bpd')->assertStatus(403);

        // Admin grants view-bpd-report directly to Supervisor IT via Manajemen User
        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $this->otherSupervisor), [
                'name' => $this->otherSupervisor->name,
                'email' => $this->otherSupervisor->email,
                'role' => 'supervisor',
                'department' => 'IT',
                'position' => 'Supervisor IT',
                'phone' => null,
                'employee_id' => null,
                'sync_direct_permissions' => '1',
                'direct_permissions' => ['view-bpd-report'],
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->otherSupervisor->refresh();
        $this->assertTrue($this->otherSupervisor->can('view-bpd-report'));
        $this->actingAs($this->otherSupervisor)->get('/reports/bpd')->assertStatus(200);

        // Legacy/partial update without sync_direct_permissions must NOT accidentally clear existing direct permissions
        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $this->otherSupervisor), [
                'name' => 'Supervisor IT Updated',
                'email' => $this->otherSupervisor->email,
                'role' => 'supervisor',
                'department' => 'IT',
                'position' => 'Supervisor IT',
                'phone' => null,
                'employee_id' => null,
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->otherSupervisor->refresh();
        $this->assertTrue($this->otherSupervisor->can('view-bpd-report'));

        // AuditLog records direct permission assignment cleanly
        $audit = AuditLog::where('auditable_type', User::class)
            ->where('auditable_id', $this->otherSupervisor->id)
            ->where('event', 'updated')
            ->first();
        $this->assertNotNull($audit);
    }

    public function test_monthly_ledger_math_carry_over_cascade_deficit_and_project_grouping(): void
    {
        // 1. Anchor Nov 2025 manual opening = 17,633,028
        $this->actingAs($this->bpdManager)->post('/reports/bpd/period', [
            'year' => 2025,
            'month' => 11,
            'use_manual_opening' => '1',
            'manual_opening_balance' => '17.633.028',
        ])->assertRedirect();

        // 2. Top-Up 80,000,000 with formatted Rupiah string & private bank transfer attachment
        $slip = UploadedFile::fake()->image('slip_bri.png');
        $this->actingAs($this->bpdManager)->post('/reports/bpd/topups', [
            'year' => 2025,
            'month' => 11,
            'topup_date' => '2025-11-07',
            'amount' => '80.000.000',
            'description' => 'Anggaran Masuk',
            'notes' => 'Transfer Bank BRI',
            'attachment' => $slip,
        ])->assertRedirect();

        // 3. Expenses across projects matching Nov 2025 summary (90,155,910)
        $expenses = [
            ['2025-11-04', 'BPD / Uang Harian', 'BPD & Transportasi', 'Lampung', '5.000.000', 1, 'Fuad Yamani', 'Bank Lampung'],
            ['2025-11-17', 'Hotel / Penginapan', 'Uang Penginapan', 'Bandung', '400.000', 1, 'Fauji', 'BJB Bandung'],
            ['2025-11-19', 'BPD / Uang Harian', 'BPD Lampung', 'Lampung', '1.500.000', 1, 'Pak Sam', 'Bank Lampung'],
            ['2025-11-27', 'Claim Transport', 'Claim Transport', 'Bandung', '151.010', 1, 'Fauji', 'BJB Bandung'],
            ['2025-11-16', 'Hotel / Penginapan', 'Hotel 6 Malam', 'Puri 5 Kamar', '1.800.000', 5, 'Team SAP', 'Mounting SAP Tabanan'],
            ['2025-11-21', 'Tiket Transportasi', 'Paket Biaya Tabanan', 'CGK - DPS - CGK & BPD', '74.104.900', 1, 'Tim Tabanan', 'Mounting SAP Tabanan'],
        ];

        foreach ($expenses as [$dt, $cat, $title, $desc, $cost, $qty, $person, $proj]) {
            $this->actingAs($this->bpdManager)->post('/reports/bpd/expenses', [
                'year' => 2025,
                'month' => 11,
                'expense_date' => $dt,
                'category' => $cat,
                'title' => $title,
                'description' => $desc,
                'unit_cost' => $cost,
                'quantity' => $qty,
                'person_name' => $person,
                'project_name' => $proj,
            ])->assertRedirect();
        }

        $nov = BpdPeriod::where('year', 2025)->where('month', 11)->firstOrFail();
        $this->assertEquals(17633028.00, (float) $nov->opening_balance);
        $this->assertEquals(80000000.00, (float) $nov->total_topup);
        $this->assertEquals(90155910.00, (float) $nov->total_expense);
        $this->assertEquals(7477118.00, (float) $nov->closing_balance);

        // 4. Create Jan 2026 before Des 2025 -> should inherit 7,477,118
        $this->actingAs($this->bpdManager)->post('/reports/bpd/expenses', [
            'year' => 2026,
            'month' => 1,
            'expense_date' => '2026-01-10',
            'category' => 'BPD / Uang Harian',
            'title' => 'BPD Januari',
            'unit_cost' => '1.000.000',
            'quantity' => 1,
            'person_name' => 'Tim Ops',
            'project_name' => 'Maintenance',
        ])->assertRedirect();

        $jan = BpdPeriod::where('year', 2026)->where('month', 1)->firstOrFail();
        $this->assertEquals(7477118.00, (float) $jan->opening_balance);
        $this->assertEquals(6477118.00, (float) $jan->closing_balance);

        // 5. Insert Des 2025 BETWEEN Nov 2025 & Jan 2026 (+5,000,000 topup, -12,000,000 expense -> Des closing 477,118 -> Jan negative!)
        $this->actingAs($this->bpdManager)->post('/reports/bpd/topups', [
            'year' => 2025,
            'month' => 12,
            'topup_date' => '2025-12-05',
            'amount' => '5.000.000',
            'description' => 'Top-Up Desember',
        ])->assertRedirect();

        $this->actingAs($this->bpdManager)->post('/reports/bpd/expenses', [
            'year' => 2025,
            'month' => 12,
            'expense_date' => '2025-12-12',
            'category' => 'Operasional Lapangan',
            'title' => 'Operasional Akhir Tahun',
            'unit_cost' => '12.000.000',
            'quantity' => 1,
            'person_name' => 'Tim Ops',
            'project_name' => 'Maintenance',
        ])->assertRedirect();

        $des = BpdPeriod::where('year', 2025)->where('month', 12)->firstOrFail();
        $jan->refresh();

        $this->assertEquals(7477118.00, (float) $des->opening_balance);
        $this->assertEquals(477118.00, (float) $des->closing_balance);
        // Jan must cascade automatically and preserve exact negative deficit (-522,882) without clamping to zero!
        $this->assertEquals(477118.00, (float) $jan->opening_balance);
        $this->assertEquals(-522882.00, (float) $jan->closing_balance);

        // 6. Verify Annual 2025 View shows continuous carry-over and auto project totals
        $annualResp = $this->actingAs($this->bpdManager)->get('/reports/bpd?mode=yearly&year=2025');
        $annualResp->assertStatus(200);
        $annualResp->assertSee('Mounting SAP Tabanan');
        $annualResp->assertSee('Bank Lampung');
        $annualResp->assertSee('BJB Bandung');
    }

    public function test_locked_period_blocks_mutations_and_private_attachments_clean_up_orphans(): void
    {
        $slip1 = UploadedFile::fake()->image('slip1.png');
        $this->actingAs($this->bpdManager)->post('/reports/bpd/topups', [
            'year' => 2025,
            'month' => 11,
            'topup_date' => '2025-11-07',
            'amount' => '10.000.000',
            'description' => 'Anggaran Masuk',
            'attachment' => $slip1,
        ])->assertRedirect();

        $topup = BpdTopup::firstOrFail();
        $oldPath = $topup->attachment_path;
        $this->assertNotNull($oldPath);
        Storage::disk('local')->assertExists($oldPath);

        // Authorized download succeeds with nosniff header; unauthorized user gets 403
        $this->actingAs($this->otherSupervisor)->get(route('reports.bpd.topups.attachment', $topup))->assertStatus(403);
        $dl = $this->actingAs($this->bpdManager)->get(route('reports.bpd.topups.attachment', $topup));
        $dl->assertStatus(200);
        $dl->assertHeader('X-Content-Type-Options', 'nosniff');

        // Lock period
        $period = $topup->period;
        $this->actingAs($this->bpdManager)->patch(route('reports.bpd.period.toggle-lock', $period))->assertRedirect();
        $this->assertTrue($period->fresh()->is_closed);

        // Attempts to mutate locked period must not change data
        $this->actingAs($this->bpdManager)->post('/reports/bpd/topups', [
            'year' => 2025,
            'month' => 11,
            'topup_date' => '2025-11-09',
            'amount' => '5.000.000',
            'description' => 'Should Be Blocked',
        ])->assertSessionHas('error');
        $this->assertSame(1, BpdTopup::count());

        // Unlock and replace attachment -> old orphan file deleted
        $this->actingAs($this->bpdManager)->patch(route('reports.bpd.period.toggle-lock', $period))->assertRedirect();
        $slip2 = UploadedFile::fake()->image('slip2.png');
        $this->actingAs($this->bpdManager)->put(route('reports.bpd.topups.update', $topup), [
            'topup_date' => '2025-11-07',
            'amount' => '12.000.000',
            'description' => 'Anggaran Revisi',
            'attachment' => $slip2,
        ])->assertRedirect();

        $topup->refresh();
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($topup->attachment_path);

        // Delete topup -> file deleted and closing recalculated
        $this->actingAs($this->bpdManager)->delete(route('reports.bpd.topups.destroy', $topup))->assertRedirect();
        Storage::disk('local')->assertMissing($topup->attachment_path);
        $this->assertEquals(0.00, (float) $period->fresh()->total_topup);
    }

    public function test_excel_import_handles_datetime_cells_and_stops_before_duplicate_breakdowns_and_exports_work(): void
    {
        // Build an authentic raw workbook mimicking "Bulan Nov 25":
        // Header on row 7, real DateTimeImmutable cell, bottom Total row + duplicated rows below!
        $tempXlsx = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bpd_raw_test_' . uniqid() . '.xlsx';

        $rawWorkbookRows = collect([
            ['', 'Report Anggaran BPD Bulan Nov 2025', '', '', '', '', '', '', ''],
            ['', 'Anggaran yang masuk', '', 17633028, '', '', '', '', ''],
            ['', 'Penambahan Anggaran', '', 80000000, '', '', '', '', ''],
            ['', 'Total Pemasukan', '', 97633028, '', '', '', '', ''],
            ['', 'Anggaran yang keluar', '', 6900000, '', '', '', '', ''],
            ['', 'Sisa anggaran', '', 90733028, '', '', '', '', ''],
            ['', 'Akomodasi', 'Deskripsi', 'Biaya', 'Jml', 'Jumlah', 'Keterangan', 'Tanggal', 'Ket Project'],
            ['', 'BPD & Transportasi', 'Lampung', 5000000, 1, 5000000, 'Fuad Yamani', new \DateTimeImmutable('2025-11-04'), 'Bank Lampung'],
            ['', 'Uang Penginapan', 'Bandung', 400000, 1, 400000, 'Fauji', '17/11/2025', 'BJB Bandung'],
            ['', 'BPD Lampung', 'Lampung', 1500000, 1, 1500000, '=SUM(A1:A2)', new \DateTimeImmutable('2025-11-19'), 'Bank Lampung'],
            ['', 'Total', '', '', '', 6900000, '', '', ''],
            ['', 'Transport BJB dan Bank Lampung', '', '', '', '', '', '', ''],
            ['', 'Transport BJB Bandung', 'Backup Personil', 400000, 1, 400000, 'Fauji F', '17/11/2025', ''],
        ]);

        (new FastExcel($rawWorkbookRows))->withoutHeaders()->export($tempXlsx);

        $upload = new UploadedFile($tempXlsx, 'bpd_nov_2025.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->bpdManager)->post('/reports/bpd/import', [
            'year' => 2025,
            'month' => 11,
            'file' => $upload,
        ])->assertRedirect()->assertSessionHasNoErrors();

        @unlink($tempXlsx);

        // Must import strictly the 3 main rows (and NOT double-import row 13 from the bottom block!)
        $this->assertSame(3, BpdExpense::count());
        $period = BpdPeriod::where('year', 2025)->where('month', 11)->firstOrFail();
        $this->assertEquals(6900000.00, (float) $period->total_expense);

        $lampungFirst = BpdExpense::where('person_name', 'Fuad Yamani')->firstOrFail();
        $this->assertSame('2025-11-04', $lampungFirst->expense_date->format('Y-m-d'));

        $bandung = BpdExpense::where('person_name', 'Fauji')->firstOrFail();
        $this->assertSame('2025-11-17', $bandung->expense_date->format('Y-m-d'));

        // Export PDF Monthly & Yearly
        $pdfMonthly = $this->actingAs($this->bpdManager)->get('/reports/bpd/export-pdf?mode=monthly&year=2025&month=11');
        $pdfMonthly->assertStatus(200);
        $this->assertStringStartsWith('%PDF', $pdfMonthly->getContent());

        $pdfYearly = $this->actingAs($this->bpdManager)->get('/reports/bpd/export-pdf?mode=yearly&year=2025');
        $pdfYearly->assertStatus(200);
        $this->assertStringStartsWith('%PDF', $pdfYearly->getContent());

        // Export XLSX Monthly, Yearly & Import Template
        $xlsxMonthly = $this->actingAs($this->bpdManager)->get('/reports/bpd/export-xlsx?mode=monthly&year=2025&month=11');
        $xlsxMonthly->assertStatus(200);

        $xlsxYearly = $this->actingAs($this->bpdManager)->get('/reports/bpd/export-xlsx?mode=yearly&year=2025');
        $xlsxYearly->assertStatus(200);

        $tplResp = $this->actingAs($this->bpdManager)->get('/reports/bpd/import-template');
        $tplResp->assertStatus(200);

        $service = app(\App\Services\BpdReportService::class);
        $this->assertSame("'=SUM(A1:A2)", $service->sanitizeSpreadsheetCell('=SUM(A1:A2)'));

        // Deleting a user who created BPD records must be blocked to protect financial audit trail
        $this->assertGreaterThan(0, $this->bpdManager->getHistoricalRecordsCount());
        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $this->bpdManager))
            ->assertRedirect();
        $this->assertNotNull(User::find($this->bpdManager->id));

        // Semicolon CSV import (Indonesian Excel regional CSV default) + Total Pengeluaran summary stop
        $tempCsv = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bpd_semicolon_' . uniqid() . '.csv';
        file_put_contents($tempCsv, "Kategori;Akomodasi;Deskripsi;Biaya;Jml;Keterangan;Tanggal;Ket Project\nTiket Transportasi;Tiket PP;CGK-SUB;2.500.000;2;Tim IT;20/11/2025;Rollout Cabang\nTotal Pengeluaran;;;;;5.000.000;;\nBackup;Duplicate Row;Ignored;400.000;1;Test;20/11/2025;X\n");
        $csvUpload = new UploadedFile($tempCsv, 'bpd_semi.csv', 'text/csv', null, true);

        $this->actingAs($this->bpdManager)->post('/reports/bpd/import', [
            'year' => 2025,
            'month' => 11,
            'file' => $csvUpload,
        ])->assertRedirect()->assertSessionHasNoErrors();
        @unlink($tempCsv);

        $this->assertSame(4, BpdExpense::count());
        $importedCsv = BpdExpense::where('project_name', 'Rollout Cabang')->firstOrFail();
        $this->assertEquals(5000000.00, (float) $importedCsv->total_amount);

        // Update & delete expense recalculates chain & receipt cleanup works cleanly
        $receiptFile = UploadedFile::fake()->image('struk.jpg');
        $this->actingAs($this->bpdManager)->put(route('reports.bpd.expenses.update', $importedCsv), [
            'category' => 'Tiket Transportasi',
            'title' => 'Tiket PP Updated',
            'description' => 'CGK-SUB',
            'unit_cost' => '3.000.000',
            'quantity' => 2,
            'person_name' => 'Tim IT',
            'expense_date' => '2025-11-20',
            'project_name' => 'Rollout Cabang',
            'receipt' => $receiptFile,
        ])->assertRedirect();

        $importedCsv->refresh();
        $receiptPath = $importedCsv->receipt_path;
        Storage::disk('local')->assertExists($receiptPath);
        $this->actingAs($this->bpdManager)->get(route('reports.bpd.expenses.receipt', $importedCsv))->assertStatus(200);
        $this->actingAs($this->otherSupervisor)->get(route('reports.bpd.expenses.receipt', $importedCsv))->assertStatus(403);
        $this->assertEquals(12900000.00, (float) $period->fresh()->total_expense);

        $this->actingAs($this->bpdManager)->delete(route('reports.bpd.expenses.destroy', $importedCsv))->assertRedirect();
        Storage::disk('local')->assertMissing($receiptPath);
        $this->assertEquals(6900000.00, (float) $period->fresh()->total_expense);
    }

    public function test_regression_guards_decimal_cents_locked_successor_cross_month_move_and_audit_summary(): void
    {
        $service = app(\App\Services\BpdReportService::class);

        // 1. Multi-decimal precision parser must NOT multiply fractional cents by 100x/1000x
        $this->assertEquals(150000.50, $service->parseMoneyValue('150000.50'));
        $this->assertEquals(150000.50, $service->parseMoneyValue('150000.500'));
        $this->assertEquals(17633028.00, $service->parseMoneyValue('Rp17,633,028'));
        $this->assertEquals(-500000.00, $service->parseMoneyValue('-500.000', true));

        // Decimal input via controller must preserve exact cents without 100x blow-up
        $this->actingAs($this->bpdManager)->post('/reports/bpd/expenses', [
            'year' => 2025,
            'month' => 11,
            'expense_date' => '2025-11-10',
            'category' => 'Claim Transport',
            'title' => 'Tol & Parkir',
            'unit_cost' => '150000.50',
            'quantity' => 2,
            'person_name' => 'Andi',
            'project_name' => 'Bank Lampung',
        ])->assertRedirect();

        $expense = BpdExpense::firstOrFail();
        $this->assertEquals(150000.50, (float) $expense->unit_cost);
        $this->assertEquals(300001.00, (float) $expense->total_amount);

        // 2. Relocate expense from Nov 2025 -> Dec 2025 explicitly and verify totals move
        $this->actingAs($this->bpdManager)->put(route('reports.bpd.expenses.update', $expense), [
            'target_year' => 2025,
            'target_month' => 12,
            'category' => 'Claim Transport',
            'title' => 'Tol & Parkir',
            'unit_cost' => '150.000',
            'quantity' => 2,
            'person_name' => 'Andi',
            'expense_date' => '2025-12-02',
            'project_name' => 'Bank Lampung',
        ])->assertRedirect();

        $nov = BpdPeriod::where('year', 2025)->where('month', 11)->firstOrFail();
        $des = BpdPeriod::where('year', 2025)->where('month', 12)->firstOrFail();
        $this->assertEquals(0.00, (float) $nov->total_expense);
        $this->assertEquals(300000.00, (float) $des->total_expense);
        $this->assertSame($des->id, $expense->fresh()->bpd_period_id);

        // 3. Locking Dec 2025 (with carry-over dependency) blocks backdated writes to Nov 2025
        $this->actingAs($this->bpdManager)->patch(route('reports.bpd.period.toggle-lock', $des))->assertRedirect();
        $this->actingAs($this->bpdManager)->post('/reports/bpd/topups', [
            'year' => 2025,
            'month' => 11,
            'topup_date' => '2025-11-15',
            'amount' => '1.000.000',
            'description' => 'Backdated Blocked',
        ])->assertSessionHas('error');
        $this->assertSame(0, BpdTopup::count());
        $this->assertEquals(-300000.00, (float) $des->fresh()->closing_balance);

        // 4. AuditLog summary resolves target cleanly even on model-null yearly exports
        $this->actingAs($this->bpdManager)->get('/reports/bpd/export-pdf?mode=yearly&year=2025')->assertStatus(200);
        $exportAudit = AuditLog::where('event', 'exported')->latest('id')->firstOrFail();
        $this->assertSame('Laporan BPD Tahunan 2025 (PDF)', $exportAudit->target_summary);
    }

    public function test_role_permission_grouping_isolates_reports_and_bpd_from_finance_po_substring(): void
    {
        $groups = \App\Http\Controllers\Admin\RoleController::groupedPermissions();

        $laporanKey = __('Laporan');
        $keuanganKey = __('Keuangan');

        $this->assertArrayHasKey($laporanKey, $groups);
        $laporanNames = array_column($groups[$laporanKey], 'name');
        $this->assertContains('view-reports', $laporanNames);
        $this->assertContains('export-reports', $laporanNames);
        $this->assertContains('view-bpd-report', $laporanNames);
        $this->assertContains('manage-bpd-report', $laporanNames);
        $this->assertContains('export-bpd-report', $laporanNames);

        if (isset($groups[$keuanganKey])) {
            $keuanganNames = array_column($groups[$keuanganKey], 'name');
            $this->assertNotContains('view-reports', $keuanganNames);
            $this->assertNotContains('export-reports', $keuanganNames);
            $this->assertNotContains('view-bpd-report', $keuanganNames);
            $this->assertNotContains('manage-bpd-report', $keuanganNames);
            $this->assertNotContains('export-bpd-report', $keuanganNames);
        }

        // Role & Izin create/edit pages render Laporan section properly without PO hijacking
        $editResp = $this->actingAs($this->admin)->get(route('admin.roles.edit', Role::findByName('supervisor', 'web')));
        $editResp->assertStatus(200);
        $editResp->assertSee('Laporan BPD (Bulanan & Tahunan)');

        // Custom dynamic role assigned to user cannot be deleted until users are reassigned
        $customRole = Role::create(['name' => 'koordinator_bpd', 'guard_name' => 'web']);
        $customRole->syncPermissions(['view-bpd-report']);
        $this->otherSupervisor->assignRole($customRole);

        $this->actingAs($this->admin)
            ->delete(route('admin.roles.destroy', $customRole))
            ->assertSessionHas('error');
        $this->assertNotNull(Role::findByName('koordinator_bpd', 'web'));

        // Protected system role cannot be renamed even via forged request
        $spvRole = Role::findByName('supervisor', 'web');
        $this->actingAs($this->admin)
            ->put(route('admin.roles.update', $spvRole), [
                'name' => 'supervisor_renamed',
                'permissions' => ['create-document'],
            ])
            ->assertSessionHas('error');
        $this->assertSame('supervisor', $spvRole->fresh()->name);
    }

    private function createIsolatedSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('employee_id')->nullable();
            $table->string('department')->nullable();
            $table->string('division')->nullable();
            $table->string('position')->nullable();
            $table->string('phone')->nullable();
            $table->string('avatar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('annual_leave_balance')->default(12);
            $table->integer('sick_leave_used')->default(0);
            $table->string('locale')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code')->unique();
            $table->string('director_role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('system_features', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('event');
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->text('url')->nullable();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('approver_id');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('status')->default('pending');
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bpd_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->decimal('manual_opening_balance', 15, 2)->nullable();
            $table->decimal('total_topup', 15, 2)->default(0);
            $table->decimal('total_expense', 15, 2)->default(0);
            $table->decimal('closing_balance', 15, 2)->default(0);
            $table->string('status', 20)->default('open');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });

        Schema::create('bpd_topups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bpd_period_id');
            $table->date('topup_date');
            $table->decimal('amount', 15, 2);
            $table->string('description', 255);
            $table->text('notes')->nullable();
            $table->string('attachment_path', 500)->nullable();
            $table->string('attachment_original_name', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('bpd_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bpd_period_id');
            $table->string('category', 100);
            $table->string('title', 255);
            $table->string('description', 255)->nullable();
            $table->decimal('unit_cost', 15, 2);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('total_amount', 15, 2);
            $table->string('person_name', 255);
            $table->date('expense_date');
            $table->string('project_name', 255);
            $table->string('receipt_path', 500)->nullable();
            $table->string('receipt_original_name', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }
}
