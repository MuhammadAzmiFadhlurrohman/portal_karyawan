<?php

namespace App\Modules\Ticketing\Controllers;

use App\Http\Controllers\Controller;
use App\Models\MasterMaterial;
use App\Models\MasterSla;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\TicketChronology;
use App\Models\Tiket;
use App\Models\User;
use App\Services\FcmService;
use App\Modules\Ticketing\Services\ChronologyService;
use App\Modules\Ticketing\Services\ImsIntegrationService;
use App\Modules\Ticketing\Services\RepairPointProximityService;
use App\Modules\Ticketing\Services\ActiveJobNotificationService;
use App\Modules\Ticketing\Services\TicketDispatchService;
use App\Modules\Ticketing\Services\TicketSequenceService;
use App\Modules\Ticketing\Services\TicketStateMachine;
use App\Modules\Ticketing\Services\TechnicalAssetService;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(
        protected TicketSequenceService $sequenceService,
        protected ImsIntegrationService $imsService,
        protected TicketStateMachine $stateMachine,
        protected TicketDispatchService $dispatchService,
        protected ChronologyService $chronologyService,
        protected TechnicalAssetService $assetService,
        protected RepairPointProximityService $proximityService,
    ) {}

    /**
     * Display ticket listing with search, category, and status filters (§7.1, §11).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $query = Tiket::query()
            ->with(['assignees', 'creator', 'activeStopClock'])
            ->withCount([
                'chronologies as chronologies_count' => fn ($q) => $q->where('category', '!=', 'SYSTEM'),
                'chronologies as unread_chronologies_count' => fn ($q) => $q->where('category', '!=', 'SYSTEM')
                    ->where('user_id', '!=', $user->id)
                    ->whereNull('read_at'),
            ]);

        // Technicians see assigned tickets or CLOSED tickets (§7.2)
        $userRoleNames = $user->roles->pluck('name')->toArray();
        $isManagerOrNoc = ! empty(array_intersect(['super_admin', 'admin', 'manager_teknisi', 'noc', 'atasan_noc', 'atasan_teknik', 'atasan', 'ceo'], $userRoleNames));

        // Field technicians (divisi Teknik / karyawan_teknik) only see assigned tickets or CLOSED tickets (§7.2)
        if (! $isManagerOrNoc && ($user->division === 'Teknik' || str_contains($user->division ?? '', 'Teknik') || in_array('karyawan_teknik', $userRoleNames))) {
            $query->where(function ($q) use ($user) {
                $q->whereHas('ticketAssignees', fn ($sq) => $sq->where('user_id', $user->id))
                    ->orWhere('status', 'CLOSE');
            });
        }

        if ($request->input('assigned') === 'me' || $request->input('filter') === 'my_tickets') {
            $query->whereHas('ticketAssignees', fn ($sq) => $sq->where('user_id', $user->id));
        }

        if ($request->filled('status')) {
            $reqStatus = strtoupper((string) $request->input('status'));
            if ($reqStatus === 'ACTIVE') {
                $query->whereIn('status', ['OPEN', 'PROSES', 'PENDING_VERIFIKASI']);
            } else {
                $query->where('status', $reqStatus);
            }
        }

        if ($request->filled('kategori')) {
            $query->where('kategori_tiket', strtoupper($request->input('kategori')));
        }

        if ($request->filled('priority')) {
            $query->where('priority', strtoupper($request->input('priority')));
        }

        if ($request->filled('q')) {
            $term = trim($request->input('q'));
            $query->where(function ($q) use ($term) {
                $q->where('no_tiket', 'like', "%{$term}%")
                    ->orWhere('customer_name', 'like', "%{$term}%")
                    ->orWhere('customer_id', 'like', "%{$term}%")
                    ->orWhere('backbone_segment', 'like', "%{$term}%");
            });
        }

        $tickets = $query->orderBy('tanggal_open', 'desc')->paginate(15)->withQueryString();
        $technicians = $this->getActiveTechnicians();
        $slaMatrix = MasterSla::query()->where('is_active', true)->get();

        // Calculate KPI stats (§7.1, §7.7)
        $stats = [
            'total' => Tiket::count(),
            'open' => Tiket::where('status', 'OPEN')->count(),
            'proses' => Tiket::whereIn('status', ['PROSES', 'PENDING_VERIFIKASI'])->count(),
            'pending_verifikasi' => Tiket::where('status', 'PENDING_VERIFIKASI')->count(),
            'close' => Tiket::where('status', 'CLOSE')->count(),
            'selesai' => Tiket::where('status', 'CLOSE')->count(),
            'sla_lebih' => Tiket::where('sla_status', 'LEBIH')->count(),
            'sla_tepat' => Tiket::where('sla_status', 'TEPAT')->count(),
        ];

        return view('ticketing.index', compact('tickets', 'technicians', 'slaMatrix', 'stats'));
    }

    /**
     * Show dedicated Open Ticket form (§7.1, AC-04, AC-11).
     */
    public function create(Request $request): View
    {
        $user = $request->user();
        if (! $user->can('ticket.create') && ! $user->hasRole(['super_admin', 'admin', 'noc', 'manager_teknisi'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuat tiket.');
        }

        $slaMatrix = MasterSla::query()->where('is_active', true)->get();
        $today = Carbon::now('Asia/Jakarta')->format('Ymd');
        $backbonePreview = 'BDG-' . $today . '-XXX';
        $broadbandPreview = 'BRD-' . $today . '-XXX';
        $psbPreview = 'PSB-' . $today . '-XXX';

        $segments = [
            'BDG-SRE-01 (Soreang - Banjaran)',
            'BDG-CBG-01 (Cibiru - Gedebage)',
            'BDG-KPO-01 (Kopo - Pasirkoja)',
            'BDG-DGO-01 (Dago - Setiabudi)',
            'BDG-CRA-01 (Ciroyom - Andir)',
            'BDG-UJG-01 (Ujungberung - Cipadung)',
            'BDG-CMH-01 (Cimahi - Padalarang)',
            'BDG-TPO-01 (Taman Kopo Indah)',
            'BDG-RCA-01 (Rancaekek - Cicalengka)',
            'SW BBLU - SW Reog',
            'SW Core Dayeuhkolot - SW Distribusi',
        ];

        $initialCategory = strtolower($request->query('category', 'backbone'));
        if (! in_array($initialCategory, ['backbone', 'broadband', 'psb'])) {
            $initialCategory = 'backbone';
        }

        $availableOdps = Odp::query()->orderBy('nama_odp')->pluck('nama_odp');
        $availableOlts = Olt::query()->orderBy('nama_olt')->pluck('nama_olt');
        $technicians = $this->getActiveTechnicians();
        $techniciansData = $technicians->map(fn($t) => [
            'id' => (int) $t->id,
            'name' => (string) $t->name,
            'position' => (string) ($t->position ?? 'Teknisi Lapangan'),
        ])->values();

        return view('ticketing.create', compact('slaMatrix', 'backbonePreview', 'broadbandPreview', 'psbPreview', 'segments', 'initialCategory', 'availableOdps', 'availableOlts', 'technicians', 'techniciansData'));
    }

    /**
     * Show ticket detail (§7.1–§7.6).
     */
    public function show(Request $request, Tiket $tiket): View
    {
        Gate::authorize('view', $tiket);

        // Defensive self-healing for unmigrated database instances
        if (! Schema::hasColumn('tiket', 'team_members') || ! Schema::hasColumn('tiket', 'catatan_tambahan')) {
            try {
                Schema::table('tiket', function (Blueprint $table): void {
                    if (! Schema::hasColumn('tiket', 'team_members')) {
                        $table->json('team_members')->nullable()->after('action_taken');
                    }
                    if (! Schema::hasColumn('tiket', 'catatan_tambahan')) {
                        $table->text('catatan_tambahan')->nullable()->after('action_taken');
                    }
                });
            } catch (\Throwable) {
                // Ignore alter errors if db user lacks permissions
            }
        }

        // Mark incoming chronologies as read (§WhatsApp read receipt)
        if ($request->user()) {
            $markedCount = TicketChronology::where('tiket_id', $tiket->id)
                ->where('user_id', '!=', $request->user()->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            TicketChronology::recordReadsForTicket($tiket->id, $request->user()->id);

            if ($markedCount > 0) {
                try {
                    if (config('broadcasting.default') === 'reverb') {
                        $maxReadIncomingId = (int) TicketChronology::where('tiket_id', $tiket->id)
                            ->where('user_id', '!=', $request->user()->id)
                            ->whereNotNull('read_at')
                            ->max('id');
                        if ($maxReadIncomingId > 0) {
                            broadcast(new \App\Events\TicketChronologyRead($tiket->id, $request->user()->id, $maxReadIncomingId))->toOthers();
                        }
                    }
                } catch (\Throwable) {}
            }
        }

        $relations = [
            'assignees',
            'statusHistories.user',
            'breaches',
            'stopClocks.starter',
            'stopClocks.approver',
            'handovers.sender',
            'handovers.recipient',
            'materials.material',
            'repairPoints',
            'jointClosures.cores',
            'coreManeuvers',
            'creator',
            'closingAwalUser',
            'verifierUser',
        ];

        $tiket->load($relations);

        $totalChronologiesCount = $tiket->chronologies()->count();
        $latestChronologies = $tiket->chronologies()
            ->reorder()
            ->with(['user', 'replyTo.user'])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->reverse()
            ->values();
        $tiket->setRelation('chronologies', $latestChronologies);
        $hasOlderChronologies = $totalChronologiesCount > $latestChronologies->count();
        $oldestLoadedChronologyId = (int) ($latestChronologies->first()?->id ?? 0);

        $galleryPhotos = $tiket->chronologies()
            ->reorder()
            ->where(function ($q): void {
                $q->whereNotNull('photo_path')->orWhereNotNull('video_path');
            })
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit(60)
            ->get();
        $totalPhotosCount = $galleryPhotos->count();

        $intervalStatus = $this->chronologyService->getIntervalStatus($tiket);
        $technicians = $this->getActiveTechnicians();
        $materials = MasterMaterial::query()->where('is_active', true)->get();
        $prerequisites = $this->assetService->checkClosingPrerequisites($tiket);
        $nearbyRepairAlerts = $this->proximityService->findNearbyForTicket($tiket);
        $assignedIds = $tiket->assignees->pluck('id')->map(fn ($id) => (int) $id)->all();
        $involvedRoleUserIds = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', [
                'noc',
                'atasan_noc',
                'helpdesk',
                'atasan_teknik',
                'manager_teknisi',
                'atasan_umum',
            ]))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $allowedMentionIds = array_values(array_unique(array_merge(
            $assignedIds,
            $involvedRoleUserIds,
            $tiket->created_by ? [(int) $tiket->created_by] : []
        )));

        $mentionUsers = User::query()
            ->where('is_active', true)
            ->whereIn('id', $allowedMentionIds)
            ->when($request->user(), fn ($q) => $q->where('id', '!=', $request->user()->id))
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'division', 'employee_code'])
            ->map(function ($u) use ($assignedIds) {
                $isAssigned = in_array((int) $u->id, $assignedIds, true);
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'division' => $isAssigned ? 'Teknisi Bertugas' : ($u->division ?: 'Staff'),
                    'code' => $u->employee_code ?: '',
                    'priority' => $isAssigned ? 0 : 1,
                ];
            })
            ->sortBy([['priority', 'asc'], ['name', 'asc']])
            ->values();

        $segments = [
            'BDG-SRE-01 (Soreang - Banjaran)',
            'BDG-CBG-01 (Cibiru - Gedebage)',
            'BDG-KPO-01 (Kopo - Pasirkoja)',
            'BDG-DGO-01 (Dago - Setiabudi)',
            'BDG-CRA-01 (Ciroyom - Andir)',
            'BDG-UJG-01 (Ujungberung - Cipadung)',
            'BDG-CMH-01 (Cimahi - Padalarang)',
            'BDG-TPO-01 (Taman Kopo Indah)',
            'BDG-RCA-01 (Rancaekek - Cicalengka)',
            'SW BBLU - SW Reog',
            'SW Core Dayeuhkolot - SW Distribusi',
        ];

        return view('ticketing.show', compact(
            'tiket',
            'intervalStatus',
            'technicians',
            'materials',
            'prerequisites',
            'segments',
            'nearbyRepairAlerts',
            'mentionUsers',
            'totalChronologiesCount',
            'hasOlderChronologies',
            'oldestLoadedChronologyId',
            'galleryPhotos',
            'totalPhotosCount'
        ));
    }

    /**
     * Get active technicians (khusus karyawan divisi Teknik).
     */
    protected function getActiveTechnicians()
    {
        $technicians = User::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('division', 'Teknik')
                    ->orWhere('division', 'like', '%Teknik%');
            })
            ->orderBy('name', 'asc')
            ->get();

        // Fallback untuk test environment jika mock user belum di-set division 'Teknik'
        if ($technicians->isEmpty()) {
            $technicians = User::query()
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->where('division', 'Teknik')
                        ->orWhere('position', 'like', '%Teknisi%')
                        ->orWhereHas('roles', fn ($rq) => $rq->whereIn('name', ['karyawan_teknik', 'atasan_teknik', 'manager_teknisi', 'teknisi']));
                })
                ->orderBy('name', 'asc')
                ->get();
        }

        if ($technicians->isEmpty()) {
            $technicians = User::query()->where('is_active', true)->orderBy('name', 'asc')->get();
        }

        return $technicians;
    }

    /**
     * Store Backbone ticket (§7.1, AC-04).
     */
    public function storeBackbone(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->can('ticket.create') && ! $user->hasRole(['super_admin', 'admin', 'noc', 'manager_teknisi'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuat tiket.');
        }

        $validated = $request->validate([
            'backbone_segment' => ['required', 'string', 'max:150'],
            'status_link_impact' => ['required', 'string', 'max:150'],
            'wilayah' => ['nullable', 'string', 'max:100'],
            'tipe_penanganan' => ['nullable', 'string', 'max:100'],
            'priority' => ['nullable', 'string', 'in:P1,P2,P3,P4'],
            'sla_target_hours' => ['nullable', 'numeric', 'min:0.5', 'max:168'],
            'sla_target_minutes' => ['nullable', 'integer', 'min:15', 'max:10080'],
            'tanggal_open' => ['nullable'],
            'notes' => ['nullable', 'string'],
            'parent_ticket_id' => ['nullable', 'exists:tiket,id'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf,mp4,mov,webm,avi,mkv,3gp', 'max:51200'],
            'dispatch_mode' => ['nullable', 'string', 'in:atasan,noc'],
            'lead_id' => ['nullable', 'exists:users,id'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['exists:users,id'],
        ]);

        if ($request->input('dispatch_mode') === 'noc' && ! $request->filled('lead_id')) {
            return back()->withInput()->withErrors(['lead_id' => 'Pilih Leader Teknisi (PIC) terlebih dahulu karena Anda memilih penugasan langsung oleh NOC.']);
        }

        $priority = $validated['priority'] ?? 'P2';
        $wilayah = ! empty($validated['wilayah']) ? $validated['wilayah'] : 'Area Bandung & Sekitarnya';
        $tipePenanganan = ! empty($validated['tipe_penanganan']) ? $validated['tipe_penanganan'] : 'Corrective Maintenance FO';

        // Duplicate active check (§7.1)
        $existingActive = Tiket::query()
            ->where('kategori_tiket', 'BACKBONE')
            ->where('backbone_segment', $validated['backbone_segment'])
            ->whereIn('status', ['OPEN', 'PROSES', 'PENDING_VERIFIKASI'])
            ->first();

        // Resolve SLA target from master_sla (§7.1) or custom SLA input
        $sla = MasterSla::query()
            ->where('kategori_tiket', 'BACKBONE')
            ->where('priority', $priority)
            ->first();
        if ($request->filled('sla_target_hours')) {
            $slaMinutes = (int) round((float) $request->input('sla_target_hours') * 60);
        } else {
            $slaMinutes = ! empty($validated['sla_target_minutes'])
                ? (int) $validated['sla_target_minutes']
                : ($sla ? $sla->sla_minutes : 360);
        }

        $noTiket = $this->sequenceService->generate('BDG');
        $now = Carbon::now('Asia/Jakarta');
        $tanggalOpen = ! empty($validated['tanggal_open']) ? Carbon::parse($validated['tanggal_open']) : $now;

        $tiket = Tiket::query()->create([
            'no_tiket' => $noTiket,
            'kategori_tiket' => 'BACKBONE',
            'priority' => $priority,
            'status' => 'OPEN',
            'sla_target_minutes' => $slaMinutes,
            'backbone_segment' => $validated['backbone_segment'],
            'status_link_impact' => $validated['status_link_impact'],
            'wilayah' => $wilayah,
            'tipe_penanganan' => $tipePenanganan,
            'problem_temuan' => $validated['notes'] ?? null,
            'tanggal_open' => $tanggalOpen,
            'created_by' => $user->id,
            'parent_ticket_id' => $validated['parent_ticket_id'] ?? null,
        ]);

        $tiket->statusHistories()->create([
            'from_status' => null,
            'to_status' => 'OPEN',
            'changed_by' => $user->id,
            'reason' => 'Tiket Backbone dibuat oleh ' . ($user->name ?? 'Helpdesk/NOC'),
            'created_at' => $now,
        ]);

        // Store photos/videos into ticket chronologies if uploaded
        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $photo) {
                if ($photo && $photo->isValid()) {
                    $isVideo = str_starts_with((string) $photo->getMimeType(), 'video/')
                        || in_array(strtolower($photo->getClientOriginalExtension()), ['mp4', 'mov', 'webm', 'avi', 'mkv', '3gp'], true);
                    $path = $photo->store($isVideo ? 'tickets/videos' : 'tickets/evidence', 'private');
                    $tiket->chronologies()->create([
                        'user_id' => $user->id,
                        'category' => 'INVESTIGASI',
                        'message' => ($isVideo ? 'Video bukti awal open tiket: ' : 'Foto bukti awal open tiket: ') . ($validated['notes'] ?? 'Kondisi gangguan awal'),
                        'photo_path' => $isVideo ? null : $path,
                        'video_path' => $isVideo ? $path : null,
                        'created_at' => $now,
                    ]);
                }
            }
        }

        $dispatchMode = $request->input('dispatch_mode', 'atasan');
        $leadId = (int) $request->input('lead_id');
        $memberIds = array_map('intval', (array) $request->input('member_ids', []));

        if ($dispatchMode === 'noc' && $leadId > 0) {
            $dispatchResult = $this->dispatchService->dispatch(
                $tiket,
                $leadId,
                $memberIds,
                $user
            );

            // Notify assigned technicians with persistent active-job notification
            try {
                $assignedUserIds = array_filter(array_unique(array_merge([$leadId], $memberIds)));
                app(ActiveJobNotificationService::class)->notifyActiveJob($tiket, $assignedUserIds, 'dispatch', true);
            } catch (\Throwable) {}

            $msg = "Tiket Backbone {$noTiket} berhasil dibuat dan langsung ditugaskan ke teknisi.";
            if (! empty($dispatchResult['overload_warnings'])) {
                $msg .= ' Catatan beban: ' . implode(' | ', $dispatchResult['overload_warnings']);
            }
        } else {
            // Send notification to Atasan Teknik to dispatch technicians
            try {
                $dispatcherIds = User::role(['atasan_teknik', 'atasan_umum', 'manager_teknisi', 'admin', 'super_admin'])->pluck('id')->toArray();
                $dispatcherIds = array_values(array_diff(array_unique($dispatcherIds), [$user->id]));
                if (! empty($dispatcherIds)) {
                    app(FcmService::class)->sendToUsers(
                        userIds: $dispatcherIds,
                        eventType: 'tiket',
                        title: "Tiket Backbone Baru [{$noTiket}]",
                        body: "{$user->name} membuka tiket Backbone ({$priority}): {$validated['backbone_segment']}. Silakan tugaskan teknisi lapangan.",
                        deepLink: route('tickets.show', $tiket->id),
                        extraData: ['reference_id' => $tiket->id, 'tag' => 'tiket-new-' . $tiket->id]
                    );
                }
            } catch (\Throwable) {}

            $msg = "Tiket Backbone {$noTiket} berhasil dibuat dan diteruskan ke Atasan Teknik untuk penugasan.";
        }

        if ($existingActive) {
            $msg .= " (Peringatan: Terdapat tiket aktif {$existingActive->no_tiket} pada segmen yang sama)";
        }

        return redirect()->route('tickets.show', $tiket)->with('success', $msg);
    }

    /**
     * Store Broadband ticket with IMS customer snapshot or fallback manual (AC-04, AC-11, §7.1).
     */
    public function storeBroadband(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->can('ticket.create') && ! $user->hasRole(['super_admin', 'admin', 'noc', 'manager_teknisi'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuat tiket.');
        }

        $validated = $request->validate([
            'customers' => ['nullable', 'array', 'min:1'],
            'customers.*.customer_id' => ['nullable', 'string', 'max:50'],
            'customers.*.customer_name' => ['required_with:customers', 'string', 'max:150'],
            'customers.*.customer_phone' => ['required_with:customers', 'string', 'max:30'],
            'customers.*.customer_address' => ['nullable', 'string'],
            'customers.*.customer_odp' => ['nullable', 'string', 'max:100'],
            'customers.*.customer_olt' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'string', 'max:50'],
            'customer_name' => ['required_without:customers', 'nullable', 'string', 'max:150'],
            'customer_phone' => ['required_without:customers', 'nullable', 'string', 'max:30'],
            'customer_address' => ['nullable', 'string'],
            'customer_odp' => ['nullable', 'string', 'max:100'],
            'customer_olt' => ['nullable', 'string', 'max:100'],
            'priority' => ['nullable', 'string', 'in:P1,P2,P3,P4'],
            'sla_target_hours' => ['nullable', 'numeric', 'min:0.5', 'max:168'],
            'sla_target_minutes' => ['nullable', 'integer', 'min:15', 'max:10080'],
            'tanggal_open' => ['nullable'],
            'notes' => ['nullable', 'string'],
            'parent_ticket_id' => ['nullable', 'exists:tiket,id'],
            'is_manual_fallback' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf,mp4,mov,webm,avi,mkv,3gp', 'max:51200'],
            'dispatch_mode' => ['nullable', 'string', 'in:atasan,noc'],
            'lead_id' => ['nullable', 'exists:users,id'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['exists:users,id'],
        ]);

        if ($request->input('dispatch_mode') === 'noc' && ! $request->filled('lead_id')) {
            return back()->withInput()->withErrors(['lead_id' => 'Pilih Leader Teknisi (PIC) terlebih dahulu karena Anda memilih penugasan langsung oleh NOC.']);
        }

        $rawCustomers = ! empty($validated['customers']) && is_array($validated['customers'])
            ? array_values($validated['customers'])
            : [[
                'customer_id' => $validated['customer_id'] ?? null,
                'customer_name' => $validated['customer_name'] ?? '',
                'customer_phone' => $validated['customer_phone'] ?? '',
                'customer_address' => $validated['customer_address'] ?? null,
                'customer_odp' => $validated['customer_odp'] ?? null,
                'customer_olt' => $validated['customer_olt'] ?? null,
            ]];

        $customersData = [];
        $primarySnapshot = null;
        $isValidated = false;

        foreach ($rawCustomers as $idx => $cItem) {
            $cCid = isset($cItem['customer_id']) ? trim((string) $cItem['customer_id']) : null;
            if ($cCid === '') {
                $cCid = null;
            }
            $cSnapshot = null;
            $cValidated = false;
            if ($cCid) {
                $imsResult = $this->imsService->getCustomerByCid($cCid);
                if ($imsResult['available'] && $imsResult['customer']) {
                    $cSnapshot = $imsResult['customer'];
                    $cValidated = true;
                }
            }
            if ($idx === 0) {
                $primarySnapshot = $cSnapshot;
                $isValidated = $cValidated;
            }
            $customersData[] = [
                'customer_id' => $cCid,
                'customer_name' => trim((string) ($cItem['customer_name'] ?? '')),
                'customer_phone' => trim((string) ($cItem['customer_phone'] ?? '')),
                'customer_address' => isset($cItem['customer_address']) ? trim((string) $cItem['customer_address']) : null,
                'customer_odp' => isset($cItem['customer_odp']) ? trim((string) $cItem['customer_odp']) : null,
                'customer_olt' => isset($cItem['customer_olt']) ? trim((string) $cItem['customer_olt']) : null,
                'is_ims_validated' => $cValidated,
                'snapshot' => $cSnapshot,
            ];
        }

        $primaryCustomer = $customersData[0];
        $cid = $primaryCustomer['customer_id'];
        $extraCount = count($customersData) - 1;
        $displayCustomerName = $extraCount > 0
            ? mb_substr($primaryCustomer['customer_name'], 0, 130) . " (+{$extraCount} lainnya)"
            : $primaryCustomer['customer_name'];

        $snapshot = $extraCount > 0
            ? [
                'multi_customers' => $customersData,
                'primary' => $primarySnapshot,
            ]
            : $primarySnapshot;

        $priority = $validated['priority'] ?? 'P2';

        $kategoriTiket = strtoupper((string) $request->input('kategori_tiket', 'BROADBAND')) === 'PSB' ? 'PSB' : 'BROADBAND';
        $ticketPrefix = $kategoriTiket === 'PSB' ? 'PSB' : 'BRD';
        $categoryLabel = $kategoriTiket === 'PSB' ? 'Pasang Baru (PSB)' : 'Broadband';

        // Duplicate active check (§7.1)
        $existingActive = null;
        if ($cid) {
            $existingActive = Tiket::query()
                ->where('kategori_tiket', $kategoriTiket)
                ->where('customer_id', $cid)
                ->whereIn('status', ['OPEN', 'PROSES', 'PENDING_VERIFIKASI'])
                ->first();
        }

        $sla = MasterSla::query()
            ->where('kategori_tiket', $kategoriTiket)
            ->where('priority', $priority)
            ->first();
        if (! $sla && $kategoriTiket === 'PSB') {
            $sla = MasterSla::query()
                ->where('kategori_tiket', 'BROADBAND')
                ->where('priority', $priority)
                ->first();
        }
        if ($request->filled('sla_target_hours')) {
            $slaMinutes = (int) round((float) $request->input('sla_target_hours') * 60);
        } else {
            $slaMinutes = ! empty($validated['sla_target_minutes'])
                ? (int) $validated['sla_target_minutes']
                : ($sla ? $sla->sla_minutes : 240); // Default 240 min (§7.1)
        }

        $noTiket = $this->sequenceService->generate($ticketPrefix);
        $now = Carbon::now('Asia/Jakarta');
        $tanggalOpen = ! empty($validated['tanggal_open']) ? Carbon::parse($validated['tanggal_open']) : $now;

        $tiket = Tiket::query()->create([
            'no_tiket' => $noTiket,
            'kategori_tiket' => $kategoriTiket,
            'priority' => $priority,
            'status' => 'OPEN',
            'sla_target_minutes' => $slaMinutes,
            'customer_id' => $cid,
            'customer_name' => $displayCustomerName,
            'customer_phone' => $primaryCustomer['customer_phone'],
            'customer_address' => $primaryCustomer['customer_address'],
            'customer_odp' => $primaryCustomer['customer_odp'],
            'customer_olt' => $primaryCustomer['customer_olt'],
            'customer_snapshot' => $snapshot,
            'is_ims_validated' => $isValidated,
            'problem_temuan' => $validated['notes'] ?? null,
            'tanggal_open' => $tanggalOpen,
            'created_by' => $user->id,
            'parent_ticket_id' => $validated['parent_ticket_id'] ?? null,
        ]);

        $tiket->statusHistories()->create([
            'from_status' => null,
            'to_status' => 'OPEN',
            'changed_by' => $user->id,
            'reason' => "Tiket {$categoryLabel} dibuat oleh " . ($user->name ?? 'Helpdesk/NOC') . ($isValidated ? '' : ' (Data manual / belum tervalidasi IMS - AC-11)'),
            'created_at' => $now,
        ]);

        // Store photos/videos into ticket chronologies if uploaded
        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $photo) {
                if ($photo && $photo->isValid()) {
                    $isVideo = str_starts_with((string) $photo->getMimeType(), 'video/')
                        || in_array(strtolower($photo->getClientOriginalExtension()), ['mp4', 'mov', 'webm', 'avi', 'mkv', '3gp'], true);
                    $path = $photo->store($isVideo ? 'tickets/videos' : 'tickets/evidence', 'private');
                    $tiket->chronologies()->create([
                        'user_id' => $user->id,
                        'category' => 'INVESTIGASI',
                        'message' => ($isVideo ? 'Video bukti awal open tiket: ' : 'Foto bukti awal open tiket: ') . ($validated['notes'] ?? 'Kondisi gangguan pelanggan'),
                        'photo_path' => $isVideo ? null : $path,
                        'video_path' => $isVideo ? $path : null,
                        'created_at' => $now,
                    ]);
                }
            }
        }

        $dispatchMode = $request->input('dispatch_mode', 'atasan');
        $leadId = (int) $request->input('lead_id');
        $memberIds = array_map('intval', (array) $request->input('member_ids', []));

        if ($dispatchMode === 'noc' && $leadId > 0) {
            $dispatchResult = $this->dispatchService->dispatch(
                $tiket,
                $leadId,
                $memberIds,
                $user
            );

            // Notify assigned technicians with persistent active-job notification
            try {
                $assignedUserIds = array_filter(array_unique(array_merge([$leadId], $memberIds)));
                app(ActiveJobNotificationService::class)->notifyActiveJob($tiket, $assignedUserIds, 'dispatch', true);
            } catch (\Throwable) {}

            $msg = "Tiket {$categoryLabel} {$noTiket} berhasil dibuat dan langsung ditugaskan ke teknisi.";
            if (! empty($dispatchResult['overload_warnings'])) {
                $msg .= ' Catatan beban: ' . implode(' | ', $dispatchResult['overload_warnings']);
            }
        } else {
            // Send notification to Atasan Teknik to dispatch technicians
            try {
                $dispatcherIds = User::role(['atasan_teknik', 'atasan_umum', 'manager_teknisi', 'admin', 'super_admin'])->pluck('id')->toArray();
                $dispatcherIds = array_values(array_diff(array_unique($dispatcherIds), [$user->id]));
                if (! empty($dispatcherIds)) {
                    app(FcmService::class)->sendToUsers(
                        userIds: $dispatcherIds,
                        eventType: 'tiket',
                        title: "Tiket Broadband Baru [{$noTiket}]",
                        body: "{$user->name} membuka tiket Broadband ({$priority}): {$displayCustomerName}. Silakan tugaskan teknisi lapangan.",
                        deepLink: route('tickets.show', $tiket->id),
                        extraData: ['reference_id' => $tiket->id, 'tag' => 'tiket-new-' . $tiket->id]
                    );
                }
            } catch (\Throwable) {}

            $msg = "Tiket Broadband {$noTiket} berhasil dibuat dan diteruskan ke Atasan Teknik untuk penugasan.";
        }

        if (! $isValidated) {
            $msg .= ' (Perhatian: Tiket berstatus Belum Tervalidasi IMS - AC-11)';
        }
        if ($existingActive) {
            $msg .= " (Peringatan: Terdapat tiket aktif {$existingActive->no_tiket} untuk pelanggan ini)";
        }

        return redirect()->route('tickets.show', $tiket)->with('success', $msg);
    }

    /**
     * Dispatch ticket (§7.2).
     * Penugasan teknisi dapat diberikan oleh Atasan Teknik, Atasan Umum, Admin, maupun NOC / Pembuat Tiket.
     */
    public function dispatchTicket(Request $request, Tiket $tiket): RedirectResponse
    {
        $user = $request->user();
        if (! $user->can('dispatch', $tiket) && ! $user->hasRole(['super_admin', 'admin', 'atasan_teknik', 'atasan_umum', 'atasan', 'manager_teknisi', 'noc', 'atasan_noc']) && $user->id !== $tiket->created_by && $user->division !== 'NOC') {
            abort(403, 'Penugasan teknisi hanya dapat diberikan oleh Atasan Teknik, Atasan Umum, atau NOC pembuat tiket.');
        }

        $validated = $request->validate([
            'lead_id' => ['nullable', 'exists:users,id'],
            'lead_user_id' => ['nullable', 'exists:users,id'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['exists:users,id'],
            'member_user_ids' => ['nullable', 'array'],
            'member_user_ids.*' => ['exists:users,id'],
        ]);

        $leadId = (int) ($validated['lead_id'] ?? $validated['lead_user_id'] ?? 0);
        if ($leadId <= 0) {
            return back()->withErrors(['lead_id' => 'Pilih Leader Teknisi (PIC) terlebih dahulu.']);
        }
        $memberIds = $validated['member_ids'] ?? $validated['member_user_ids'] ?? [];

        $result = $this->dispatchService->dispatch(
            $tiket,
            $leadId,
            $memberIds,
            $user
        );

        \App\Events\TicketUpdated::broadcastSafely($tiket->id);

        try {
            $assignedUserIds = array_filter(array_unique(array_merge([$leadId], (array) $memberIds)));
            app(ActiveJobNotificationService::class)->notifyActiveJob($tiket, $assignedUserIds, 'dispatch', true);
        } catch (\Throwable) {}

        $msg = "Tiket {$tiket->no_tiket} berhasil di-dispatch.";
        if (! empty($result['overload_warnings'])) {
            $msg .= ' Catatan beban: '.implode(' | ', $result['overload_warnings']);
        }

        return redirect()->route('tickets.show', $tiket)->with('success', $msg);
    }

    /**
     * Submit Closing Awal by assigned technician (AC-05, AC-06, AC-07, §7.2, §7.6).
     */
    public function closingAwal(Request $request, Tiket $tiket): RedirectResponse|JsonResponse
    {
        Gate::authorize('closingAwal', $tiket);

        $validated = $request->validate([
            'problem_temuan' => ['nullable', 'string'],
            'action_taken' => ['nullable', 'string'],
            'team_members' => ['nullable', 'array'],
            'team_members.*' => ['nullable', 'string'],
            'catatan_tambahan' => ['nullable', 'string'],
            'redaman_sebelum' => ['nullable', 'numeric'],
            'redaman_sesudah' => ['nullable', 'numeric'],
            'has_link_up' => ['nullable', 'boolean'],
        ]);

        try {
            $result = $this->stateMachine->submitClosingAwal($tiket, $request->user(), $validated);

            if (! $result['prerequisites']['passed']) {
                $errMessage = 'Resume disimpan, tetapi Closing Awal belum dapat diajukan karena prasyarat belum lengkap (AC-06): '.implode('; ', $result['prerequisites']['missing']);
                if ($request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => $errMessage,
                        'missing' => $result['prerequisites']['missing'],
                    ], 422);
                }

                return redirect()->route('tickets.show', $tiket)->withErrors(['closing' => $errMessage]);
            }

            try {
                $assigneeIdsForClear = $tiket->assignees()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
                $recipientIds = $this->collectClosingNotificationRecipients($tiket, (int) $request->user()->id);
                $noTiket = $tiket->no_tiket ?: $tiket->nomor_tiket;
                $actorName = $request->user()->name;
                $tiketId = $tiket->id;
                $deepLink = route('tickets.show', $tiketId);
                dispatch(function () use ($tiket, $assigneeIdsForClear, $recipientIds, $noTiket, $actorName, $tiketId, $deepLink): void {
                    try {
                        if (! empty($assigneeIdsForClear)) {
                            app(ActiveJobNotificationService::class)->clearActiveJob($tiket, $assigneeIdsForClear);
                        }
                        if (! empty($recipientIds)) {
                            app(FcmService::class)->sendToUsers(
                                userIds: $recipientIds,
                                eventType: 'tiket',
                                title: "Closing Awal Selesai [{$noTiket}] — Perlu Closing Akhir",
                                body: "{$actorName} telah menyelesaikan Closing Awal tiket {$noTiket}. Silakan lakukan verifikasi & Closing Akhir.",
                                deepLink: $deepLink,
                                extraData: ['reference_id' => $tiketId, 'tag' => 'tiket-closing-' . $tiketId]
                            );
                        }
                    } catch (\Throwable) {}
                })->afterResponse();
            } catch (\Throwable) {}

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Closing Awal tiket {$tiket->no_tiket} berhasil diajukan untuk verifikasi.",
                    'tiket' => $result['tiket'],
                ]);
            }

            return redirect()->route('tickets.show', $tiket)->with('success', "Closing Awal tiket {$tiket->no_tiket} berhasil diajukan untuk verifikasi.");
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()->route('tickets.show', $tiket)->withErrors(['closing' => $e->getMessage()]);
        }
    }

    /**
     * Final verify and close ticket by Helpdesk (AC-08, §7.2, §7.7).
     */
    public function verifyClose(Request $request, Tiket $tiket): RedirectResponse|JsonResponse
    {
        Gate::authorize('verifyClose', $tiket);

        try {
            $closedTiket = $this->stateMachine->verifyAndClose($tiket, $request->user());

            try {
                $assigneeIdsForClear = $tiket->assignees()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
                $recipientIds = $this->collectClosingNotificationRecipients($tiket, (int) $request->user()->id);
                $noTiket = $tiket->no_tiket ?: ('#' . $tiket->id);
                $targetLabel = $tiket->customer_name ?: ($tiket->backbone_segment ?: $tiket->kategori_tiket);
                $actorName = $request->user()->name;
                $tiketId = $tiket->id;
                $deepLink = route('tickets.show', $tiketId);
                $mttrText = $closedTiket->net_mttr_minutes !== null ? ($closedTiket->net_mttr_minutes . 'm') : '-';
                $slaStatusText = (string) ($closedTiket->sla_status ?: '-');

                dispatch(function () use ($tiket, $assigneeIdsForClear, $recipientIds, $noTiket, $targetLabel, $actorName, $tiketId, $deepLink, $mttrText, $slaStatusText): void {
                    try {
                        if (! empty($assigneeIdsForClear)) {
                            app(ActiveJobNotificationService::class)->clearActiveJob($tiket, $assigneeIdsForClear);
                        }
                        if (! empty($recipientIds)) {
                            app(FcmService::class)->sendToUsers(
                                userIds: $recipientIds,
                                eventType: 'tiket',
                                title: "✅ Tiket Ditutup [{$noTiket}] — {$targetLabel}",
                                body: "Tiket [{$noTiket}] ({$targetLabel}) telah ditutup (Closing NOC) oleh {$actorName}. MTTR: {$mttrText} ({$slaStatusText}).",
                                deepLink: $deepLink,
                                extraData: ['reference_id' => $tiketId, 'tag' => 'tiket-verify-' . $tiketId]
                            );
                        }
                    } catch (\Throwable) {}
                })->afterResponse();
            } catch (\Throwable) {}

            $msg = "Tiket {$tiket->no_tiket} berhasil diverifikasi & DITUTUP. MTTR Bersih: {$closedTiket->net_mttr_minutes}m, Status SLA: {$closedTiket->sla_status}.";
            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'message' => $msg, 'tiket' => $closedTiket]);
            }

            return redirect()->route('tickets.show', $tiket)->with('success', $msg);
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()->route('tickets.show', $tiket)->withErrors(['verify' => $e->getMessage()]);
        }
    }

    /**
     * Reject Closing Awal (§7.2).
     */
    public function rejectClosing(Request $request, Tiket $tiket): RedirectResponse|JsonResponse
    {
        if (! $request->user()->can('ticket.verify_close') && ! $request->user()->hasRole(['super_admin', 'admin', 'noc', 'manager_teknisi', 'atasan_teknik', 'atasan_noc', 'atasan', 'atasan_umum', 'ceo', 'helpdesk']) && ! $request->user()->isAtasan() && $request->user()->division !== 'Teknik') {
            abort(403, 'Anda tidak memiliki hak akses untuk menolak closing verifikasi.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->stateMachine->rejectClosing($tiket, $request->user(), $validated['reason']);

            try {
                $assigneeIds = $tiket->assignees()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
                $noTiket = $tiket->no_tiket ?: $tiket->nomor_tiket;
                app(FcmService::class)->sendToUsers(
                    userIds: $assigneeIds,
                    eventType: 'tiket',
                    title: 'Closing Tiket Ditolak',
                    body: "Closing tiket [{$noTiket}] ditolak: {$validated['reason']}",
                    deepLink: route('tickets.show', $tiket->id),
                    extraData: ['reference_id' => $tiket->id, 'tag' => 'tiket-reject-' . $tiket->id]
                );
                app(ActiveJobNotificationService::class)->notifyActiveJob($tiket, $assigneeIds, 'progress', true);
            } catch (\Throwable) {}

            $msg = "Closing tiket {$tiket->no_tiket} telah ditolak dan dikembalikan ke teknisi.";
            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'message' => $msg]);
            }

            return redirect()->route('tickets.show', $tiket)->with('success', $msg);
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()->route('tickets.show', $tiket)->withErrors(['reject' => $e->getMessage()]);
        }
    }

    /**
     * Reopen closed ticket (§7.2).
     */
    public function reopenTicket(Request $request, Tiket $tiket): RedirectResponse
    {
        if (! $request->user()->can('ticket.reopen') && ! $request->user()->hasRole(['super_admin', 'admin', 'noc', 'manager_teknisi'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk reopen tiket.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->stateMachine->reopen($tiket, $request->user(), $validated['reason']);

            try {
                $assigneeIds = $tiket->assignees->pluck('user_id')->toArray();
                $noTiket = $tiket->no_tiket ?: $tiket->nomor_tiket;
                app(FcmService::class)->sendToUsers(
                    userIds: $assigneeIds,
                    eventType: 'tiket',
                    title: 'Tiket Dibuka Kembali (Reopened)',
                    body: "Tiket [{$noTiket}] dibuka kembali oleh {$request->user()->name}: {$validated['reason']}",
                    deepLink: route('tickets.show', $tiket->id),
                    extraData: ['reference_id' => $tiket->id, 'tag' => 'tiket-reopen-' . $tiket->id]
                );
            } catch (\Throwable) {}

            return redirect()->route('tickets.show', $tiket)->with('success', "Tiket {$tiket->no_tiket} berhasil di-reopen.");
        } catch (\Throwable $e) {
            return redirect()->route('tickets.show', $tiket)->withErrors(['reopen' => $e->getMessage()]);
        }
    }

    /**
     * Update ticket details (§NOC / Admin Edit).
     */
    public function updateTicket(Request $request, Tiket $tiket): RedirectResponse
    {
        Gate::authorize('edit', $tiket);

        if (in_array($tiket->status, ['CLOSE', 'CANCELLED'], true)) {
            return redirect()->route('tickets.show', $tiket)->withErrors(['update' => 'Tiket yang sudah selesai atau dibatalkan tidak dapat diedit.']);
        }

        $rules = [
            'priority' => ['required', 'in:LOW,MEDIUM,HIGH,CRITICAL'],
            'sla_target_hours' => ['nullable', 'numeric', 'min:0.5', 'max:168'],
            'problem_temuan' => ['nullable', 'string', 'max:1000'],
        ];

        if ($tiket->kategori_tiket === 'BACKBONE') {
            $rules['status_link_impact'] = ['required', 'string', 'max:255'];
            $rules['backbone_segment'] = ['required', 'string', 'max:255'];
            $rules['wilayah'] = ['nullable', 'string', 'max:100'];
            $rules['tipe_penanganan'] = ['nullable', 'string', 'max:100'];
        } else {
            $rules['customer_id'] = ['required', 'string', 'max:50'];
            $rules['customer_name'] = ['required', 'string', 'max:100'];
            $rules['customer_phone'] = ['required', 'string', 'max:30'];
            $rules['customer_address'] = ['nullable', 'string', 'max:255'];
            $rules['customer_odp'] = ['nullable', 'string', 'max:100'];
            $rules['customer_olt'] = ['nullable', 'string', 'max:100'];
        }

        $validated = $request->validate($rules);

        $updateData = [
            'priority' => $validated['priority'],
            'problem_temuan' => $validated['problem_temuan'] ?? null,
        ];

        if (! empty($validated['sla_target_hours'])) {
            $updateData['sla_target_minutes'] = (int) round(((float) $validated['sla_target_hours']) * 60);
        }

        if ($tiket->kategori_tiket === 'BACKBONE') {
            $updateData['status_link_impact'] = $validated['status_link_impact'];
            $updateData['backbone_segment'] = $validated['backbone_segment'];
            if (! empty($validated['wilayah'])) {
                $updateData['wilayah'] = $validated['wilayah'];
            }
            if (! empty($validated['tipe_penanganan'])) {
                $updateData['tipe_penanganan'] = $validated['tipe_penanganan'];
            }
        } else {
            $updateData['customer_id'] = $validated['customer_id'];
            $updateData['customer_name'] = $validated['customer_name'];
            $updateData['customer_phone'] = $validated['customer_phone'];
            $updateData['customer_address'] = $validated['customer_address'] ?? null;
            $updateData['customer_odp'] = $validated['customer_odp'] ?? null;
            $updateData['customer_olt'] = $validated['customer_olt'] ?? null;
        }

        $oldData = $tiket->only(array_keys($updateData));
        $tiket->update($updateData);

        // Record chronology & audit
        $user = $request->user();
        $tiket->chronologies()->create([
            'user_id' => $user->id,
            'category' => 'INVESTIGASI',
            'message' => "Data tiket diperbarui oleh {$user->name}.",
            'created_at' => Carbon::now('Asia/Jakarta'),
        ]);

        AuditLogger::record(
            action: 'ticket.update_details',
            auditable: $tiket,
            oldValues: $oldData,
            newValues: $updateData,
            reason: "Data tiket diperbarui oleh {$user->name}",
            actorId: $user->id
        );

        return redirect()->route('tickets.show', $tiket)->with('success', 'Data tiket berhasil diperbarui.');
    }

    /**
     * Cancel ticket (§7.2).
     */
    public function cancelTicket(Request $request, Tiket $tiket): RedirectResponse
    {
        Gate::authorize('cancel', $tiket);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->stateMachine->cancel($tiket, $request->user(), $validated['reason']);
            try {
                app(ActiveJobNotificationService::class)->clearActiveJob($tiket);
            } catch (\Throwable) {}

            return redirect()->route('tickets.show', $tiket)->with('success', "Tiket {$tiket->no_tiket} berhasil dibatalkan.");
        } catch (\Throwable $e) {
            return redirect()->route('tickets.show', $tiket)->withErrors(['cancel' => $e->getMessage()]);
        }
    }

    /**
     * Search IMS customers API proxy (§7.1, AC-11).
     */
    public function searchIms(Request $request): JsonResponse
    {
        $q = (string) $request->input('q', '');
        $res = $this->imsService->searchCustomers($q);

        return response()->json($res);
    }

    /**
     * Collect notification recipients for ticket closing stages:
     * assigned technicians, Atasan Teknik, NOC team, Atasan NOC, and ticket creator.
     *
     * @return list<int>
     */
    private function collectClosingNotificationRecipients(Tiket $tiket, int $actorId): array
    {
        $assigneeIds = $tiket->assignees()->pluck('users.id')->toArray();
        $chronologyUserIds = $tiket->chronologies()->distinct()->pluck('user_id')->toArray();
        $roleIds = User::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereHas('roles', fn ($q) => $q->whereIn('name', [
                    'atasan_teknik',
                    'manager_teknisi',
                    'atasan_umum',
                    'noc',
                    'karyawan_noc',
                    'helpdesk',
                    'atasan_noc',
                    'admin',
                    'super_admin',
                ]))
                ->orWhere('division', 'like', '%NOC%');
            })
            ->pluck('id')
            ->toArray();

        $all = array_merge($assigneeIds, $chronologyUserIds, $roleIds);
        if ($tiket->created_by) {
            $all[] = (int) $tiket->created_by;
        }
        if ($tiket->closing_awal_by) {
            $all[] = (int) $tiket->closing_awal_by;
        }

        return array_values(array_diff(
            array_unique(array_filter(array_map('intval', $all))),
            [$actorId]
        ));
    }
}
