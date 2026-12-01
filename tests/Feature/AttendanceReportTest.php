<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use App\Modules\Attendance\Services\DeductionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AttendanceReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'super_admin']);
        Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'hrd']);
        Role::firstOrCreate(['name' => 'karyawan']);
    }

    public function test_non_admin_cannot_access_attendance_report(): void
    {
        $employee = User::factory()->create();
        $employee->assignRole('karyawan');

        $response = $this->actingAs($employee)->get(route('attendance.reports'));
        $response->assertStatus(403);
    }

    public function test_finance_role_cannot_access_attendance_report(): void
    {
        Role::firstOrCreate(['name' => 'finance']);
        $finance = User::factory()->create(['division' => 'Finance']);
        $finance->assignRole('finance');

        $response = $this->actingAs($finance)->get(route('attendance.reports'));
        $response->assertStatus(403);
    }

    public function test_admin_can_access_attendance_report(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $employee = User::factory()->create(['name' => 'Budi Santoso', 'employee_code' => 'KR1001']);

        $response = $this->actingAs($admin)->get(route('attendance.reports', ['date' => '2026-11-02']));
        $response->assertStatus(200);
        $response->assertSee('Laporan Absensi');
        $response->assertSee('Budi Santoso');
        $response->assertSee('KR1001');
    }

    public function test_admin_can_quick_update_status(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $employee = User::factory()->create();

        $response = $this->actingAs($admin)->postJson(route('attendance.reports.quick-status'), [
            'user_id' => $employee->id,
            'date' => '2026-11-02',
            'status' => 'present',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('attendances', [
            'user_id' => $employee->id,
            'status' => 'present',
        ]);
    }

    public function test_admin_can_update_attendance_record_with_times(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $employee = User::factory()->create();

        $response = $this->actingAs($admin)->post(route('attendance.reports.update'), [
            'user_id' => $employee->id,
            'date' => '2026-11-02',
            'status' => 'present',
            'clock_in' => '08:15',
            'clock_out' => '17:00',
            'notes' => 'Koreksi kehadiran oleh HRD',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('attendances', [
            'user_id' => $employee->id,
            'status' => 'present',
            'notes' => 'Koreksi kehadiran oleh HRD',
        ]);
    }

    public function test_admin_can_export_csv(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $employee = User::factory()->create(['name' => 'Siti Nurhaliza', 'employee_code' => 'KR2002']);

        $response = $this->actingAs($admin)->get(route('attendance.reports.export', ['date' => '2026-11-02']));
        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
    }

    public function test_attendance_report_displays_late_deduction_and_allows_manual_override_and_reset(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $employee = User::factory()->create(['name' => 'Andi Terlambat', 'employee_code' => 'KR3003']);

        $attendance = Attendance::query()->create([
            'user_id' => $employee->id,
            'date' => '2026-11-02',
            'attendance_type' => 'office',
            'status' => 'late',
            'source' => 'face',
            'clock_in_at' => Carbon::parse('2026-11-02 08:35:00', 'Asia/Jakarta'),
            'late_minutes' => 20,
        ]);

        // 1. Report displays automatic late deduction (20 mins * Rp 250 = Rp 5.000)
        $response = $this->actingAs($admin)->get(route('attendance.reports', ['date' => '2026-11-02']));
        $response->assertStatus(200);
        $response->assertSee('Telat 20m');
        $response->assertSee('Rp 5.000');

        // 2. Admin manually edits deduction to Rp 12.500
        $this->actingAs($admin)->post(route('attendance.reports.update'), [
            'user_id' => $employee->id,
            'date' => '2026-11-02',
            'status' => 'late',
            'clock_in' => '08:35:00',
            'clock_out' => '17:00:00',
            'deduction_mode' => 'manual',
            'deduction_amount' => 12500,
            'notes' => 'Penyesuaian potongan manual',
        ])->assertRedirect();

        $attendance->refresh();
        $this->assertEquals(12500.0, (float) $attendance->manual_deduction);

        $daily = app(DeductionService::class)->calculateDailyUserDeduction(
            $employee,
            Carbon::parse('2026-11-02', 'Asia/Jakarta')
        );
        $this->assertSame('12500.00', $daily['late_deduction']);

        $afterManual = $this->actingAs($admin)->get(route('attendance.reports', ['date' => '2026-11-02']));
        $afterManual->assertStatus(200);
        $afterManual->assertSee('Rp 12.500 (Manual)');

        // 3. Admin waives deduction by setting manual amount to 0
        $this->actingAs($admin)->post(route('attendance.reports.update'), [
            'user_id' => $employee->id,
            'date' => '2026-11-02',
            'status' => 'late',
            'clock_in' => '08:35:00',
            'clock_out' => '17:00:00',
            'deduction_mode' => 'manual',
            'deduction_amount' => 0,
            'notes' => 'Bebas potongan atas izin atasan',
        ])->assertRedirect();

        $dailyWaived = app(DeductionService::class)->calculateDailyUserDeduction(
            $employee,
            Carbon::parse('2026-11-02', 'Asia/Jakarta')
        );
        $this->assertSame('0.00', $dailyWaived['late_deduction']);

        // 4. Admin resets back to auto calculation
        $this->actingAs($admin)->post(route('attendance.reports.update'), [
            'user_id' => $employee->id,
            'date' => '2026-11-02',
            'status' => 'late',
            'clock_in' => '08:35:00',
            'clock_out' => '17:00:00',
            'deduction_mode' => 'auto',
            'notes' => 'Reset otomatis',
        ])->assertRedirect();

        $attendance->refresh();
        $this->assertNull($attendance->manual_deduction);

        $dailyAuto = app(DeductionService::class)->calculateDailyUserDeduction(
            $employee,
            Carbon::parse('2026-11-02', 'Asia/Jakarta')
        );
        $this->assertSame('5000.00', $dailyAuto['late_deduction']);
    }
}

