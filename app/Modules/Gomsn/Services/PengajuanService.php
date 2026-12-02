<?php

namespace App\Modules\Gomsn\Services;

use App\Models\MasterMaterial;
use App\Models\MaterialMovement;
use App\Models\Pengajuan;
use App\Models\PengajuanApproval;
use App\Models\PengajuanDanaDetail;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FcmService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PengajuanService
{
    /**
     * Check if user has overdue pending realization > 7 days (§8.1).
     */
    public function hasOverdueRealization(User $user): bool
    {
        return Pengajuan::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['dicairkan', 'menunggu_bukti'])
            ->where('realisasi_deadline', '<', Carbon::now())
            ->exists();
    }

    /**
     * Generate unique pengajuan number.
     * DANA: PND-..., BELI: PBL-..., STOK: PST-...
     */
    public function generateNomor(string $jenis): string
    {
        $prefix = match (strtoupper($jenis)) {
            'BELI' => 'PBL',
            'STOK', 'BARANG' => 'PST',
            'PERMINTAAN' => 'PRM',
            default => 'PND',
        };
        $date = Carbon::now()->format('Ymd');
        $random = strtoupper(bin2hex(random_bytes(2)));

        return "{$prefix}-{$date}-{$random}";
    }

    /**
     * Create pengajuan with item details and calculate total (§8.1).
     * Supports kinds: DANA, BELI, STOK, PERMINTAAN
     *
     * @param  array{judul: string, keperluan: string, jenis: string}  $data
     * @param  list<array{deskripsi: string, jumlah: int, harga_satuan: float, master_material_id?: int|null}>  $items
     */
    public function createPengajuan(User $user, array $data, array $items = []): Pengajuan
    {
        // Block if user has overdue realization (§8.1)
        if ($this->hasOverdueRealization($user)) {
            throw new Exception('Pengajuan baru diblokir: Anda memiliki nota realisasi pengajuan sebelumnya yang tertunggak lebih dari 7 hari.');
        }

        return DB::transaction(function () use ($user, $data, $items): Pengajuan {
            $rawJenis = strtoupper($data['jenis'] ?? 'DANA');
            if ($rawJenis === 'BARANG') {
                $rawJenis = 'STOK';
            }
            $jenis = in_array($rawJenis, ['DANA', 'BELI', 'STOK', 'PERMINTAAN'], true) ? $rawJenis : 'DANA';
            $nomor = $this->generateNomor($jenis);

            $pengajuan = Pengajuan::query()->create([
                'nomor_pengajuan' => $nomor,
                'jenis' => $jenis,
                'user_id' => $user->id,
                'atasan_id' => ! empty($data['atasan_id']) ? (int) $data['atasan_id'] : null,
                'judul' => $data['judul'] ?? $data['keperluan'] ?? 'Pengajuan Operasional',
                'keperluan' => $data['keperluan'] ?? $data['judul'] ?? 'Keperluan Operasional',
                'status' => 'draft',
                'nominal_total' => 0.00,
            ]);

            $total = 0.0;
            foreach ($items as $item) {
                $qty = max(1, (int) ($item['jumlah'] ?? $item['qty'] ?? 1));
                $price = ($jenis === 'STOK') ? 0.0 : max(0.0, (float) ($item['harga_satuan'] ?? $item['estimated_unit_price'] ?? 0.0));
                $subtotal = $qty * $price;
                $total += $subtotal;
                $materialId = !empty($item['master_material_id']) ? (int) $item['master_material_id'] : null;

                // If material is selected, use its name if deskripsi is empty
                $deskripsi = $item['deskripsi'] ?? $item['item_name'] ?? null;
                if (!$deskripsi && $materialId) {
                    $mat = MasterMaterial::find($materialId);
                    $deskripsi = $mat ? "{$mat->nama} ({$mat->satuan})" : 'Material Stok';
                }

                PengajuanDanaDetail::query()->create([
                    'pengajuan_id' => $pengajuan->id,
                    'master_material_id' => $materialId,
                    'deskripsi' => $deskripsi ?? 'Item Pengajuan',
                    'jumlah' => $qty,
                    'harga_satuan' => $price,
                    'subtotal' => $subtotal,
                ]);
            }

            // Check executive approval threshold from system_settings (§8.1)
            $threshold = (float) SystemSetting::get('pengajuan.executive_threshold', 5000000);
            $requiresExecutive = ($jenis !== 'STOK') && ($total > $threshold);

            $pengajuan->nominal_total = $total;
            $pengajuan->requires_executive_approval = $requiresExecutive;
            $pengajuan->save();

            AuditLogger::record(
                action: 'pengajuan.create',
                auditable: $pengajuan,
                newValues: ['nomor' => $nomor, 'nominal_total' => $total],
                reason: "Pengajuan {$jenis} dibuat sebagai draft",
                actorId: $user->id
            );

            return $pengajuan;
        });
    }

    /**
     * Update an existing pengajuan by owner (draft/menunggu_atasan only) or Admin anytime.
     */
    public function updatePengajuan(Pengajuan $pengajuan, User $user, array $data, array $items = []): Pengajuan
    {
        $isAdminOverride = $user->hasRole(['super_admin', 'admin']);

        if (! $isAdminOverride && $pengajuan->user_id !== $user->id) {
            throw new Exception('Hanya pemilik pengajuan yang dapat mengubah data pengajuan.');
        }

        $hasApproved = $pengajuan->approvals()->where('action', 'approved')->exists();
        if (! $isAdminOverride && ($hasApproved || ! in_array($pengajuan->status, ['draft', 'menunggu_atasan'], true))) {
            throw new Exception('Pengajuan tidak dapat diedit karena sudah disetujui atau sedang dalam proses finance / telah selesai / ditolak.');
        }

        return DB::transaction(function () use ($pengajuan, $user, $data, $items, $isAdminOverride): Pengajuan {
            $rawJenis = strtoupper($data['jenis'] ?? $pengajuan->jenis);
            if ($rawJenis === 'BARANG') {
                $rawJenis = 'STOK';
            }
            $jenis = in_array($rawJenis, ['DANA', 'BELI', 'STOK', 'PERMINTAAN'], true) ? $rawJenis : $pengajuan->jenis;

            $pengajuan->jenis = $jenis;
            if (array_key_exists('atasan_id', $data)) {
                $pengajuan->atasan_id = ! empty($data['atasan_id']) ? (int) $data['atasan_id'] : null;
            }
            if (isset($data['judul']) || isset($data['keperluan'])) {
                $keperluan = $data['keperluan'] ?? $data['judul'] ?? $pengajuan->keperluan;
                $pengajuan->judul = $keperluan;
                $pengajuan->keperluan = $keperluan;
            }

            // Replace existing details with updated items
            $pengajuan->details()->delete();

            $total = 0.0;
            foreach ($items as $item) {
                $qty = max(1, (int) ($item['jumlah'] ?? $item['qty'] ?? 1));
                $price = ($jenis === 'STOK') ? 0.0 : max(0.0, (float) ($item['harga_satuan'] ?? $item['estimated_unit_price'] ?? 0.0));
                $subtotal = $qty * $price;
                $total += $subtotal;
                $materialId = ! empty($item['master_material_id']) ? (int) $item['master_material_id'] : null;

                $deskripsi = $item['deskripsi'] ?? $item['item_name'] ?? null;
                if (! $deskripsi && $materialId) {
                    $mat = MasterMaterial::find($materialId);
                    $deskripsi = $mat ? "{$mat->nama} ({$mat->satuan})" : 'Material Stok';
                }

                PengajuanDanaDetail::query()->create([
                    'pengajuan_id' => $pengajuan->id,
                    'master_material_id' => $materialId,
                    'deskripsi' => $deskripsi ?? 'Item Pengajuan',
                    'jumlah' => $qty,
                    'harga_satuan' => $price,
                    'subtotal' => $subtotal,
                ]);
            }

            $threshold = (float) SystemSetting::get('pengajuan.executive_threshold', 5000000);
            $requiresExecutive = ($jenis !== 'STOK') && ($total > $threshold);

            $pengajuan->nominal_total = $total;
            $pengajuan->requires_executive_approval = $requiresExecutive;
            $pengajuan->save();

            if ($isAdminOverride && (isset($data['admin_atasan_status']) || isset($data['admin_finance_status']))) {
                $this->applyAdminApprovalStatuses(
                    pengajuan: $pengajuan,
                    admin: $user,
                    atasanStatus: (string) ($data['admin_atasan_status'] ?? 'pending'),
                    financeStatus: (string) ($data['admin_finance_status'] ?? 'pending'),
                    atasanNotes: $data['admin_atasan_notes'] ?? null,
                    financeNotes: $data['admin_finance_notes'] ?? null
                );
            }

            AuditLogger::record(
                action: $isAdminOverride ? 'pengajuan.admin_update' : 'pengajuan.update',
                auditable: $pengajuan,
                newValues: [
                    'jenis' => $jenis,
                    'nominal_total' => $total,
                    'keperluan' => $pengajuan->keperluan,
                    'status' => $pengajuan->status,
                ],
                reason: $isAdminOverride
                    ? "Pengajuan {$pengajuan->nomor_pengajuan} diperbarui oleh Admin {$user->name}"
                    : "Pengajuan {$pengajuan->nomor_pengajuan} diperbarui oleh pemohon",
                actorId: $user->id
            );

            return $pengajuan;
        });
    }

    /**
     * Allow Admin / Super Admin to override Atasan and Finance approval stages and sync overall status.
     */
    public function applyAdminApprovalStatuses(
        Pengajuan $pengajuan,
        User $admin,
        string $atasanStatus,
        string $financeStatus,
        ?string $atasanNotes = null,
        ?string $financeNotes = null
    ): Pengajuan {
        if (! $admin->hasRole(['super_admin', 'admin'])) {
            throw new Exception('Hanya Admin yang berhak mengubah status persetujuan Atasan dan Finance.');
        }

        $atasanStatus = in_array($atasanStatus, ['pending', 'approved', 'rejected'], true) ? $atasanStatus : 'pending';
        $financeStatus = in_array($financeStatus, ['pending', 'approved', 'rejected'], true) ? $financeStatus : 'pending';

        return DB::transaction(function () use ($pengajuan, $admin, $atasanStatus, $financeStatus, $atasanNotes, $financeNotes): Pengajuan {
            $upsertStage = function (string $stage, string $action, ?string $notes) use ($pengajuan, $admin): void {
                $existing = PengajuanApproval::query()
                    ->where('pengajuan_id', $pengajuan->id)
                    ->where('stage', $stage)
                    ->latest('id')
                    ->first();

                // Clean duplicates for that stage so history/badge remains consistent
                PengajuanApproval::query()
                    ->where('pengajuan_id', $pengajuan->id)
                    ->where('stage', $stage)
                    ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                    ->delete();

                $defaultNote = match ("{$stage}_{$action}") {
                    'atasan_approved' => "Disetujui Atasan (diatur Admin {$admin->name})",
                    'atasan_rejected' => "Ditolak Atasan (diatur Admin {$admin->name})",
                    'finance_approved' => "Disetujui Finance (diatur Admin {$admin->name})",
                    'finance_rejected' => "Ditolak Finance (diatur Admin {$admin->name})",
                    default => null,
                };

                $finalNotes = ($notes !== null && trim($notes) !== '')
                    ? trim($notes)
                    : ($existing && $existing->action === $action && $existing->notes ? $existing->notes : $defaultNote);

                if ($existing) {
                    $existing->update([
                        'action' => $action,
                        'approver_id' => $existing->action === $action && $existing->approver_id ? $existing->approver_id : $admin->id,
                        'notes' => $finalNotes,
                        'created_at' => Carbon::now(),
                    ]);
                } else {
                    PengajuanApproval::query()->create([
                        'pengajuan_id' => $pengajuan->id,
                        'stage' => $stage,
                        'approver_id' => $admin->id,
                        'action' => $action,
                        'notes' => $finalNotes,
                        'created_at' => Carbon::now(),
                    ]);
                }
            };

            if ($financeStatus === 'approved') {
                $upsertStage('atasan', 'approved', $atasanNotes);
                $upsertStage('finance', 'approved', $financeNotes);

                $now = Carbon::now();
                $pengajuan->status = 'selesai';
                $pengajuan->current_approver_stage = null;
                $pengajuan->transfer_by = $pengajuan->transfer_by ?: $admin->id;
                $pengajuan->transfer_at = $pengajuan->transfer_at ?: $now;
                $pengajuan->realisasi_at = $pengajuan->realisasi_at ?: $now;
                if ($pengajuan->jenis !== 'STOK') {
                    $pengajuan->nominal_realisasi = $pengajuan->nominal_realisasi ?? $pengajuan->nominal_total;
                    $pengajuan->selisih_realisasi = $pengajuan->selisih_realisasi ?? 0;
                }
            } elseif ($financeStatus === 'rejected') {
                if ($atasanStatus === 'rejected') {
                    $upsertStage('atasan', 'rejected', $atasanNotes);
                } else {
                    $upsertStage('atasan', 'approved', $atasanNotes);
                }
                $upsertStage('finance', 'rejected', $financeNotes);

                $pengajuan->status = 'ditolak';
                $pengajuan->current_approver_stage = 'finance';
                $pengajuan->transfer_by = null;
                $pengajuan->transfer_at = null;
            } else {
                // financeStatus === 'pending'
                PengajuanApproval::query()
                    ->where('pengajuan_id', $pengajuan->id)
                    ->where('stage', 'finance')
                    ->delete();
                $pengajuan->transfer_by = null;
                $pengajuan->transfer_at = null;

                if ($atasanStatus === 'rejected') {
                    $upsertStage('atasan', 'rejected', $atasanNotes);
                    $pengajuan->status = 'ditolak';
                    $pengajuan->current_approver_stage = 'atasan';
                } elseif ($atasanStatus === 'approved') {
                    $upsertStage('atasan', 'approved', $atasanNotes);
                    $pengajuan->status = 'menunggu_finance';
                    $pengajuan->current_approver_stage = 'finance';
                } else {
                    PengajuanApproval::query()
                        ->where('pengajuan_id', $pengajuan->id)
                        ->whereIn('stage', ['atasan', 'executive'])
                        ->delete();
                    $pengajuan->status = 'menunggu_atasan';
                    $pengajuan->current_approver_stage = 'atasan';
                }
            }

            $pengajuan->save();

            AuditLogger::record(
                action: 'pengajuan.admin_status_override',
                auditable: $pengajuan,
                newValues: [
                    'atasan_status' => $atasanStatus,
                    'finance_status' => $financeStatus,
                    'status' => $pengajuan->status,
                ],
                reason: "Status Atasan ({$atasanStatus}) & Finance ({$financeStatus}) diubah oleh Admin {$admin->name}",
                actorId: $admin->id
            );

            return $pengajuan;
        });
    }

    /**
     * Soft-delete a pengajuan (Admin / Super Admin anytime).
     */
    public function deletePengajuan(Pengajuan $pengajuan, User $admin): void
    {
        if (! $admin->hasRole(['super_admin', 'admin'])) {
            throw new Exception('Hanya Admin yang dapat menghapus pengajuan.');
        }

        DB::transaction(function () use ($pengajuan, $admin): void {
            AuditLogger::record(
                action: 'pengajuan.delete',
                auditable: $pengajuan,
                oldValues: [
                    'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
                    'status' => $pengajuan->status,
                    'user_id' => $pengajuan->user_id,
                    'nominal_total' => $pengajuan->nominal_total,
                ],
                reason: "Pengajuan {$pengajuan->nomor_pengajuan} dihapus oleh Admin {$admin->name}",
                actorId: $admin->id
            );

            $pengajuan->delete();
        });
    }

    /**
     * Submit draft pengajuan to Atasan (§8.1).
     * If $directToFinance is true (e.g. self-submission by an Atasan), automatically bypasses atasan approval.
     */
    public function submitPengajuan(Pengajuan $pengajuan, User $user, bool $directToFinance = false): Pengajuan
    {
        if ($pengajuan->user_id !== $user->id) {
            throw new Exception('Hanya pemilik pengajuan yang dapat mengajukan.');
        }

        if ($pengajuan->status !== 'draft') {
            throw new Exception("Pengajuan berstatus {$pengajuan->status} tidak dapat diajukan.");
        }

        if ($this->hasOverdueRealization($user)) {
            throw new Exception('Pengajuan diblokir: Anda memiliki nota realisasi yang tertunggak.');
        }

        if ($directToFinance) {
            $roleLabel = ($user->hasRole('hrd') || str_contains(strtolower((string) ($user->division ?? '')), 'hrd'))
                ? 'HRD'
                : 'Atasan';

            if ($pengajuan->requires_executive_approval) {
                $pengajuan->status = 'menunggu_executive';
                $pengajuan->current_approver_stage = 'executive';
            } else {
                $pengajuan->status = 'menunggu_finance';
                $pengajuan->current_approver_stage = 'finance';
            }
            $pengajuan->save();

            PengajuanApproval::query()->create([
                'pengajuan_id' => $pengajuan->id,
                'stage' => 'atasan',
                'approver_id' => $user->id,
                'action' => 'approved',
                'notes' => "Pengajuan mandiri {$roleLabel} (otomatis langsung ke Finance)",
                'created_at' => Carbon::now(),
            ]);

            AuditLogger::record(
                action: 'pengajuan.submit.direct_finance',
                auditable: $pengajuan,
                newValues: ['status' => $pengajuan->status],
                reason: "Pengajuan mandiri {$roleLabel} otomatis diteruskan langsung ke Finance",
                actorId: $user->id
            );

            try {
                $financeIds = $this->getFinanceUserIds();
                app(FcmService::class)->sendToUsers(
                    userIds: $financeIds,
                    eventType: 'pengajuan',
                    title: 'Pengajuan Baru Siap Dicairkan',
                    body: "Pengajuan {$pengajuan->nomor_pengajuan} ({$pengajuan->keperluan}) dari {$user->name} siap diproses Finance.",
                    deepLink: route('gomsn.pengajuan.index'),
                    extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-submit-direct-' . $pengajuan->id]
                );
            } catch (\Throwable) {}

            return $pengajuan;
        }

        $pengajuan->status = 'menunggu_atasan';
        $pengajuan->current_approver_stage = 'atasan';
        $pengajuan->save();

        AuditLogger::record(
            action: 'pengajuan.submit',
            auditable: $pengajuan,
            newValues: ['status' => 'menunggu_atasan'],
            reason: 'Pengajuan disubmit ke Atasan',
            actorId: $user->id
        );

        try {
            if ($pengajuan->atasan_id) {
                app(FcmService::class)->sendToUsers(
                    userIds: $pengajuan->atasan_id,
                    eventType: 'pengajuan',
                    title: 'Pengajuan Baru Menunggu Persetujuan',
                    body: "{$user->name} mengajukan {$pengajuan->jenis}: {$pengajuan->keperluan}",
                    deepLink: route('gomsn.pengajuan.approvals'),
                    extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-submit-atasan-' . $pengajuan->id]
                );
            }
        } catch (\Throwable) {}

        return $pengajuan;
    }

    /**
     * Approve atasan (§8.1, AC-10).
     */
    public function approveAtasan(Pengajuan $pengajuan, User $approver, ?string $notes = null): Pengajuan
    {
        // AC-10: Strict prevention of self-approval
        if ($pengajuan->user_id === $approver->id) {
            throw new Exception('Pemisahan tugas (AC-10): Pengaju tidak boleh menyetujui pengajuannya sendiri.');
        }

        if ($pengajuan->status !== 'menunggu_atasan') {
            throw new Exception("Pengajuan berstatus {$pengajuan->status} tidak sedang menunggu persetujuan atasan.");
        }

        return DB::transaction(function () use ($pengajuan, $approver, $notes): Pengajuan {
            PengajuanApproval::query()->create([
                'pengajuan_id' => $pengajuan->id,
                'stage' => 'atasan',
                'approver_id' => $approver->id,
                'action' => 'approved',
                'notes' => $notes,
            ]);

            // Next stage: if requires executive approval (e.g. > 5jt), goes to executive, else finance
            if ($pengajuan->requires_executive_approval) {
                $pengajuan->status = 'menunggu_executive';
                $pengajuan->current_approver_stage = 'executive';
            } else {
                $pengajuan->status = 'menunggu_finance';
                $pengajuan->current_approver_stage = 'finance';
            }
            $pengajuan->save();

            AuditLogger::record(
                action: 'pengajuan.approve.atasan',
                auditable: $pengajuan,
                newValues: ['status' => $pengajuan->status],
                reason: "Disetujui Atasan {$approver->name}",
                actorId: $approver->id
            );

            try {
                // Notif ke Pemohon
                $requesterName = $pengajuan->user?->name ?? 'Karyawan';
                app(FcmService::class)->sendToUsers(
                    userIds: $pengajuan->user_id,
                    eventType: 'pengajuan',
                    title: 'Pengajuan Anda Disetujui Atasan',
                    body: "Pengajuan {$pengajuan->jenis} ({$pengajuan->keperluan}) {$pengajuan->nomor_pengajuan} disetujui oleh {$approver->name} dan diteruskan ke Finance.",
                    deepLink: route('gomsn.pengajuan.show', $pengajuan->id),
                    extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-atasan-approved-' . $pengajuan->id]
                );

                // Notif ke tahapan berikutnya (Executive atau Finance)
                if ($pengajuan->requires_executive_approval) {
                    $execIds = User::role(['ceo', 'super_admin'])->pluck('id')->toArray();
                    app(FcmService::class)->sendToUsers(
                        userIds: $execIds,
                        eventType: 'pengajuan',
                        title: 'Persetujuan Direksi Diperlukan',
                        body: "Pengajuan {$pengajuan->nomor_pengajuan} ({$requesterName}) membutuhkan persetujuan Direksi (> 1 Juta).",
                        deepLink: route('gomsn.pengajuan.approvals'),
                        extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-need-executive-' . $pengajuan->id]
                    );
                } else {
                    $financeIds = $this->getFinanceUserIds();
                    app(FcmService::class)->sendToUsers(
                        userIds: $financeIds,
                        eventType: 'pengajuan',
                        title: 'Pengajuan Siap Dicairkan',
                        body: "Pengajuan {$pengajuan->nomor_pengajuan} ({$requesterName}) telah disetujui Atasan dan siap dicairkan.",
                        deepLink: route('gomsn.pengajuan.index'),
                        extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-atasan-to-finance-' . $pengajuan->id]
                    );
                }
            } catch (\Throwable) {}

            return $pengajuan;
        });
    }

    /**
     * Approve executive (HRD / CEO) if amount > threshold (§8.1, AC-10).
     */
    public function approveExecutive(Pengajuan $pengajuan, User $approver, ?string $notes = null): Pengajuan
    {
        if ($pengajuan->user_id === $approver->id) {
            throw new Exception('Pemisahan tugas (AC-10): Pengaju tidak boleh menyetujui pengajuannya sendiri.');
        }

        if ($pengajuan->status !== 'menunggu_executive') {
            throw new Exception("Pengajuan berstatus {$pengajuan->status} tidak sedang menunggu persetujuan eksekutif.");
        }

        return DB::transaction(function () use ($pengajuan, $approver, $notes): Pengajuan {
            PengajuanApproval::query()->create([
                'pengajuan_id' => $pengajuan->id,
                'stage' => 'executive',
                'approver_id' => $approver->id,
                'action' => 'approved',
                'notes' => $notes,
            ]);

            $pengajuan->status = 'menunggu_finance';
            $pengajuan->current_approver_stage = 'finance';
            $pengajuan->save();

            AuditLogger::record(
                action: 'pengajuan.approve.executive',
                auditable: $pengajuan,
                newValues: ['status' => 'menunggu_finance'],
                reason: "Disetujui Eksekutif {$approver->name}",
                actorId: $approver->id
            );

            try {
                $requesterName = $pengajuan->user?->name ?? 'Karyawan';
                // Notif ke Pemohon
                app(FcmService::class)->sendToUsers(
                    userIds: $pengajuan->user_id,
                    eventType: 'pengajuan',
                    title: 'Pengajuan Disetujui Direksi',
                    body: "Pengajuan {$pengajuan->jenis} ({$pengajuan->keperluan}) {$pengajuan->nomor_pengajuan} telah disetujui Direksi ({$approver->name}) dan siap dicairkan.",
                    deepLink: route('gomsn.pengajuan.show', $pengajuan->id),
                    extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-exec-approved-' . $pengajuan->id]
                );

                // Notif ke Finance
                $financeIds = $this->getFinanceUserIds();
                app(FcmService::class)->sendToUsers(
                    userIds: $financeIds,
                    eventType: 'pengajuan',
                    title: 'Pengajuan Disetujui Direksi',
                    body: "Pengajuan {$pengajuan->nomor_pengajuan} ({$requesterName}) telah disetujui Direksi dan siap dicairkan.",
                    deepLink: route('gomsn.pengajuan.index'),
                    extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-exec-to-finance-' . $pengajuan->id]
                );
            } catch (\Throwable) {}

            return $pengajuan;
        });
    }

    /**
     * Release stock items by Finance for STOK pengajuan (§8.1).
     * Finance regulates warehouse inventory and approves stock release.
     */
    public function releaseStockFinance(Pengajuan $pengajuan, User $financeUser, ?string $notes = null): Pengajuan
    {
        if ($pengajuan->user_id === $financeUser->id) {
            throw new Exception('Pemisahan tugas (AC-10): Pengaju tidak boleh mengeluarkan stok untuk dirinya sendiri.');
        }

        if ($pengajuan->status !== 'menunggu_finance') {
            throw new Exception("Pengajuan berstatus {$pengajuan->status} tidak sedang menunggu persetujuan/penyerahan Finance.");
        }

        return DB::transaction(function () use ($pengajuan, $financeUser, $notes): Pengajuan {
            // Deduct stock for linked materials
            foreach ($pengajuan->details as $detail) {
                if ($detail->master_material_id) {
                    $material = MasterMaterial::lockForUpdate()->find($detail->master_material_id);
                    if ($material) {
                        $stockBefore = $material->stok_tersedia;
                        $stockAfter = max(0, $stockBefore - $detail->jumlah);
                        $material->stok_tersedia = $stockAfter;
                        $material->save();

                        MaterialMovement::create([
                            'master_material_id' => $material->id,
                            'user_id' => $pengajuan->user_id,
                            'type' => 'OUT',
                            'quantity' => $detail->jumlah,
                            'stock_before' => $stockBefore,
                            'stock_after' => $stockAfter,
                            'notes' => "Pengeluaran stok pengajuan {$pengajuan->nomor_pengajuan} disetujui Finance",
                            'created_at' => now(),
                        ]);
                    }
                }
            }

            $now = Carbon::now();
            $pengajuan->status = 'selesai';
            $pengajuan->current_approver_stage = null;
            $pengajuan->transfer_by = $financeUser->id;
            $pengajuan->transfer_at = $now;
            $pengajuan->realisasi_at = $now;
            $pengajuan->realisasi_notes = $notes ?? 'Barang telah dikeluarkan dari stok gudang dan diserahkan kepada pemohon oleh Finance.';
            $pengajuan->save();

            PengajuanApproval::query()->create([
                'pengajuan_id' => $pengajuan->id,
                'stage' => 'finance',
                'approver_id' => $financeUser->id,
                'action' => 'approved',
                'notes' => $notes ?? 'Barang stok diserahkan dan dikeluarkan oleh Finance',
            ]);

            AuditLogger::record(
                action: 'pengajuan.stock.released',
                auditable: $pengajuan,
                newValues: ['status' => 'selesai'],
                reason: "Pengeluaran stok disetujui & diserahkan oleh Finance {$financeUser->name}",
                actorId: $financeUser->id
            );

            try {
                app(FcmService::class)->sendToUsers(
                    userIds: $pengajuan->user_id,
                    eventType: 'pengajuan',
                    title: 'Barang Telah Diserahkan oleh Finance',
                    body: "Pengajuan barang {$pengajuan->nomor_pengajuan} telah disetujui & dikeluarkan dari gudang.",
                    deepLink: route('gomsn.pengajuan.show', $pengajuan->id),
                    extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-stock-released-' . $pengajuan->id]
                );
            } catch (\Throwable) {}

            return $pengajuan;
        });
    }

    /**
     * Disburse funds by Finance (§8.1).
     */
    public function disburseFinance(Pengajuan $pengajuan, User $financeUser, ?string $transferProofPath = null, ?string $notes = null): Pengajuan
    {
        if ($pengajuan->user_id === $financeUser->id) {
            throw new Exception('Pemisahan tugas (AC-10): Pengaju tidak boleh mencairkan dananya sendiri.');
        }

        if ($pengajuan->status !== 'menunggu_finance') {
            throw new Exception("Pengajuan berstatus {$pengajuan->status} tidak dapat dicairkan.");
        }

        return DB::transaction(function () use ($pengajuan, $financeUser, $transferProofPath, $notes): Pengajuan {
            $now = Carbon::now();

            // Status langsung SELESAI saat disetujui Finance, upload nota bersifat opsional
            $pengajuan->status = 'selesai';
            $pengajuan->current_approver_stage = null;
            $pengajuan->bukti_transfer_path = $transferProofPath;
            $pengajuan->transfer_at = $now;
            $pengajuan->transfer_by = $financeUser->id;
            $pengajuan->realisasi_at = $now;
            $pengajuan->nominal_realisasi = $pengajuan->nominal_total;
            $pengajuan->selisih_realisasi = 0;
            $pengajuan->save();

            PengajuanApproval::query()->create([
                'pengajuan_id' => $pengajuan->id,
                'stage' => 'finance',
                'approver_id' => $financeUser->id,
                'action' => 'approved',
                'notes' => $notes ?? ($transferProofPath ? 'Dana dicairkan via transfer' : 'Dana dicairkan via cash / tunai'),
            ]);

            AuditLogger::record(
                action: 'pengajuan.disburse',
                auditable: $pengajuan,
                newValues: ['status' => 'selesai', 'transfer_at' => $now->toDateTimeString()],
                reason: "Dana dicairkan dan diselesaikan oleh Finance {$financeUser->name}",
                actorId: $financeUser->id
            );

            try {
                app(FcmService::class)->sendToUsers(
                    userIds: $pengajuan->user_id,
                    eventType: 'pengajuan',
                    title: 'Dana Pengajuan Telah Dicairkan',
                    body: "Pengajuan {$pengajuan->jenis} ({$pengajuan->keperluan}) {$pengajuan->nomor_pengajuan} senilai Rp " . number_format($pengajuan->nominal_total, 0, ',', '.') . " telah dicairkan oleh Finance.",
                    deepLink: route('gomsn.pengajuan.show', $pengajuan->id),
                    extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-disbursed-' . $pengajuan->id]
                );
            } catch (\Throwable) {}

            return $pengajuan;
        });
    }

    /**
     * Upload realization receipt and finish pengajuan (§8.1).
     */
    public function uploadRealization(
        Pengajuan $pengajuan,
        User $user,
        float $nominalRealisasi,
        ?string $receiptPath = null,
        ?string $notes = null
    ): Pengajuan {
        if ($pengajuan->user_id !== $user->id && ! $user->hasRole(['super_admin', 'admin', 'finance'])) {
            throw new Exception('Hanya pemohon atau admin yang dapat mengunggah nota realisasi.');
        }

        if (! in_array($pengajuan->status, ['dicairkan', 'menunggu_bukti', 'selesai'], true)) {
            throw new Exception("Pengajuan berstatus {$pengajuan->status} tidak dapat memperbarui nota.");
        }

        $selisih = (float) $pengajuan->nominal_total - $nominalRealisasi;

        $pengajuan->status = 'selesai';
        $pengajuan->nominal_realisasi = $nominalRealisasi;
        $pengajuan->selisih_realisasi = $selisih;
        if ($receiptPath) {
            $pengajuan->bukti_realisasi_path = $receiptPath;
        }
        $pengajuan->realisasi_at = Carbon::now();
        if ($notes) {
            $pengajuan->realisasi_notes = $notes;
        }
        $pengajuan->save();

        AuditLogger::record(
            action: 'pengajuan.realization',
            auditable: $pengajuan,
            newValues: [
                'nominal_realisasi' => $nominalRealisasi,
                'selisih' => $selisih,
                'status' => 'selesai',
            ],
            reason: "Realisasi nota pembelian diserahkan oleh {$user->name}",
            actorId: $user->id
        );

        return $pengajuan;
    }

    /**
     * Reject pengajuan (§8.1).
     */
    public function rejectPengajuan(Pengajuan $pengajuan, User $approver, string $stage, string $reason): Pengajuan
    {
        if (empty(trim($reason))) {
            throw new InvalidArgumentException('Alasan penolakan pengajuan wajib diisi.');
        }

        return DB::transaction(function () use ($pengajuan, $approver, $stage, $reason): Pengajuan {
            $pengajuan->status = 'ditolak';
            $pengajuan->save();

            PengajuanApproval::query()->create([
                'pengajuan_id' => $pengajuan->id,
                'stage' => $stage,
                'approver_id' => $approver->id,
                'action' => 'rejected',
                'notes' => $reason,
            ]);

            AuditLogger::record(
                action: 'pengajuan.reject',
                auditable: $pengajuan,
                newValues: ['status' => 'ditolak', 'reason' => $reason],
                reason: "Pengajuan ditolak pada tahap {$stage} oleh {$approver->name}",
                actorId: $approver->id
            );

            try {
                app(FcmService::class)->sendToUsers(
                    userIds: $pengajuan->user_id,
                    eventType: 'pengajuan',
                    title: 'Pengajuan Ditolak',
                    body: "Pengajuan {$pengajuan->nomor_pengajuan} ditolak pada tahap {$stage}: {$reason}",
                    deepLink: route('gomsn.pengajuan.show', $pengajuan->id),
                    extraData: ['reference_id' => $pengajuan->id, 'tag' => 'pengajuan-rejected-' . $pengajuan->id]
                );
            } catch (\Throwable) {}

            return $pengajuan;
        });
    }

    /**
     * Get user IDs for all finance and approval-authorized personnel.
     *
     * @return array<int>
     */
    public function getFinanceUserIds(): array
    {
        return User::query()
            ->where(function ($query) {
                $query->whereHas('roles', fn ($q) => $q->whereIn('name', ['finance', 'super_admin']))
                      ->orWhereHas('permissions', fn ($q) => $q->where('name', 'gomsn.pengajuan.approve_finance'));
            })
            ->pluck('id')
            ->unique()
            ->values()
            ->toArray();
    }
}
