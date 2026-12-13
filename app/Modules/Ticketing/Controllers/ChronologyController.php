<?php

namespace App\Modules\Ticketing\Controllers;

use App\Events\TicketChronologyCreated;
use App\Events\TicketChronologyRead;
use App\Http\Controllers\Controller;
use App\Models\TicketChronology;
use App\Models\Tiket;
use App\Models\User;
use App\Modules\Ticketing\Services\ChronologyService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ChronologyController extends Controller
{
    public function __construct(
        protected ChronologyService $chronologyService,
    ) {}

    /**
     * Store append-only chronology entry (§7.3, AC-05).
     */
    public function store(Request $request, Tiket $tiket): RedirectResponse|JsonResponse
    {
        // Otorisasi Chat: Hanya pihak berkepentingan (admin, semua atasan, ceo, noc, dan teknik yang ditugaskan)
        Gate::authorize('chat', $tiket);

        // Tiket yang CANCELLED tidak boleh ditambah kronologis lagi
        if ($tiket->status === 'CANCELLED') {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tiket sudah dibatalkan (' . $tiket->status . '). Tidak dapat mengirim update kronologis lagi.',
                ], 422);
            }
            return back()->with('error', 'Tiket sudah dibatalkan (' . $tiket->status . '). Tidak dapat mengirim update kronologis lagi.');
        }

        // Jika Stop Clock sedang aktif, pengiriman chat koordinasi dinonaktifkan sementara
        if ($tiket->activeStopClock()->exists()) {
            $stopClockMsg = 'Stop Clock sedang aktif. Tidak dapat mengirim chat koordinasi sampai Stop Clock diakhiri.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $stopClockMsg,
                ], 422);
            }
            return back()->with('error', $stopClockMsg);
        }

        $validated = $request->validate([
            'category' => ['nullable', 'string'],
            'message' => ['nullable', 'string'],
            'mentioned_user_ids' => ['nullable', 'string'],
            'reply_to_id' => ['nullable', 'integer'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'gps_accuracy' => ['nullable', 'numeric'],
            'photo' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,pdf', 'max:12288'], // 12MB
            'video' => ['nullable', 'file', 'mimes:mp4,mov,avi', 'max:20480'], // 20MB
        ]);

        $category = ! empty($validated['category']) ? strtoupper($validated['category']) : 'LAIN';
        if (! in_array($category, ['IZIN', 'OTDR', 'TRACING', 'MATERIAL', 'JOINTING', 'LINK_UP', 'SELESAI', 'LAIN', 'INVESTIGASI'])) {
            $category = 'LAIN';
        }

        $message = trim((string) ($request->input('message') ?? ''));
        if ($message === '') {
            if (! empty($validated['latitude']) && ! empty($validated['longitude'])) {
                $message = '📍 Lokasi Titik Lapangan terlampir';
            } elseif ($request->hasFile('photo') || $request->hasFile('video')) {
                $message = '📷 Lampiran dokumentasi lapangan';
            } else {
                $message = 'Update koordinasi lapangan';
            }
        }

        // Clamp gps_accuracy between 0 and 9999.99 to prevent MySQL decimal(6,2) 1264 Out of range error
        $gpsAccuracy = null;
        if (isset($validated['gps_accuracy']) && is_numeric($validated['gps_accuracy'])) {
            $gpsAccuracy = min(9999.99, max(0, (float) $validated['gps_accuracy']));
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('tickets/chronologies/photos', 'private');
        }

        $videoPath = null;
        if ($request->hasFile('video')) {
            $videoPath = $request->file('video')->store('tickets/chronologies/videos', 'private');
        }

        $replyToId = $request->filled('reply_to_id') ? (int) $request->input('reply_to_id') : null;
        $replySender = $request->input('reply_sender');
        $replySnippet = $request->input('reply_snippet');

        // Fallback for environments where migration hasn't been executed
        if ($replyToId && $replySender && ! \Illuminate\Support\Facades\Schema::hasColumn('ticket_chronologies', 'reply_to_id')) {
            if (! str_starts_with($message, '[Balas @')) {
                $snippetClean = str_replace(["\r", "\n", '|', ']'], ' ', \Illuminate\Support\Str::limit((string) $replySnippet, 80));
                $message = "[Balas @{$replySender} | {$snippetClean}]: ".$message;
            }
        }

        try {
            $user = $request->user();
            $entry = $this->chronologyService->addChronology(
                tiket: $tiket,
                user: $user,
                category: $category,
                message: $message,
                photoPath: $photoPath,
                videoPath: $videoPath,
                latitude: isset($validated['latitude']) ? (float) $validated['latitude'] : null,
                longitude: isset($validated['longitude']) ? (float) $validated['longitude'] : null,
                gpsAccuracy: $gpsAccuracy,
                replyToId: $replyToId,
            );

            try {
                $rawMentioned = (string) ($request->input('mentioned_user_ids') ?? '');
                $mentionedIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawMentioned)))));
                $mentionedIds = array_values(array_diff($mentionedIds, [$user->id]));

                $assigneeIds = $tiket->assignees()->pluck('users.id')->toArray();
                $chronologyUserIds = $tiket->chronologies()->distinct()->pluck('user_id')->toArray();
                $relatedRoleUserIds = User::query()
                    ->where('is_active', true)
                    ->where(function ($query): void {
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

                $recipientIds = array_merge($assigneeIds, $chronologyUserIds, $relatedRoleUserIds);
                if ($tiket->created_by) {
                    $recipientIds[] = $tiket->created_by;
                }
                if ($tiket->closing_awal_by) {
                    $recipientIds[] = $tiket->closing_awal_by;
                }
                $recipientIds = array_values(array_diff(
                    array_unique(array_filter(array_map('intval', $recipientIds))),
                    [$user->id],
                    $mentionedIds
                ));

                $noTiket = $tiket->no_tiket ?: ('#' . $tiket->id);
                $targetLabel = $tiket->customer_name ?: ($tiket->backbone_segment ?: $tiket->kategori_tiket);
                $snippet = $message ?: ($photoPath ? '📷 Lampiran Foto' : ($videoPath ? '🎥 Lampiran Video' : 'Update Lapangan'));
                $snippetShort = \Illuminate\Support\Str::limit($snippet, 80);
                $senderName = $user->name;
                $tiketId = $tiket->id;
                $entryId = $entry->id;
                $deepLink = route('tickets.show', $tiketId);

                if (! empty($mentionedIds) || ! empty($recipientIds)) {
                    dispatch(function () use ($mentionedIds, $recipientIds, $noTiket, $targetLabel, $senderName, $snippetShort, $deepLink, $tiketId, $entryId): void {
                        try {
                            $fcm = app(\App\Services\FcmService::class);
                            if (! empty($mentionedIds)) {
                                $fcm->sendToUsers(
                                    userIds: $mentionedIds,
                                    eventType: 'tiket',
                                    title: "Anda Di-tag di Tiket [{$noTiket}]",
                                    body: "{$senderName} menandai Anda ({$targetLabel}): {$snippetShort}",
                                    deepLink: $deepLink,
                                    extraData: [
                                        'reference_id' => $tiketId,
                                        'tag' => 'tiket-mention-' . $tiketId . '-' . $entryId,
                                    ]
                                );
                            }
                            if (! empty($recipientIds)) {
                                $fcm->sendToUsers(
                                    userIds: $recipientIds,
                                    eventType: 'tiket',
                                    title: "💬 Update Koordinasi [{$noTiket}]",
                                    body: "{$senderName} ({$targetLabel}): {$snippetShort}",
                                    deepLink: $deepLink,
                                    extraData: [
                                        'reference_id' => $tiketId,
                                        'tag' => 'tiket-chron-' . $tiketId . '-' . $entryId,
                                    ]
                                );
                            }
                        } catch (\Throwable) {}
                    })->afterResponse();
                }
            } catch (\Throwable) {}

            $entry->load(['user', 'replyTo.user']);

            try {
                if (config('broadcasting.default') === 'reverb') {
                    $replyMeta = $this->extractReplyMetadata($entry);
                    $broadcastPayload = [
                        'id' => $entry->id,
                        'tiket_id' => $entry->tiket_id,
                        'user_id' => $entry->user_id,
                        'sender_name' => $entry->user?->name ?? 'User',
                        'real_sender_name' => $entry->user?->name ?? 'User',
                        'is_self' => false,
                        'sender_badge' => $entry->user?->chat_badge ?? ($entry->user?->division ?: 'Petugas'),
                        'sender_avatar' => $entry->user?->avatar_url,
                        'sender_initials' => $entry->user?->initials ?? 'U',
                        'message' => $replyMeta['clean_message'],
                        'category' => $entry->category ?? 'LAIN',
                        'time_str' => $entry->created_at ? $entry->created_at->format('H:i') . ' WIB' : '',
                        'date_str' => $entry->created_at ? $entry->created_at->format('d M Y, H:i') . ' WIB' : '',
                        'latitude' => $entry->latitude ? (float) $entry->latitude : null,
                        'longitude' => $entry->longitude ? (float) $entry->longitude : null,
                        'photo_url' => $entry->photo_url,
                        'video_url' => $entry->video_url,
                        'reply_to_id' => $entry->reply_to_id,
                        'reply_sender' => $replyMeta['reply_sender'],
                        'reply_snippet' => $replyMeta['reply_snippet'],
                        'is_read' => false,
                        'read_by' => [],
                    ];
                    broadcast(new TicketChronologyCreated($tiket->id, $broadcastPayload))->toOthers();
                }
            } catch (\Throwable) {}

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pesan terkirim',
                    'chronology' => $entry,
                    'sender_badge' => $entry->user?->chat_badge ?? 'Staf',
                    'sender_avatar' => $entry->user?->avatar_url,
                    'sender_initials' => $entry->user?->initials ?? 'U',
                    'photo_url' => $entry->photo_url,
                    'video_url' => $entry->video_url,
                ]);
            }

            return redirect()->route('tickets.show', $tiket)->with('success', 'Kronologis berhasil ditambahkan.');
        } catch (Exception $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()->route('tickets.show', $tiket)->withErrors(['chronology' => $e->getMessage()]);
        }
    }

    /**
     * Update chronology message (§WhatsApp message edit).
     */
    public function update(Request $request, TicketChronology $chronology): RedirectResponse|JsonResponse
    {
        if ($chronology->ticket && in_array($chronology->ticket->status, ['CLOSE', 'CANCELLED'], true)) {
            abort(403, 'Tiket sudah ditutup (' . $chronology->ticket->status . '). Kronologis tidak dapat diubah.');
        }

        $user = $request->user();
        $isAdmin = $user && ($user->hasRole('admin') || ($user->role ?? '') === 'admin');
        if (! $user || ($user->id !== $chronology->user_id && ! $isAdmin)) {
            abort(403, 'Anda tidak memiliki hak untuk mengedit pesan ini.');
        }

        $validated = $request->validate([
            'message' => ['required', 'string'],
        ]);

        $chronology->update([
            'message' => trim($validated['message']),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Pesan berhasil diperbarui.',
                'chronology' => $chronology,
            ]);
        }

        return redirect()->back()->with('success', 'Pesan berhasil diperbarui.');
    }

    /**
     * Delete chronology entry (§WhatsApp message delete).
     */
    public function destroy(Request $request, TicketChronology $chronology): RedirectResponse|JsonResponse
    {
        if ($chronology->ticket && in_array($chronology->ticket->status, ['CLOSE', 'CANCELLED'], true)) {
            abort(403, 'Tiket sudah ditutup (' . $chronology->ticket->status . '). Kronologis tidak dapat dihapus.');
        }

        $user = $request->user();
        $isAdmin = $user && ($user->hasRole('admin') || ($user->role ?? '') === 'admin');
        if (! $user || ($user->id !== $chronology->user_id && ! $isAdmin)) {
            abort(403, 'Anda tidak memiliki hak untuk menghapus pesan ini.');
        }

        if ($chronology->photo_path && Storage::disk('public')->exists($chronology->photo_path)) {
            Storage::disk('public')->delete($chronology->photo_path);
        }
        if ($chronology->video_path && Storage::disk('public')->exists($chronology->video_path)) {
            Storage::disk('public')->delete($chronology->video_path);
        }

        $chronology->delete();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Pesan berhasil dihapus.',
            ]);
        }

        return redirect()->back()->with('success', 'Pesan berhasil dihapus.');
    }

    /**
     * Server-Sent Events (SSE) live chat stream for real-time synchronization across accounts.
     */
    public function stream(Request $request, Tiket $tiket): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        Gate::authorize('view', $tiket);

        $lastId = (int) $request->query('last_id', 0);
        $currentUserId = $request->user()?->id;

        // Release the session lock immediately so concurrent requests (like POSTing a message) are not blocked!
        if (session()->isStarted()) {
            session()->save();
        }

        return response()->stream(function () use ($tiket, $lastId, $currentUserId) {
            // Disable output buffering for real-time flush
            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            $currentLastId = $lastId;
            $startTime = time();

            // Run loop for up to 25 seconds (safe for PHP max execution and Nginx timeout)
            while (time() - $startTime < 25) {
                if (connection_aborted()) {
                    break;
                }

                $newChronologies = TicketChronology::with(['user', 'replyTo.user'])
                    ->where('tiket_id', $tiket->id)
                    ->where('id', '>', $currentLastId)
                    ->orderBy('id', 'asc')
                    ->get();

                if ($newChronologies->isNotEmpty()) {
                    foreach ($newChronologies as $chron) {
                        $currentLastId = max($currentLastId, $chron->id);
                        $isSelf = $currentUserId && $chron->user_id === $currentUserId;
                        $replyMeta = $this->extractReplyMetadata($chron, $currentUserId);

                        $payload = [
                            'id' => $chron->id,
                            'tiket_id' => $chron->tiket_id,
                            'user_id' => $chron->user_id,
                            'sender_name' => $isSelf ? 'Anda' : ($chron->user?->name ?? 'User'),
                            'real_sender_name' => $chron->user?->name ?? 'User',
                            'is_self' => $isSelf,
                            'sender_badge' => $chron->user?->chat_badge ?? ($chron->user?->division ?: 'Petugas'),
                            'sender_avatar' => $chron->user?->avatar_url,
                            'sender_initials' => $chron->user?->initials ?? 'U',
                            'message' => $replyMeta['clean_message'],
                            'category' => $chron->category ?? 'LAIN',
                            'time_str' => $chron->created_at ? $chron->created_at->format('H:i') . ' WIB' : '',
                            'date_str' => $chron->created_at ? $chron->created_at->format('d M Y, H:i') . ' WIB' : '',
                            'latitude' => $chron->latitude ? (float) $chron->latitude : null,
                            'longitude' => $chron->longitude ? (float) $chron->longitude : null,
                            'photo_url' => $chron->photo_url,
                            'video_url' => $chron->video_url,
                            'reply_to_id' => $chron->reply_to_id,
                            'reply_sender' => $replyMeta['reply_sender'],
                            'reply_snippet' => $replyMeta['reply_snippet'],
                        ];

                        echo "event: new_message\n";
                        echo "data: " . json_encode($payload) . "\n\n";
                        flush();
                    }
                }

                // Send periodic heartbeat comment to keep connection alive
                echo ": keepalive\n\n";
                flush();

                usleep(1500000); // Poll every 1.5s
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Polling fallback endpoint for chat synchronization.
     */
    public function poll(Request $request, Tiket $tiket): JsonResponse
    {
        Gate::authorize('view', $tiket);

        $lastId = (int) $request->query('last_id', 0);
        $currentUserId = $request->user()?->id;

        // Auto mark incoming unread messages as read when viewing/polling this ticket
        if ($currentUserId) {
            TicketChronology::where('tiket_id', $tiket->id)
                ->where('user_id', '!=', $currentUserId)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            TicketChronology::recordReadsForTicket($tiket->id, $currentUserId);
        }

        // Get max read ID for self messages (up to which our own messages have been read by others)
        $maxReadSelfId = (int) TicketChronology::where('tiket_id', $tiket->id)
            ->where('user_id', $currentUserId)
            ->whereNotNull('read_at')
            ->max('id');

        $withRelations = ['user', 'replyTo.user'];
        if (TicketChronology::ensureReadsTableExists()) {
            $withRelations[] = 'reads.user';
        }

        $newChronologies = TicketChronology::with($withRelations)
            ->where('tiket_id', $tiket->id)
            ->where('id', '>', $lastId)
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($chron) use ($currentUserId) {
                $isSelf = $currentUserId && $chron->user_id === $currentUserId;
                $replyMeta = $this->extractReplyMetadata($chron, $currentUserId);
                return [
                    'id' => $chron->id,
                    'tiket_id' => $chron->tiket_id,
                    'user_id' => $chron->user_id,
                    'sender_name' => $isSelf ? 'Anda' : ($chron->user?->name ?? 'User'),
                    'real_sender_name' => $chron->user?->name ?? 'User',
                    'is_self' => $isSelf,
                    'sender_badge' => $chron->user?->chat_badge ?? ($chron->user?->division ?: 'Petugas'),
                    'sender_avatar' => $chron->user?->avatar_url,
                    'sender_initials' => $chron->user?->initials ?? 'U',
                    'message' => $replyMeta['clean_message'],
                    'category' => $chron->category ?? 'LAIN',
                    'time_str' => $chron->created_at ? $chron->created_at->format('H:i') . ' WIB' : '',
                    'date_str' => $chron->created_at ? $chron->created_at->format('d M Y, H:i') . ' WIB' : '',
                    'latitude' => $chron->latitude ? (float) $chron->latitude : null,
                    'longitude' => $chron->longitude ? (float) $chron->longitude : null,
                    'photo_url' => $chron->photo_url,
                    'video_url' => $chron->video_url,
                    'reply_to_id' => $chron->reply_to_id,
                    'reply_sender' => $replyMeta['reply_sender'],
                    'reply_snippet' => $replyMeta['reply_snippet'],
                    'is_read' => !empty($chron->read_at),
                    'read_by' => $chron->formatReaders(),
                ];
            });

        return response()->json([
            'success' => true,
            'messages' => $newChronologies,
            'max_read_self_id' => $maxReadSelfId,
            'ticket_state_hash' => $tiket->liveStateHash(),
        ]);
    }

    /**
     * Load older chronology messages before a given ID ("Muat lebih lama").
     */
    public function older(Request $request, Tiket $tiket): JsonResponse
    {
        Gate::authorize('view', $tiket);

        $beforeId = (int) $request->query('before_id', 0);
        $currentUserId = $request->user()?->id;

        $query = TicketChronology::with(['user', 'replyTo.user'])
            ->where('tiket_id', $tiket->id);

        if ($beforeId > 0) {
            $query->where('id', '<', $beforeId);
        }

        $batch = $query->orderByDesc('id')
            ->limit(51)
            ->get();

        $hasMore = $batch->count() > 50;
        $chronologies = $batch->take(50)->reverse()->values();
        $oldestId = (int) ($chronologies->first()?->id ?? 0);

        $messages = $chronologies->map(function ($chron) use ($currentUserId) {
            $isSelf = $currentUserId && $chron->user_id === $currentUserId;
            $replyMeta = $this->extractReplyMetadata($chron, $currentUserId);
            return [
                'id' => $chron->id,
                'tiket_id' => $chron->tiket_id,
                'user_id' => $chron->user_id,
                'sender_name' => $isSelf ? 'Anda' : ($chron->user?->name ?? 'User'),
                'real_sender_name' => $chron->user?->name ?? 'User',
                'is_self' => $isSelf,
                'sender_badge' => $chron->user?->chat_badge ?? ($chron->user?->division ?: 'Petugas'),
                'sender_avatar' => $chron->user?->avatar_url,
                'sender_initials' => $chron->user?->initials ?? 'U',
                'message' => $replyMeta['clean_message'],
                'category' => $chron->category ?? 'LAIN',
                'time_str' => $chron->created_at ? $chron->created_at->format('H:i') . ' WIB' : '',
                'date_str' => $chron->created_at ? $chron->created_at->format('d M Y, H:i') . ' WIB' : '',
                'created_at_date' => $chron->created_at ? $chron->created_at->format('Y-m-d') : '',
                'latitude' => $chron->latitude ? (float) $chron->latitude : null,
                'longitude' => $chron->longitude ? (float) $chron->longitude : null,
                'photo_url' => $chron->photo_url,
                'video_url' => $chron->video_url,
                'reply_to_id' => $chron->reply_to_id,
                'reply_sender' => $replyMeta['reply_sender'],
                'reply_snippet' => $replyMeta['reply_snippet'],
                'is_read' => !empty($chron->read_at),
                'read_by' => [],
            ];
        });

        return response()->json([
            'success' => true,
            'messages' => $messages,
            'oldest_id' => $oldestId,
            'has_more' => $hasMore,
        ]);
    }

    /**
     * Ekstrak metadata kutipan balasan (WhatsApp-style) baik dari relasi replyTo maupun format fallback [Balas @...].
     */
    private function extractReplyMetadata(TicketChronology $chron, ?int $currentUserId = null): array
    {
        $rawMessage = (string) ($chron->message ?? '');
        $cleanMessage = $rawMessage;
        $replySender = null;
        $replySnippet = null;

        if (! empty($chron->reply_to_id) && $chron->relationLoaded('replyTo') && $chron->replyTo) {
            $replySender = ($currentUserId && $chron->replyTo->user_id === $currentUserId)
                ? 'Anda'
                : ($chron->replyTo->user?->name ?? 'User');

            $parentMsg = trim((string) ($chron->replyTo->message ?? ''));
            if ($parentMsg !== '' && preg_match('/^\[Balas @[^\]]+\]:\s*(.*)$/s', $parentMsg, $pm)) {
                $parentMsg = trim($pm[1]);
            }
            $replySnippet = $parentMsg !== ''
                ? $parentMsg
                : ($chron->replyTo->latitude ? '📍 Titik Lokasi Lapangan' : ($chron->replyTo->photo_path ? '📷 Lampiran Foto' : ($chron->replyTo->video_path ? '🎥 Lampiran Video' : 'Pesan')));

            if ($rawMessage !== '' && preg_match('/^\[Balas @[^\]]+\]:\s*(.*)$/s', $rawMessage, $cm)) {
                $cleanMessage = trim($cm[1]);
            }
        } elseif ($rawMessage !== '' && preg_match('/^\[Balas @([^\]\|]+)(?:\s*\|\s*([^\]]+))?\]:\s*(.*)$/s', $rawMessage, $matches)) {
            $replySender = trim($matches[1]);
            $replySnippet = ! empty($matches[2]) ? trim($matches[2]) : null;
            $cleanMessage = trim($matches[3]);
        }

        return [
            'reply_sender' => $replySender,
            'reply_snippet' => $replySnippet,
            'clean_message' => $cleanMessage,
        ];
    }

    /**
     * Explicit mark read endpoint for real-time receipt acknowledgement.
     */
    public function markRead(Request $request, Tiket $tiket): JsonResponse
    {
        Gate::authorize('view', $tiket);

        $currentUserId = $request->user()?->id;
        if ($currentUserId) {
            $markedCount = TicketChronology::where('tiket_id', $tiket->id)
                ->where('user_id', '!=', $currentUserId)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            TicketChronology::recordReadsForTicket($tiket->id, $currentUserId);

            if ($markedCount > 0) {
                try {
                    if (config('broadcasting.default') === 'reverb') {
                        $maxReadIncomingId = (int) TicketChronology::where('tiket_id', $tiket->id)
                            ->where('user_id', '!=', $currentUserId)
                            ->whereNotNull('read_at')
                            ->max('id');
                        if ($maxReadIncomingId > 0) {
                            broadcast(new TicketChronologyRead($tiket->id, $currentUserId, $maxReadIncomingId))->toOthers();
                        }
                    }
                } catch (\Throwable) {}
            }
        }

        $maxReadSelfId = (int) TicketChronology::where('tiket_id', $tiket->id)
            ->where('user_id', $currentUserId)
            ->whereNotNull('read_at')
            ->max('id');

        return response()->json([
            'success' => true,
            'max_read_self_id' => $maxReadSelfId,
        ]);
    }

    /**
     * Return per-user read receipts for a specific chronology message (Info Pesan modal).
     */
    public function reads(Request $request, TicketChronology $chronology): JsonResponse
    {
        if ($chronology->ticket) {
            Gate::authorize('view', $chronology->ticket);
        }

        $readers = $chronology->formatReaders();

        return response()->json([
            'success' => true,
            'readers' => $readers,
            'read_at_label' => $chronology->read_at
                ? $chronology->read_at->format('d M Y, H:i') . ' WIB'
                : (count($readers) > 0 ? $readers[0]['read_at'] : 'Belum dibaca'),
        ]);
    }

    /**
     * Stream chronology photo attachment reliably across Docker/VPS environments.
     */
    public function photo(TicketChronology $chronology): BinaryFileResponse
    {
        if (empty($chronology->photo_path)) {
            abort(404);
        }

        $cleanPath = ltrim($chronology->photo_path, '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, 8);
        }

        if (Storage::disk('private')->exists($cleanPath)) {
            return response()->file(Storage::disk('private')->path($cleanPath), [
                'Cache-Control' => 'private, max-age=86400',
            ]);
        }

        if (Storage::disk('public')->exists($cleanPath)) {
            return response()->file(Storage::disk('public')->path($cleanPath), [
                'Cache-Control' => 'private, max-age=86400',
            ]);
        }

        if (file_exists(public_path('storage/' . $cleanPath))) {
            return response()->file(public_path('storage/' . $cleanPath), [
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }

        if (file_exists(public_path($cleanPath))) {
            return response()->file(public_path($cleanPath), [
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }

        abort(404);
    }

    /**
     * Stream chronology video attachment reliably across Docker/VPS environments.
     */
    public function video(TicketChronology $chronology): BinaryFileResponse
    {
        if (empty($chronology->video_path)) {
            abort(404);
        }

        $cleanPath = ltrim($chronology->video_path, '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, 8);
        }

        if (Storage::disk('private')->exists($cleanPath)) {
            return response()->file(Storage::disk('private')->path($cleanPath), [
                'Cache-Control' => 'private, max-age=86400',
            ]);
        }

        if (Storage::disk('public')->exists($cleanPath)) {
            return response()->file(Storage::disk('public')->path($cleanPath), [
                'Cache-Control' => 'private, max-age=86400',
            ]);
        }

        if (file_exists(public_path('storage/' . $cleanPath))) {
            return response()->file(public_path('storage/' . $cleanPath), [
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }

        if (file_exists(public_path($cleanPath))) {
            return response()->file(public_path($cleanPath), [
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }

        abort(404);
    }

    /**
     * Lightweight polling endpoint for NOC monitoring accounts to detect new ticket chronologies.
     */
    public function nocLatest(Request $request): JsonResponse
    {
        /** @var \App\Models\User|null $user */
        $user = $request->user();
        if (! $user) {
            return response()->json(['latest_id' => 0, 'items' => []]);
        }

        $sinceId = (int) $request->input('since_id', 0);

        $query = TicketChronology::query()
            ->with(['user:id,name', 'tiket:id,no_tiket,kategori_tiket,customer_name,backbone_segment,status'])
            ->where('user_id', '!=', $user->id)
            ->where('created_at', '>=', now('Asia/Jakarta')->subMinutes(30));

        if ($sinceId > 0) {
            $query->where('id', '>', $sinceId);
        }

        $entries = $query->orderByDesc('id')->limit(5)->get();

        $latestId = $entries->isNotEmpty()
            ? (int) $entries->first()->id
            : ($sinceId > 0 ? $sinceId : (int) TicketChronology::query()->max('id'));

        $items = $entries->map(function (TicketChronology $c): array {
            $t = $c->tiket;
            $target = $t?->customer_name ?: ($t?->backbone_segment ?: ($t?->kategori_tiket ?? 'Tiket'));
            $msg = trim((string) $c->message);
            if ($msg === '') {
                $msg = $c->photo_path ? '📷 Lampiran Foto' : ($c->video_path ? '🎥 Lampiran Video' : 'Update Kronologi');
            }

            return [
                'id' => (int) $c->id,
                'tiket_id' => (int) $c->tiket_id,
                'no_tiket' => $t?->no_tiket ?? ('#' . $c->tiket_id),
                'target' => $target,
                'sender' => $c->user?->name ?? 'Teknisi',
                'message' => \Illuminate\Support\Str::limit($msg, 90),
                'time' => $c->created_at?->setTimezone('Asia/Jakarta')->format('H:i') ?? '',
                'url' => route('tickets.show', $c->tiket_id),
            ];
        })->values()->all();

        return response()->json([
            'latest_id' => $latestId,
            'items' => $items,
        ]);
    }
}
