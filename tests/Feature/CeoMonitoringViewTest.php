<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CeoMonitoringViewTest extends TestCase
{
    use RefreshDatabase;

    protected User $ceo;
    protected User $karyawan;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('ceo', 'web');
        Role::findOrCreate('karyawan_teknik', 'web');

        $this->ceo = User::factory()->create([
            'name' => 'Yudiana Arifin',
            'email' => 'ceo@msn.co.id',
            'division' => 'Direksi',
        ]);
        $this->ceo->assignRole('ceo');

        $this->karyawan = User::factory()->create([
            'name' => 'Dede Rahman',
            'email' => 'dede@msn.co.id',
            'division' => 'Teknik',
        ]);
        $this->karyawan->assignRole('karyawan_teknik');
    }

    public function test_ceo_sees_pengajuan_employee_cards_instead_of_details_table(): void
    {
        Pengajuan::create([
            'nomor_pengajuan' => 'MSN-2026-001',
            'jenis' => 'BELI',
            'user_id' => $this->karyawan->id,
            'judul' => 'Pengadaan Kabel Fiber',
            'keperluan' => 'Proyek OSP',
            'nominal_total' => 500000,
            'status' => 'menunggu_atasan',
        ]);

        $response = $this->actingAs($this->ceo)->get(route('gomsn.pengajuan.index'));

        $response->assertStatus(200);
        $response->assertSee('Ringkasan Pengajuan Per Karyawan');
        $response->assertSee('Dede Rahman');
        $response->assertSee('1 Pengajuan');
        // Standard table column headers must not be rendered for CEO
        $response->assertDontSee('No. Pengajuan');
        $response->assertDontSee('Total Pengajuan</th>', false);
    }

    public function test_ceo_sees_overtime_cards_without_detail_action_button(): void
    {
        $response = $this->actingAs($this->ceo)->get(route('gomsn.overtime.index'));

        $response->assertStatus(200);
        $response->assertSee('Daftar Karyawan Lembur');
        $response->assertSee('Total Pengajuan');
        $response->assertSee('Total Disetujui');
        $response->assertSee('Menunggu Persetujuan');
        $response->assertSee('Total Uang Lembur');

        // Detail table section must not be rendered for CEO even if user_id query param is supplied
        $responseDetail = $this->actingAs($this->ceo)->get(route('gomsn.overtime.index', ['user_id' => $this->karyawan->id]));
        $responseDetail->assertStatus(200);
        $responseDetail->assertDontSee('Tabel Detail Lembur');
    }

    public function test_ceo_accesses_attendance_employee_recap_and_redirects_away_from_details(): void
    {
        $responseRecap = $this->actingAs($this->ceo)->get(route('attendance.employee-recap'));
        $responseRecap->assertStatus(200);
        $responseRecap->assertSee('Rekap Absensi Karyawan');
        // CEO must not see the "Lihat Detail" link
        $responseRecap->assertDontSee('Lihat Detail');

        // CEO accessing individual detail is redirected back to recap
        $responseDetail = $this->actingAs($this->ceo)->get(route('attendance.employee-recap.show', ['user' => $this->karyawan->id]));
        $responseDetail->assertRedirect(route('attendance.employee-recap', [
            'year' => (int) now('Asia/Jakarta')->format('Y'),
            'month' => (int) now('Asia/Jakarta')->format('n'),
        ]));

        // CEO accessing daily reports is redirected to employee-recap
        $responseReports = $this->actingAs($this->ceo)->get(route('attendance.reports'));
        $responseReports->assertRedirect(route('attendance.employee-recap'));

        // CEO accessing attendance index is redirected to employee-recap
        $responseAttendance = $this->actingAs($this->ceo)->get(route('attendance.index'));
        $responseAttendance->assertRedirect(route('attendance.employee-recap'));
    }
}
