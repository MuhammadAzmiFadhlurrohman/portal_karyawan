<?php

namespace App\Modules\Gomsn\Services;

use App\Models\Attendance;
use App\Models\Lembur;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FcmService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class OvertimeService
{
    /**
     * Submit overtime request (§8.2).
     */
    public function createOvertime(
        User $user,
        string $tanggal,
        string $jamMulai,
        string $jamSelesai,
        string $alasan,
        ?string $jenisLembur = null,
        bool $requireAttendance = false
    ): Lembur {
        if (empty(trim($alasan))) {
            throw new InvalidArgumentException('Alasan lembur wajib diisi.');
        }

        $date = Carbon::parse($tanggal)->toDateString();

        if ($requireAttendance) {
            $attendance = Attendance::query()
                ->where('user_id', $user->id)
                ->whereDate('date', $date)
                ->where(function ($q) {
                    $q->whereIn('status', ['present', 'late'])
                      ->orWhereNotNull('clock_in_at');
                })
                ->first();

            if (! $attendance) {
                throw new Exception('Belum ada data absensi. Silakan absen sebelum mengajukan lembur.');
            }
        }

        $start = Carbon::parse("{$date} {$jamMulai}");
        $end = Carbon::parse("{$date} {$jamSelesai}");

        // Handle cross-midnight overtime (+24 hours) (§8.2)
        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        $durasiMenit = (int) $start->diffInMinutes($end);

        // Max 12 hours (720 minutes) per day
        if ($durasiMenit > 720) {
            throw new Exception('Batas lembur per hari maksimal adalah 12 jam (720 menit).');
        }

        // Overlapping check (§8.2)
        $hasOverlap = Lembur::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['pending', 'approved', 'approved_atasan', 'paid'])
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('jam_mulai', [$start, $end])
                    ->orWhereBetween('jam_selesai', [$start, $end])
                    ->orWhere(function ($q2) use ($start, $end) {
                        $q2->where('jam_mulai', '<=', $start)
                            ->where('jam_selesai', '>=', $end);
                    });
            })
            ->exists();

        if ($hasOverlap) {
            throw new Exception('Jadwal lembur bertabrakan dengan pengajuan lembur Anda yang lain.');
        }

        $nomor = 'LBR-'.Carbon::now()->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(2)));

        $isHrdRequester = $user->hasRole('hrd') || str_contains(strtolower((string) ($user->division ?? '')), 'hrd');
        $targetAtasan = $isHrdRequester ? null : $this->resolveSupervisorForUser($user);

        $lembur = Lembur::query()->create([
            'nomor_lembur' => $nomor,
            'jenis_lembur' => $jenisLembur ?? 'Lembur Hari Kerja',
            'user_id' => $user->id,
            'atasan_id' => $targetAtasan?->id,
            'tanggal' => $date,
            'jam_mulai' => $start,
            'jam_selesai' => $end,
            'durasi_menit' => $durasiMenit,
            'alasan' => $alasan,
            'status' => $isHrdRequester ? 'approved_atasan' : 'pending',
            'approver_id' => $isHrdRequester ? $user->id : null,
            'approved_at' => $isHrdRequester ? Carbon::now() : null,
        ]);

        AuditLogger::record(
            action: 'lembur.create',
            auditable: $lembur,
            newValues: ['nomor' => $nomor, 'durasi_menit' => $durasiMenit, 'atasan_id' => $targetAtasan?->id, 'status' => $lembur->status],
            reason: $isHrdRequester
                ? "Pengajuan lembur HRD dibuat oleh {$user->name} dan otomatis diteruskan ke Finance"
                : "Pengajuan lembur dibuat oleh {$user->name} untuk atasan " . ($targetAtasan?->name ?? 'Divisi'),
            actorId: $user->id
        );

        try {
            $tanggalFmt = $lembur->tanggal ? Carbon::parse($lembur->tanggal)->translatedFormat('d F Y') : date('d/m/Y');
            if ($isHrdRequester) {
                $financeIds = User::query()
                    ->where('is_active', true)
                    ->where('id', '!=', $user->id)
                    ->whereHas('roles', fn ($q) => $q->whereIn('name', ['finance', 'super_admin']))
                    ->pluck('id')
                    ->toArray();

                if (! empty($financeIds)) {
                    app(\App\Services\FcmService::class)->sendToUsers(
                        userIds: $financeIds,
                        eventType: 'lembur',
                        title: 'Lembur HRD Siap Diproses Finance',
                        body: "{$user->name} mengajukan lembur ({$lembur->nomor_lembur}) untuk tanggal {$tanggalFmt} dan langsung diteruskan ke Finance.",
                        deepLink: route('gomsn.overtime.index', ['user_id' => $user->id]),
                        extraData: ['reference_id' => $lembur->id, 'tag' => 'lembur-hrd-finance-' . $lembur->id]
                    );
                }
            } elseif ($targetAtasan?->id) {
                app(\App\Services\FcmService::class)->sendToUsers(
                    userIds: $targetAtasan->id,
                    eventType: 'lembur',
                    title: 'Pengajuan Lembur Baru',
                    body: "{$user->name} mengajukan lembur ({$lembur->nomor_lembur}) untuk tanggal {$tanggalFmt}.",
                    deepLink: route('gomsn.overtime.index', ['user_id' => $user->id]),
                    extraData: ['reference_id' => $lembur->id, 'tag' => 'lembur-submit-' . $lembur->id]
                );
            }
        } catch (\Throwable) {}

        return $lembur;
    }

    /**
     * Update overtime by supervisor or authorized user (§8.2).
     */
    public function updateOvertime(
        Lembur $lembur,
        string $tanggal,
        string $jamMulai,
        string $jamSelesai,
        string $alasan,
        ?string $jenisLembur,
        User $actor,
        bool $bypassMaxDuration = false
    ): Lembur {
        if (empty(trim($alasan))) {
            throw new InvalidArgumentException('Alasan lembur wajib diisi.');
        }

        $date = Carbon::parse($tanggal)->toDateString();
        $start = Carbon::parse("{$date} {$jamMulai}");
        $end = Carbon::parse("{$date} {$jamSelesai}");

        // Handle cross-midnight overtime (+24 hours) (§8.2)
        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        $durasiMenit = (int) $start->diffInMinutes($end);

        // Max 12 hours (720 minutes) per day (kecuali admin penuh)
        if (! $bypassMaxDuration && $durasiMenit > 720) {
            throw new Exception('Batas lembur per hari maksimal adalah 12 jam (720 menit).');
        }

        $oldValues = [
            'tanggal' => $lembur->tanggal?->format('Y-m-d'),
            'jam_mulai' => $lembur->jam_mulai?->format('H:i'),
            'jam_selesai' => $lembur->jam_selesai?->format('H:i'),
            'durasi_menit' => $lembur->durasi_menit,
            'alasan' => $lembur->alasan,
            'jenis_lembur' => $lembur->jenis_lembur,
        ];

        $lembur->tanggal = $date;
        $lembur->jam_mulai = $start;
        $lembur->jam_selesai = $end;
        $lembur->durasi_menit = $durasiMenit;
        $lembur->alasan = $alasan;
        if (! empty($jenisLembur)) {
            $lembur->jenis_lembur = $jenisLembur;
        }
        $lembur->save();

        if ($lembur->is_reconciled) {
            $this->reconcileWithAttendance($lembur);
        }

        AuditLogger::record(
            action: 'lembur.update_by_atasan',
            auditable: $lembur,
            oldValues: $oldValues,
            newValues: [
                'tanggal' => $date,
                'jam_mulai' => $start->format('H:i'),
                'jam_selesai' => $end->format('H:i'),
                'durasi_menit' => $durasiMenit,
                'alasan' => $alasan,
                'jenis_lembur' => $lembur->jenis_lembur,
            ],
            reason: "Pengajuan lembur {$lembur->nomor_lembur} disesuaikan/diedit oleh atasan {$actor->name}",
            actorId: $actor->id
        );

        return $lembur;
    }

    /**
     * Resolve the appropriate supervisor for a user based on their division (§8.2).
     */
    public function resolveSupervisorForUser(User $user): ?User
    {
        // 1. If user has explicit supervisor_id and supervisor is active, use that
        if ($user->supervisor_id) {
            $sup = User::where('id', $user->supervisor_id)->where('is_active', true)->first();
            if ($sup) {
                return $sup;
            }
        }

        $division = trim($user->division ?? '');

        // 2. Find Atasan with matching division
        if (! empty($division)) {
            $roleName = match (strtolower($division)) {
                'teknik', 'lapangan', 'maintenance' => 'atasan_teknik',
                'noc', 'network', 'jaringan' => 'atasan_noc',
                'umum', 'ga', 'general' => 'atasan_umum',
                default => null,
            };

            if ($roleName) {
                $supervisorByRole = User::where('is_active', true)
                    ->where('id', '!=', $user->id)
                    ->whereHas('roles', function ($q) use ($roleName) {
                        $q->where('name', $roleName);
                    })
                    ->first();

                if ($supervisorByRole) {
                    return $supervisorByRole;
                }
            }

            $supervisorByDivision = User::where('is_active', true)
                ->where('id', '!=', $user->id)
                ->whereRaw('LOWER(division) = ?', [strtolower($division)])
                ->where(function ($q) {
                    $q->whereHas('permissions', function ($p) {
                        $p->where('name', 'gomsn.lembur.approve');
                    })->orWhereHas('roles', function ($r) {
                        $r->whereIn('name', ['atasan', 'atasan_teknik', 'atasan_noc', 'atasan_umum', 'manager_teknisi']);
                    });
                })
                ->first();

            if ($supervisorByDivision) {
                return $supervisorByDivision;
            }
        }

        // 3. Fallback: any active atasan
        return User::where('is_active', true)
            ->where('id', '!=', $user->id)
            ->where(function ($q) {
                $q->whereHas('permissions', function ($p) {
                    $p->where('name', 'gomsn.lembur.approve');
                })->orWhereHas('roles', function ($r) {
                    $r->whereIn('name', ['atasan', 'atasan_teknik', 'atasan_noc', 'atasan_umum', 'manager_teknisi', 'super_admin']);
                });
            })
            ->first();
    }

    /**
     * Supervisor approval for overtime (§8.2).
     */
    public function approveSupervisor(Lembur $lembur, User $supervisor): Lembur
    {
        if ($lembur->user_id === $supervisor->id) {
            throw new Exception('Pemisahan tugas: Anda tidak boleh menyetujui lembur Anda sendiri.');
        }

        if ($lembur->status !== 'pending') {
            throw new Exception("Lembur berstatus {$lembur->status} tidak dapat disetujui.");
        }

        $lembur->status = 'approved_atasan';
        $lembur->approver_id = $supervisor->id;
        $lembur->approved_at = Carbon::now();
        $lembur->save();

        // Perform attendance reconciliation (§8.2)
        $this->reconcileWithAttendance($lembur);

        AuditLogger::record(
            action: 'lembur.approve',
            auditable: $lembur,
            newValues: ['status' => 'approved_atasan', 'approver' => $supervisor->name],
            reason: 'Lembur disetujui Atasan',
            actorId: $supervisor->id
        );

        try {
            $tanggalFmt = $lembur->tanggal ? Carbon::parse($lembur->tanggal)->translatedFormat('d F Y') : '';
            app(\App\Services\FcmService::class)->sendToUsers(
                userIds: $lembur->user_id,
                eventType: 'lembur',
                title: 'Pengajuan Lembur Disetujui',
                body: "Pengajuan lembur {$lembur->nomor_lembur} tanggal {$tanggalFmt} telah disetujui Atasan ({$supervisor->name}).",
                deepLink: route('gomsn.overtime.index', ['view_mode' => 'saya']),
                extraData: ['reference_id' => $lembur->id, 'tag' => 'lembur-approved-' . $lembur->id]
            );
        } catch (\Throwable) {}

        return $lembur;
    }

    /**
     * Supervisor rejection for overtime (§8.2).
     */
    public function rejectSupervisor(Lembur $lembur, User $supervisor, ?string $reason = null): Lembur
    {
        if ($lembur->user_id === $supervisor->id) {
            throw new Exception('Pemisahan tugas: Anda tidak boleh menolak lembur Anda sendiri.');
        }

        if ($lembur->status !== 'pending') {
            throw new Exception("Lembur berstatus {$lembur->status} tidak dapat ditolak.");
        }

        $lembur->status = 'rejected';
        $lembur->approver_id = $supervisor->id;
        $lembur->rejection_reason = $reason ?? 'Pengajuan lembur ditolak oleh atasan.';
        $lembur->save();

        AuditLogger::record(
            action: 'lembur.reject',
            auditable: $lembur,
            newValues: ['status' => 'rejected', 'approver' => $supervisor->name, 'reason' => $reason],
            reason: 'Lembur ditolak Atasan',
            actorId: $supervisor->id
        );

        try {
            app(\App\Services\FcmService::class)->sendToUsers(
                userIds: $lembur->user_id,
                eventType: 'lembur',
                title: 'Pengajuan Lembur Ditolak',
                body: "Lembur {$lembur->nomor_lembur} ditolak Atasan ({$supervisor->name}): " . ($reason ?? 'Tidak memenuhi kriteria.'),
                deepLink: route('gomsn.overtime.index', ['view_mode' => 'saya']),
                extraData: ['reference_id' => $lembur->id, 'tag' => 'lembur-rejected-' . $lembur->id]
            );
        } catch (\Throwable) {}

        return $lembur;
    }

    /**
     * Reconcile overtime with attendance clock-out data (§8.2).
     */
    public function reconcileWithAttendance(Lembur $lembur): Lembur
    {
        $attendance = Attendance::query()
            ->where('user_id', $lembur->user_id)
            ->whereDate('date', $lembur->tanggal)
            ->first();

        $lembur->is_reconciled = true;

        $clockOutRaw = $attendance?->clock_out_at ?? $attendance?->clock_out;

        if (! $attendance || ! $clockOutRaw) {
            $lembur->reconciliation_flag = 'DISCREPANCY_OVER_TOLERANCE';
            $lembur->actual_clockout_at = null;
            $lembur->actual_diff_minutes = $lembur->durasi_menit;
        } else {
            $clockOut = Carbon::parse($clockOutRaw);
            $lemburEnd = Carbon::parse($lembur->jam_selesai);
            $diffMinutes = (int) abs($clockOut->diffInMinutes($lemburEnd));

            $lembur->actual_clockout_at = $clockOut;
            $lembur->actual_diff_minutes = $diffMinutes;

            // Flag if discrepancy > 30 minutes for Finance review (§8.2)
            if ($diffMinutes > 30) {
                $lembur->reconciliation_flag = 'DISCREPANCY_OVER_TOLERANCE';
            } else {
                $lembur->reconciliation_flag = 'NORMAL';
            }
        }

        $lembur->save();

        return $lembur;
    }

    /**
     * Mark overtime as paid by Finance (§8.2).
     */
    public function payOvertime(Lembur $lembur, User $financeUser, string $reference): Lembur
    {
        if (! in_array($lembur->status, ['approved', 'approved_atasan'])) {
            throw new Exception('Hanya lembur yang sudah disetujui atasan yang dapat dibayarkan.');
        }

        $lembur->status = 'paid';
        $lembur->paid_at = Carbon::now();
        $lembur->paid_by = $financeUser->id;
        $lembur->payment_reference = $reference;
        $lembur->save();

        AuditLogger::record(
            action: 'lembur.pay',
            auditable: $lembur,
            newValues: ['status' => 'paid', 'payment_reference' => $reference],
            reason: "Lembur dibayarkan oleh Finance {$financeUser->name}",
            actorId: $financeUser->id
        );

        return $lembur;
    }

    /**
     * Override overtime status directly by Admin anytime (Atasan & Finance status).
     */
    public function applyAdminStatus(
        Lembur $lembur,
        User $actor,
        string $targetStatus,
        ?string $rejectionReason = null,
        ?string $paymentReference = null
    ): Lembur {
        $oldValues = [
            'status' => $lembur->status,
            'approver_id' => $lembur->approver_id,
            'paid_by' => $lembur->paid_by,
            'payment_reference' => $lembur->payment_reference,
            'rejection_reason' => $lembur->rejection_reason,
        ];

        $now = Carbon::now();

        if ($targetStatus === 'pending') {
            $lembur->status = 'pending';
            $lembur->approver_id = null;
            $lembur->approved_at = null;
            $lembur->rejection_reason = null;
            $lembur->paid_at = null;
            $lembur->paid_by = null;
            $lembur->payment_reference = null;
            $lembur->is_reconciled = false;
            $lembur->reconciliation_flag = null;
            $lembur->actual_clockout_at = null;
            $lembur->actual_diff_minutes = null;
            $lembur->save();
        } elseif ($targetStatus === 'approved_atasan') {
            $lembur->status = 'approved_atasan';
            $lembur->approver_id = $lembur->approver_id ?? $actor->id;
            $lembur->approved_at = $lembur->approved_at ?? $now;
            $lembur->rejection_reason = null;
            $lembur->paid_at = null;
            $lembur->paid_by = null;
            $lembur->payment_reference = null;
            $lembur->save();
            $this->reconcileWithAttendance($lembur);
        } elseif ($targetStatus === 'paid') {
            $lembur->status = 'paid';
            $lembur->approver_id = $lembur->approver_id ?? $actor->id;
            $lembur->approved_at = $lembur->approved_at ?? $now;
            $lembur->rejection_reason = null;
            $lembur->paid_at = $lembur->paid_at ?? $now;
            $lembur->paid_by = $lembur->paid_by ?? $actor->id;
            $lembur->payment_reference = trim((string) $paymentReference) !== ''
                ? trim((string) $paymentReference)
                : ($lembur->payment_reference ?: 'PAY-ADM-' . $now->format('Ymd') . '-' . $lembur->id);
            $lembur->save();
            $this->reconcileWithAttendance($lembur);
        } elseif ($targetStatus === 'rejected') {
            $lembur->status = 'rejected';
            $lembur->approver_id = $lembur->approver_id ?? $actor->id;
            $lembur->approved_at = null;
            $lembur->rejection_reason = trim((string) $rejectionReason) !== ''
                ? trim((string) $rejectionReason)
                : 'Ditolak oleh Admin.';
            $lembur->paid_at = null;
            $lembur->paid_by = null;
            $lembur->payment_reference = null;
            $lembur->save();
        } else {
            throw new InvalidArgumentException("Status lembur tidak valid: {$targetStatus}");
        }

        AuditLogger::record(
            action: 'lembur.admin_status_override',
            auditable: $lembur,
            oldValues: $oldValues,
            newValues: [
                'status' => $lembur->status,
                'payment_reference' => $lembur->payment_reference,
                'rejection_reason' => $lembur->rejection_reason,
            ],
            reason: "Status lembur {$lembur->nomor_lembur} diubah menjadi {$lembur->status} oleh Admin {$actor->name}",
            actorId: $actor->id
        );

        return $lembur;
    }

    /**
     * Delete overtime request anytime by Admin.
     */
    public function deleteOvertime(Lembur $lembur, User $actor): void
    {
        AuditLogger::record(
            action: 'lembur.deleted_by_admin',
            auditable: $lembur,
            oldValues: [
                'nomor_lembur' => $lembur->nomor_lembur,
                'user_id' => $lembur->user_id,
                'tanggal' => $lembur->tanggal?->format('Y-m-d'),
                'durasi_menit' => $lembur->durasi_menit,
                'status' => $lembur->status,
            ],
            reason: "Pengajuan lembur {$lembur->nomor_lembur} dihapus oleh Admin {$actor->name}",
            actorId: $actor->id
        );

        $lembur->delete();
    }

    /**
     * Send reminder notifications to supervisors on the 13th if there are pending overtime requests
     * before payroll disbursement on the 15th.
     *
     * @return array{total_pending: int, notified_supervisors: int, details: array<int, array<string, mixed>>}
     */
    public function sendMonthlyPendingReminders(?Carbon $now = null, bool $force = false): array
    {
        $evalNow = $now ? $now->copy()->setTimezone('Asia/Jakarta') : Carbon::now('Asia/Jakarta');
        $periodKey = $evalNow->format('Y-m');

        $pendingOvertimes = Lembur::query()
            ->with(['user', 'atasan'])
            ->where('status', 'pending')
            ->orderBy('tanggal')
            ->get();

        if ($pendingOvertimes->isEmpty()) {
            return [
                'total_pending' => 0,
                'notified_supervisors' => 0,
                'details' => [],
            ];
        }

        // Group pending overtimes by target supervisor user ID
        $groupedBySupervisor = [];
        foreach ($pendingOvertimes as $lembur) {
            $targetIds = [];

            if ($lembur->atasan_id && $lembur->atasan && $lembur->atasan->is_active) {
                $targetIds[] = (int) $lembur->atasan_id;
            } elseif ($lembur->user?->supervisor_id) {
                $sup = User::query()->where('id', $lembur->user->supervisor_id)->where('is_active', true)->first();
                if ($sup) {
                    $targetIds[] = (int) $sup->id;
                }
            }

            // Fallback ke atasan satu divisi jika atasan_id & supervisor_id tidak terisi
            if (empty($targetIds) && $lembur->user?->division) {
                $targetIds = User::query()
                    ->where('is_active', true)
                    ->where('division', $lembur->user->division)
                    ->where('id', '!=', $lembur->user_id)
                    ->whereHas('roles', fn ($q) => $q->whereIn('name', [
                        'atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum', 'manager_teknisi', 'kepala_teknisi', 'head_of_division',
                    ]))
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->toArray();
            }

            foreach (array_unique($targetIds) as $supId) {
                $groupedBySupervisor[$supId][] = $lembur;
            }
        }

        $fcmService = app(FcmService::class);
        $notifiedCount = 0;
        $details = [];

        foreach ($groupedBySupervisor as $supervisorId => $items) {
            $supervisor = User::query()->where('id', $supervisorId)->where('is_active', true)->first();
            if (! $supervisor) {
                continue;
            }

            $dedupKey = "lembur_monthly_reminder_{$supervisor->id}_{$periodKey}";
            $alreadyNotified = ! $force && (
                Cache::has($dedupKey) ||
                NotificationLog::query()
                    ->where('user_id', $supervisor->id)
                    ->where('event_type', 'lembur')
                    ->where('payload->title', 'Pengingat Approval Lembur (Pencairan Tgl 15)')
                    ->whereYear('created_at', $evalNow->year)
                    ->whereMonth('created_at', $evalNow->month)
                    ->exists()
            );

            if ($alreadyNotified) {
                continue;
            }

            $count = count($items);
            $employeeNames = collect($items)
                ->map(fn (Lembur $l) => $l->user?->name)
                ->filter()
                ->unique()
                ->values();

            $namesPreview = $employeeNames->take(3)->implode(', ');
            if ($employeeNames->count() > 3) {
                $namesPreview .= ' +' . ($employeeNames->count() - 3) . ' lainnya';
            }

            $title = 'Pengingat Approval Lembur (Pencairan Tgl 15)';
            $body = "Halo {$supervisor->name}, terdapat {$count} pengajuan lembur karyawan"
                . ($namesPreview !== '' ? " ({$namesPreview})" : '')
                . ' yang belum disetujui. Mohon segera di-approve sebelum pencairan tanggal 15.';

            $deepLink = route('gomsn.overtime.index', ['status' => 'pending']);

            $fcmService->sendToUsers(
                userIds: $supervisor->id,
                eventType: 'lembur',
                title: $title,
                body: $body,
                deepLink: $deepLink,
                extraData: [
                    'category' => 'warning',
                    'tag' => "lembur-monthly-reminder-{$supervisor->id}-{$periodKey}",
                    'pending_count' => (string) $count,
                ]
            );

            Cache::put($dedupKey, true, now()->addDays(20));

            $notifiedCount++;
            $details[] = [
                'supervisor_id' => $supervisor->id,
                'supervisor_name' => $supervisor->name,
                'pending_count' => $count,
            ];
        }

        return [
            'total_pending' => $pendingOvertimes->count(),
            'notified_supervisors' => $notifiedCount,
            'details' => $details,
        ];
    }
}
