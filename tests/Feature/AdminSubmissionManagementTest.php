<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\Lembur;
use App\Models\Pengajuan;
use App\Models\PengajuanApproval;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSubmissionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_edit_override_status_and_delete_overtime_anytime(): void
    {
        $admin = User::factory()->create(['division' => 'IT']);
        $admin->assignRole('admin');

        $karyawan = User::factory()->create(['division' => 'Teknik']);
        $karyawan->assignRole('karyawan');

        $lembur = Lembur::create([
            'nomor_lembur' => 'LBR-ADM-001',
            'jenis_lembur' => 'Lembur Hari Kerja',
            'user_id' => $karyawan->id,
            'tanggal' => Carbon::now()->toDateString(),
            'jam_mulai' => Carbon::now()->setTime(17, 0),
            'jam_selesai' => Carbon::now()->setTime(19, 0),
            'durasi_menit' => 120,
            'alasan' => 'Maintenance ODP',
            'status' => 'paid',
            'paid_at' => Carbon::now(),
            'paid_by' => $admin->id,
            'payment_reference' => 'PAY-OLD-01',
        ]);

        // Admin sees Edit & Hapus buttons even on paid overtime
        $viewResp = $this->actingAs($admin)->get(route('gomsn.overtime.index', [
            'user_id' => $karyawan->id,
            'bulan' => Carbon::now()->month,
            'tahun' => Carbon::now()->year,
        ]));
        $viewResp->assertStatus(200);
        $viewResp->assertSee('Edit');
        $viewResp->assertSee('Hapus');

        // Create a pending overtime and verify Admin sees Edit/Hapus outside without external Setujui/Tolak form buttons
        $pendingLembur = Lembur::create([
            'nomor_lembur' => 'LBR-ADM-PEND',
            'jenis_lembur' => 'Lembur Hari Kerja',
            'user_id' => $karyawan->id,
            'tanggal' => Carbon::now()->toDateString(),
            'jam_mulai' => Carbon::now()->setTime(17, 0),
            'jam_selesai' => Carbon::now()->setTime(19, 0),
            'durasi_menit' => 120,
            'alasan' => 'Pending check',
            'status' => 'pending',
        ]);
        $pendingViewResp = $this->actingAs($admin)->get(route('gomsn.overtime.index', [
            'user_id' => $karyawan->id,
            'bulan' => Carbon::now()->month,
            'tahun' => Carbon::now()->year,
        ]));
        $pendingViewResp->assertStatus(200);
        $pendingViewResp->assertDontSee(route('gomsn.overtime.approve', $pendingLembur->id), false);
        $pendingViewResp->assertDontSee(route('gomsn.overtime.reject', $pendingLembur->id), false);
        $pendingViewResp->assertSee('Edit Lembur &amp; Status (Admin)', false);

        // Admin can edit paid overtime and revert status back to approved_atasan
        $updateResp = $this->actingAs($admin)->put(route('gomsn.overtime.update', $lembur), [
            'tanggal' => Carbon::now()->toDateString(),
            'jenis_lembur' => 'Piket Hari Libur',
            'jam_mulai' => '18:00',
            'jam_selesai' => '21:00',
            'alasan' => 'Revisi admin lembur',
            'status' => 'approved_atasan',
        ]);
        $updateResp->assertSessionHasNoErrors();

        $lembur->refresh();
        $this->assertSame('approved_atasan', $lembur->status);
        $this->assertSame('Piket Hari Libur', $lembur->jenis_lembur);
        $this->assertSame(180, $lembur->durasi_menit);
        $this->assertSame('Revisi admin lembur', $lembur->alasan);
        $this->assertNull($lembur->paid_at);

        // Admin can change status to paid with custom reference
        $payResp = $this->actingAs($admin)->put(route('gomsn.overtime.update', $lembur), [
            'tanggal' => Carbon::now()->toDateString(),
            'jenis_lembur' => 'Piket Hari Libur',
            'jam_mulai' => '18:00',
            'jam_selesai' => '21:00',
            'alasan' => 'Sudah dibayar',
            'status' => 'paid',
            'payment_reference' => 'PAY-ADM-999',
        ]);
        $payResp->assertSessionHasNoErrors();

        $lembur->refresh();
        $this->assertSame('paid', $lembur->status);
        $this->assertSame('PAY-ADM-999', $lembur->payment_reference);
        $this->assertNotNull($lembur->paid_at);

        // Non-admin cannot delete overtime
        $this->actingAs($karyawan)->delete(route('gomsn.overtime.destroy', $lembur))->assertStatus(403);

        // Admin can delete overtime anytime
        $deleteResp = $this->actingAs($admin)->delete(route('gomsn.overtime.destroy', $lembur));
        $deleteResp->assertSessionHasNoErrors();
        $this->assertSoftDeleted('lembur', ['id' => $lembur->id]);
    }

    public function test_admin_can_edit_override_status_and_delete_attendance_correction_anytime(): void
    {
        $admin = User::factory()->create(['division' => 'IT']);
        $admin->assignRole('admin');

        $karyawan = User::factory()->create(['division' => 'Teknik']);
        $karyawan->assignRole('karyawan');

        $targetDate = Carbon::now('Asia/Jakarta')->subDays(2)->toDateString();
        $correction = AttendanceCorrection::create([
            'user_id' => $karyawan->id,
            'date' => $targetDate,
            'requested_status' => 'present',
            'requested_attendance_type' => 'office',
            'requested_clock_in_time' => '08:00:00',
            'requested_clock_out_time' => '17:00:00',
            'reason' => 'Lupa absen masuk',
            'status' => 'pending_supervisor',
        ]);

        // Admin edits & approves correction in one go -> syncs Attendance
        $approveResp = $this->actingAs($admin)->put(route('attendance.corrections.update', $correction), [
            'date' => $targetDate,
            'requested_status' => 'present',
            'requested_attendance_type' => 'field',
            'requested_clock_in_time' => '08:15',
            'requested_clock_out_time' => '17:30',
            'reason' => 'Diedit & disetujui admin',
            'status' => 'approved',
        ]);
        $approveResp->assertSessionHasNoErrors();

        $correction->refresh();
        $this->assertSame('approved', $correction->status);
        $this->assertSame('field', $correction->requested_attendance_type);
        $this->assertNotNull($correction->attendance_id);

        $att = Attendance::findOrFail($correction->attendance_id);
        $this->assertSame('correction', $att->source);
        $this->assertSame('field', $att->attendance_type);

        // Admin views approved tab and sees Edit/Hapus
        $viewResp = $this->actingAs($admin)->get(route('attendance.corrections.approvals', ['status' => 'approved']));
        $viewResp->assertStatus(200);
        $viewResp->assertSee('Edit Pengajuan Absen (Admin)');

        // Admin reverts approved correction to rejected -> Attendance source='correction' resets cleanly
        $rejectResp = $this->actingAs($admin)->put(route('attendance.corrections.update', $correction), [
            'date' => $targetDate,
            'requested_status' => 'present',
            'requested_attendance_type' => 'field',
            'requested_clock_in_time' => '08:15',
            'requested_clock_out_time' => '17:30',
            'reason' => 'Bukti tidak sesuai',
            'status' => 'rejected',
            'rejected_reason' => 'Ditolak setelah audit admin',
        ]);
        $rejectResp->assertSessionHasNoErrors();

        $correction->refresh();
        $this->assertSame('rejected', $correction->status);
        $this->assertSame('Ditolak setelah audit admin', $correction->rejected_reason);

        $att->refresh();
        $this->assertSame('absent', $att->status);
        $this->assertNull($att->clock_in_at);

        // Non-admin blocked from admin edit & delete
        $this->actingAs($karyawan)->put(route('attendance.corrections.update', $correction), [
            'date' => $targetDate,
            'requested_status' => 'present',
            'requested_attendance_type' => 'office',
            'requested_clock_in_time' => '08:00',
            'requested_clock_out_time' => '17:00',
            'reason' => 'Percobaan ilegal',
            'status' => 'approved',
        ])->assertStatus(403);
        $this->actingAs($karyawan)->delete(route('attendance.corrections.destroy', $correction))->assertStatus(403);

        // Admin deletes correction anytime
        $deleteResp = $this->actingAs($admin)->delete(route('attendance.corrections.destroy', $correction));
        $deleteResp->assertSessionHasNoErrors();
        $this->assertSoftDeleted('attendance_corrections', ['id' => $correction->id]);
    }

    public function test_admin_can_edit_override_status_and_delete_leave_anytime_with_balance_sync(): void
    {
        $admin = User::factory()->create(['division' => 'IT']);
        $admin->assignRole('admin');

        $hrd = User::factory()->create(['division' => 'HRD']);
        $hrd->assignRole('hrd');

        $karyawan = User::factory()->create(['division' => 'Teknik']);
        $karyawan->assignRole('karyawan');

        $monday = Carbon::now('Asia/Jakarta')->next('Monday');
        $year = (int) $monday->format('Y');
        $balance = LeaveBalance::create([
            'user_id' => $karyawan->id,
            'year' => $year,
            'annual_quota' => 12,
            'used_days' => 0,
            'alpa_deducted_days' => 0,
            'remaining_days' => 12,
        ]);

        $leave = Leave::create([
            'user_id' => $karyawan->id,
            'leave_type' => 'annual',
            'start_date' => $monday->toDateString(),
            'end_date' => $monday->toDateString(),
            'working_days' => 1,
            'reason' => 'Acara keluarga',
            'status' => 'pending_hrd',
            'is_alpa_conversion' => false,
        ]);

        // Admin edits and approves 2-day annual leave -> balance deducts 2 & Attendance synced
        $tuesday = $monday->copy()->addDay();
        $approveResp = $this->actingAs($admin)->put(route('attendance.leaves.update', $leave), [
            'leave_type' => 'annual',
            'start_date' => $monday->toDateString(),
            'end_date' => $tuesday->toDateString(),
            'reason' => 'Acara keluarga 2 hari',
            'status' => 'approved',
        ]);
        $approveResp->assertSessionHasNoErrors();

        $leave->refresh();
        $balance->refresh();
        $this->assertSame('approved', $leave->status);
        $this->assertSame(2, $leave->working_days);
        $this->assertSame(2, $balance->used_days);
        $this->assertSame(10, $balance->remaining_days);
        $this->assertSame(2, Attendance::where('user_id', $karyawan->id)->where('status', 'cuti')->count());

        // Admin sees Edit & Hapus on approved leaves page
        $viewResp = $this->actingAs($admin)->get(route('attendance.leaves.approvals', ['status' => 'approved']));
        $viewResp->assertStatus(200);
        $viewResp->assertSee('Edit Pengajuan Cuti');

        // Non-admin (including HRD & employee) cannot call admin update/delete routes
        $this->actingAs($hrd)->put(route('attendance.leaves.update', $leave), [
            'leave_type' => 'annual',
            'start_date' => $monday->toDateString(),
            'end_date' => $monday->toDateString(),
            'reason' => 'HRD test',
            'status' => 'rejected',
        ])->assertStatus(403);
        $this->actingAs($karyawan)->delete(route('attendance.leaves.destroy', $leave))->assertStatus(403);

        // Admin deletes approved leave -> balance is restored cleanly & leave attendance deleted
        $deleteResp = $this->actingAs($admin)->delete(route('attendance.leaves.destroy', $leave));
        $deleteResp->assertSessionHasNoErrors();

        $balance->refresh();
        $this->assertSame(0, $balance->used_days);
        $this->assertSame(12, $balance->remaining_days);
        $this->assertSame(0, Attendance::where('user_id', $karyawan->id)->where('status', 'cuti')->count());
        $this->assertSoftDeleted('leaves', ['id' => $leave->id]);
    }

    public function test_hrd_pengajuan_and_lembur_bypass_atasan_directly_to_finance(): void
    {
        $hrd = User::factory()->create(['division' => 'HRD']);
        $hrd->assignRole('hrd');

        $finance = User::factory()->create(['division' => 'Finance']);
        $finance->assignRole('finance');

        $atasan = User::factory()->create(['division' => 'Teknik']);
        $atasan->assignRole('atasan');

        $karyawan = User::factory()->create(['division' => 'Teknik']);
        $karyawan->assignRole('karyawan');

        // 1. HRD create page hides Atasan dropdown and shows direct-to-Finance banner
        $createPage = $this->actingAs($hrd)->get(route('gomsn.pengajuan.create'));
        $createPage->assertOk();
        $createPage->assertSee('Langsung Diteruskan ke Finance');
        $createPage->assertDontSee('Pilih Atasan Penyetuju');

        // 2. HRD submits Pengajuan -> automatically status 'menunggu_finance' without atasan_id
        $storeResp = $this->actingAs($hrd)->post(route('gomsn.pengajuan.store'), [
            'jenis' => 'DANA',
            'keterangan' => 'Pembelian perlengkapan onboarding karyawan baru',
            'items' => [
                [
                    'keperluan_dana' => 'Lainnya',
                    'keperluan_lainnya' => 'ATK Onboarding',
                    'jumlah' => 2,
                    'harga_satuan' => 150000,
                ],
            ],
        ]);
        $storeResp->assertSessionHasNoErrors();
        $storeResp->assertRedirect(route('gomsn.pengajuan.index'));

        $hrdPengajuan = Pengajuan::query()->where('user_id', $hrd->id)->latest('id')->firstOrFail();
        $this->assertSame('menunggu_finance', $hrdPengajuan->status);
        $this->assertSame('finance', $hrdPengajuan->current_approver_stage);
        $this->assertTrue(
            PengajuanApproval::query()
                ->where('pengajuan_id', $hrdPengajuan->id)
                ->where('stage', 'atasan')
                ->where('action', 'approved')
                ->exists()
        );

        // Finance immediately sees HRD's submission in their queue
        $financeList = $this->actingAs($finance)->get(route('gomsn.pengajuan.index'));
        $financeList->assertOk();
        $financeList->assertSee($hrdPengajuan->nomor_pengajuan);

        // Regular employee still routes to Atasan first
        $empStore = $this->actingAs($karyawan)->post(route('gomsn.pengajuan.store'), [
            'jenis' => 'DANA',
            'keterangan' => 'BBM Operasional Lapangan',
            'atasan_id' => $atasan->id,
            'items' => [
                [
                    'keperluan_dana' => 'Bensin Motor',
                    'jumlah' => 1,
                    'harga_satuan' => 50000,
                ],
            ],
        ]);
        $empStore->assertSessionHasNoErrors();
        $empPengajuan = Pengajuan::query()->where('user_id', $karyawan->id)->latest('id')->firstOrFail();
        $this->assertSame('menunggu_atasan', $empPengajuan->status);

        // 3. HRD submits Overtime -> automatically status 'approved_atasan' for Finance payment
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        Attendance::query()->create([
            'user_id' => $hrd->id,
            'date' => $today,
            'status' => 'present',
            'source' => 'face',
            'clock_in_at' => Carbon::now('Asia/Jakarta')->setTime(8, 0),
        ]);

        $lemburResp = $this->actingAs($hrd)->post(route('gomsn.overtime.store'), [
            'tanggal' => $today,
            'jenis_lembur' => 'Lembur Hari Kerja',
            'jam_mulai' => '17:30',
            'jam_selesai' => '19:30',
            'alasan' => 'Rekap payroll akhir bulan',
        ]);
        $lemburResp->assertSessionHasNoErrors();

        $hrdLembur = Lembur::query()->where('user_id', $hrd->id)->latest('id')->firstOrFail();
        $this->assertSame('approved_atasan', $hrdLembur->status);
        $this->assertNull($hrdLembur->atasan_id);
        $this->assertSame($hrd->id, $hrdLembur->approver_id);

        $financeLembur = $this->actingAs($finance)->get(route('gomsn.overtime.index'));
        $financeLembur->assertOk();
        $financeLembur->assertSee($hrdLembur->nomor_lembur);
    }
}
