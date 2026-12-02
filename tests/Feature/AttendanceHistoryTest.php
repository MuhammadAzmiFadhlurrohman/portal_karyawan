<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendanceHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::create([
            'key' => 'denda_terlambat_per_menit',
            'group' => 'attendance',
            'label' => 'Tarif Denda',
            'value' => '250',
            'type' => 'integer',
        ]);
    }

    public function test_authenticated_user_can_view_attendance_history(): void
    {
        $user = User::create([
            'name' => 'Budi Pratama',
            'username' => 'budi_p',
            'email' => 'budi@gomsn.net',
            'employee_code' => 'KR20268',
            'phone' => '08123456789',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->get(route('attendance.history'));

        $response->assertOk();
        $response->assertSee('Riwayat Absen');
        $response->assertSee('TOTAL HADIR');
    }

    public function test_authenticated_user_can_view_keuangan_absen(): void
    {
        $user = User::create([
            'name' => 'Budi Pratama',
            'username' => 'budi_p',
            'email' => 'budi@gomsn.net',
            'employee_code' => 'KR20268',
            'phone' => '08123456789',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->get(route('attendance.deductions'));

        $response->assertOk();
        $response->assertSee('Keuangan Absen');
        $response->assertDontSee('Ajukan Koreksi Status Absensi');
    }

    public function test_supervisor_can_approve_attendance_correction_and_attendance_updates_directly(): void
    {
        $employee = User::create([
            'name' => 'Karyawan Test',
            'username' => 'karyawan_test',
            'email' => 'karyawan@gomsn.net',
            'employee_code' => 'KR001',
            'phone' => '08123456781',
            'division' => 'Teknik',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);

        $supervisor = User::create([
            'name' => 'Atasan Teknik',
            'username' => 'atasan_teknik',
            'email' => 'atasan@gomsn.net',
            'employee_code' => 'AT001',
            'phone' => '08123456782',
            'division' => 'Teknik',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);

        \Spatie\Permission\Models\Role::findOrCreate('atasan');
        $supervisor->assignRole('atasan');

        $testDate = Carbon::now('Asia/Jakarta')->subDays(2)->toDateString();

        // Initial late attendance
        $attendance = \App\Models\Attendance::create([
            'user_id' => $employee->id,
            'date' => $testDate,
            'status' => 'late',
            'attendance_type' => 'office',
            'clock_in_at' => "{$testDate} 08:35:00",
            'clock_out_at' => "{$testDate} 17:00:00",
            'late_minutes' => 20,
            'work_duration_minutes' => 505,
        ]);

        // Employee submits correction
        $response = $this->actingAs($employee)->post(route('attendance.corrections.store'), [
            'date' => $testDate,
            'requested_status' => 'present',
            'requested_attendance_type' => 'office',
            'requested_clock_in_time' => '08:10',
            'requested_clock_out_time' => '17:05',
            'reason' => 'Perbaikan data karena kendala absensi biometrik',
        ]);

        $response->assertSessionHas('status');

        $correction = \App\Models\AttendanceCorrection::where('user_id', $employee->id)->firstOrFail();
        $this->assertEquals('pending_supervisor', $correction->status);

        // Supervisor views approvals page
        $approvalView = $this->actingAs($supervisor)->get(route('attendance.corrections.approvals'));
        $approvalView->assertOk();
        $approvalView->assertSee('Karyawan Test');
        $approvalView->assertSee('Perbaikan data karena kendala absensi biometrik');

        // Supervisor approves correction
        $approveResponse = $this->actingAs($supervisor)->post(route('attendance.corrections.approve-supervisor', $correction));
        $approveResponse->assertRedirect();

        // Verify Attendance record updated directly!
        $attendance->refresh();
        $this->assertEquals('present', $attendance->status);
        $this->assertEquals("{$testDate} 08:10:00", $attendance->clock_in_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->assertEquals("{$testDate} 17:05:00", $attendance->clock_out_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->assertEquals(0, $attendance->late_minutes);

        $correction->refresh();
        $this->assertEquals('approved', $correction->status);
    }

    public function test_admin_mobile_menu_and_history_page_include_riwayat_dan_laporan_absensi_karyawan(): void
    {
        $admin = User::create([
            'name' => 'Admin Mobile Menu',
            'username' => 'admin_mobile_menu',
            'email' => 'admin.mobile@gomsn.net',
            'employee_code' => 'ADM99',
            'phone' => '08123456799',
            'division' => 'Teknik',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        \Spatie\Permission\Models\Role::findOrCreate('admin');
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get(route('attendance.history'));
        $response->assertOk();
        $response->assertSee('Riwayat & Laporan');
        $response->assertSee('Laporan Absensi Karyawan');
        $response->assertSee(route('attendance.reports'), false);
    }

    public function test_admin_attendance_report_supports_ajax_in_place_edit_and_quick_status(): void
    {
        $admin = User::create([
            'name' => 'Admin Report AJAX',
            'username' => 'admin_report_ajax',
            'email' => 'admin.report@gomsn.net',
            'employee_code' => 'ADM98',
            'phone' => '08123456798',
            'division' => 'Teknik',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        \Spatie\Permission\Models\Role::findOrCreate('admin');
        $admin->assignRole('admin');

        $employee = User::create([
            'name' => 'Karyawan Report',
            'username' => 'karyawan_report_ajax',
            'email' => 'karyawan.report@gomsn.net',
            'employee_code' => 'EMP98',
            'phone' => '08123456797',
            'division' => 'Teknik',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);

        $date = '2026-12-02';

        $page = $this->actingAs($admin)->get(route('attendance.reports', ['date' => $date]));
        $page->assertOk();
        $page->assertSee('id="attendance-report-body"', false);
        $page->assertSee('submitEditForm', false);
        $page->assertSee("data-report-user-id=\"{$employee->id}\"", false);

        $quickRes = $this->actingAs($admin)->postJson(route('attendance.reports.quick-status'), [
            'user_id' => $employee->id,
            'date' => $date,
            'status' => 'present',
        ]);
        $quickRes->assertOk()->assertJson(['success' => true]);

        $editRes = $this->actingAs($admin)->postJson(route('attendance.reports.update'), [
            'user_id' => $employee->id,
            'date' => $date,
            'status' => 'late',
            'clock_in' => '08:45:00',
            'clock_out' => '17:00:00',
            'notes' => 'Edit tanpa refresh halaman',
        ]);
        $editRes->assertOk()->assertJson(['success' => true]);

        $att = \App\Models\Attendance::query()
            ->where('user_id', $employee->id)
            ->whereDate('date', $date)
            ->firstOrFail();

        $this->assertSame('late', $att->status);
        $this->assertSame('Edit tanpa refresh halaman', $att->notes);
    }
}
