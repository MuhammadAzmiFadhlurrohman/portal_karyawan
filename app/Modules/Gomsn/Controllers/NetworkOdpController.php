<?php

namespace App\Modules\Gomsn\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Odp;
use App\Models\OdpCustomer;
use App\Models\OdpUserHistory;
use App\Models\Olt;
use App\Models\Pon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class NetworkOdpController extends Controller
{
    /**
     * Check if user is authorized to perform CUD (Create, Update, Delete)
     */
    protected function canManageNetwork(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole(['admin', 'super_admin', 'atasan', 'atasan_teknik', 'manager_teknisi'])
            || $user->can('gomsn.network.manage');
    }

    protected function authorizeNetworkManager(): void
    {
        if (! $this->canManageNetwork()) {
            abort(403, 'Akses Ditolak: Hanya Admin dan Atasan Teknisi yang memiliki wewenang menambah, mengubah, atau menghapus data jaringan OLT, PON & ODP.');
        }
    }

    /**
     * Level 1: Daftar PON berdasarkan OLT yang dipilih.
     */
    public function index(Request $request): View
    {
        $olts = Olt::query()->orderBy('id')->get();

        if ($olts->isEmpty() || Pon::count() === 0) {
            try {
                \Illuminate\Support\Facades\Artisan::call('db:seed', [
                    '--class' => \Database\Seeders\NetworkOdpSeeder::class,
                    '--force' => true,
                ]);
            } catch (\Throwable $e) {
                // If seeder fails, fallback gracefully
            }
            $olts = Olt::query()->orderBy('id')->get();
        }

        if ($olts->isEmpty()) {
            $olts = collect([
                Olt::create(['nama_olt' => 'OLT MSN', 'kode' => 'MSN']),
                Olt::create(['nama_olt' => 'OLT BAGONG', 'kode' => 'BAGONG']),
                Olt::create(['nama_olt' => 'OLT SOREANG', 'kode' => 'SOREANG']),
                Olt::create(['nama_olt' => 'OLT KOPO', 'kode' => 'KOPO']),
            ]);
        }

        $oltId = $request->query('olt_id', $olts->first()->id);
        $selectedOlt = $olts->firstWhere('id', (int) $oltId) ?? $olts->first();

        $query = $selectedOlt->pons()->withCount('odps');

        if ($search = $request->query('search')) {
            $query->where('nama_pon', 'like', "%{$search}%");
        }

        $pons = $query->orderBy('id', 'asc')->paginate(20)->withQueryString();

        // Calculate usage for each PON dynamically
        foreach ($pons as $pon) {
            $pon->calculated_usage = $pon->odps_count;
        }

        // Global KPI Stats for Page Header
        $totalOlts = $olts->count();
        $totalPons = Pon::count();
        $totalOdps = Odp::count();
        $totalCustomers = OdpCustomer::where('status', 'aktif')->count();
        $canManage = $this->canManageNetwork();

        return view('gomsn.network.pons.index', compact(
            'olts', 'selectedOlt', 'pons', 'totalOlts', 'totalPons', 'totalOdps', 'totalCustomers', 'canManage'
        ));
    }

    /**
     * Tambah PON baru.
     */
    public function storePon(Request $request, Olt $olt): RedirectResponse
    {
        $this->authorizeNetworkManager();

        $validated = $request->validate([
            'nama_pon' => ['required', 'string', 'max:150'],
            'port_max' => ['required', 'integer', 'in:2,4,8,16,24,32'],
        ]);

        $olt->pons()->create([
            'nama_pon' => $validated['nama_pon'],
            'port_max' => (int) $validated['port_max'],
            'port_terisi' => 0,
        ]);

        return redirect()->route('gomsn.network.index', ['olt_id' => $olt->id])
            ->with('success', "PON {$validated['nama_pon']} berhasil ditambahkan pada {$olt->nama_olt}.");
    }

    /**
     * Update PON.
     */
    public function updatePon(Request $request, Pon $pon): RedirectResponse
    {
        $this->authorizeNetworkManager();

        $validated = $request->validate([
            'nama_pon' => ['required', 'string', 'max:150'],
            'port_max' => ['required', 'integer', 'in:2,4,8,16,24,32'],
            'olt_id' => ['nullable', 'integer', 'exists:olts,id'],
        ]);

        $oldOltId = (int) $pon->olt_id;
        $newOltId = ! empty($validated['olt_id']) ? (int) $validated['olt_id'] : $oldOltId;

        $pon->update([
            'nama_pon' => $validated['nama_pon'],
            'port_max' => (int) $validated['port_max'],
            'olt_id' => $newOltId,
        ]);

        if ($newOltId !== $oldOltId) {
            $newOlt = Olt::find($newOltId);
            return back()->with('success', "PON {$pon->nama_pon} berhasil dipindahkan ke {$newOlt?->nama_olt}.");
        }

        return back()->with('success', "PON {$pon->nama_pon} berhasil diperbarui.");
    }

    /**
     * Hapus PON.
     */
    public function destroyPon(Pon $pon): RedirectResponse
    {
        $this->authorizeNetworkManager();

        $oltId = $pon->olt_id;
        $namaPon = $pon->nama_pon;
        $pon->delete();

        return redirect()->route('gomsn.network.index', ['olt_id' => $oltId])
            ->with('success', "PON {$namaPon} berhasil dihapus.");
    }

    /**
     * Level 2: Daftar ODP pada PON terpilih.
     */
    public function showPon(Request $request, Olt $olt, Pon $pon): View
    {
        $query = $pon->odps()->withCount(['customers' => function ($q) {
            $q->where('status', 'aktif');
        }]);

        if ($search = $request->query('search')) {
            $query->where('nama_odp', 'like', "%{$search}%");
        }

        $odps = $query->orderBy('id', 'asc')->paginate(25)->withQueryString();
        $allPons = Pon::with('olt:id,nama_olt')->orderBy('olt_id')->orderBy('nama_pon')->get(['id', 'olt_id', 'nama_pon']);
        $canManage = $this->canManageNetwork();

        return view('gomsn.network.odps.index', compact('olt', 'pon', 'odps', 'allPons', 'canManage'));
    }

    /**
     * Tambah ODP baru pada PON.
     */
    public function storeOdp(Request $request, Pon $pon): RedirectResponse
    {
        $this->authorizeNetworkManager();

        $validated = $request->validate([
            'nama_odp' => ['required', 'string', 'max:150'],
            'port_max' => ['required', 'integer', 'in:4,8,16,20,24,32'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
        ]);

        $odp = $pon->odps()->create([
            'nama_odp' => $validated['nama_odp'],
            'port_max' => (int) $validated['port_max'],
            'latitude' => $validated['latitude'] ?? 0.0,
            'longitude' => $validated['longitude'] ?? 0.0,
            'port_terpakai' => 0,
        ]);

        $pon->recalculateUsage();

        return redirect()->route('gomsn.network.pons.show', ['olt' => $pon->olt_id, 'pon' => $pon->id])
            ->with('success', "ODP {$odp->nama_odp} berhasil ditambahkan pada {$pon->nama_pon}.");
    }

    /**
     * Update ODP.
     */
    public function updateOdp(Request $request, Odp $odp): RedirectResponse
    {
        $this->authorizeNetworkManager();

        $validated = $request->validate([
            'nama_odp' => ['required', 'string', 'max:150'],
            'port_max' => ['required', 'integer', 'in:4,8,16,20,24,32'],
            'pon_id' => ['nullable', 'integer', 'exists:pons,id'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
        ]);

        $oldPon = $odp->pon;
        $newPonId = ! empty($validated['pon_id']) ? (int) $validated['pon_id'] : (int) $odp->pon_id;
        $moved = $newPonId !== (int) $odp->pon_id;

        $odp->update([
            'nama_odp' => $validated['nama_odp'],
            'port_max' => (int) $validated['port_max'],
            'pon_id' => $newPonId,
            'latitude' => $validated['latitude'] ?? $odp->latitude,
            'longitude' => $validated['longitude'] ?? $odp->longitude,
        ]);

        if ($moved) {
            $oldPon?->recalculateUsage();
            $newPon = Pon::find($newPonId);
            $newPon?->recalculateUsage();

            return back()->with('success', "ODP {$odp->nama_odp} berhasil dipindahkan ke PON {$newPon?->nama_pon}.");
        }

        return back()->with('success', "ODP {$odp->nama_odp} berhasil diperbarui.");
    }

    /**
     * Hapus ODP.
     */
    public function destroyOdp(Odp $odp): RedirectResponse
    {
        $this->authorizeNetworkManager();

        $pon = $odp->pon;
        $namaOdp = $odp->nama_odp;
        $odp->delete();

        if ($pon) {
            $pon->recalculateUsage();
            return redirect()->route('gomsn.network.pons.show', ['olt' => $pon->olt_id, 'pon' => $pon->id])
                ->with('success', "ODP {$namaOdp} berhasil dihapus.");
        }

        return back()->with('success', "ODP {$namaOdp} berhasil dihapus.");
    }

    /**
     * Level 3: Daftar Pelanggan/User pada ODP terpilih.
     */
    public function showOdp(Request $request, Olt $olt, Pon $pon, Odp $odp): View
    {
        $query = $odp->customers();

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_user', 'like', "%{$search}%")
                    ->orWhere('nomor_internet', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%")
                    ->orWhere('nomor', 'like', "%{$search}%")
                    ->orWhere('layanan', 'like', "%{$search}%")
                    ->orWhere('note', 'like', "%{$search}%");
            });
        }

        $customers = $query->orderBy('id', 'asc')->paginate(30)->withQueryString();
        
        // Auto-enrich data dari view_batchjob IMS untuk pelanggan yang datanya masih kosong
        $this->enrichCustomersWithImsData($customers);

        $histories = $odp->histories()->take(40)->get();
        $allOdps = Odp::with('pon.olt:id,nama_olt')
            ->where('pon_id', $pon->id)
            ->orderBy('nama_odp')
            ->get(['id', 'pon_id', 'nama_odp', 'port_terpakai', 'port_max']);
        $canManage = $this->canManageNetwork();

        return view('gomsn.network.customers.index', compact('olt', 'pon', 'odp', 'customers', 'histories', 'allOdps', 'canManage'));
    }

    /**
     * Sinkronkan data seluruh pelanggan pada ODP dari database IMS (view_batchjob).
     */
    public function syncImsOdp(Olt $olt, Pon $pon, Odp $odp): RedirectResponse
    {
        $customers = $odp->customers()->get();
        $cids = $customers->pluck('nomor_internet')->filter()->unique()->toArray();

        if (empty($cids)) {
            return back()->with('info', "Tidak ada pelanggan terdaftar di ODP {$odp->nama_odp} untuk disinkronkan.");
        }

        try {
            $imsRecords = DB::connection('ims')
                ->table('view_batchjob')
                ->whereIn('nomor_internet', $cids)
                ->get([
                    'nomor_internet',
                    'alamat_pasang',
                    'nomor_hp',
                    'nama_kategori_bandwith',
                    'desc_registrasi',
                    'aktivasi_note_finish',
                ])
                ->keyBy('nomor_internet');

            $updated = 0;
            foreach ($customers as $c) {
                if (isset($imsRecords[$c->nomor_internet])) {
                    $ims = $imsRecords[$c->nomor_internet];
                    $updates = [];

                    if (!empty($ims->alamat_pasang) && $c->alamat !== $ims->alamat_pasang) {
                        $updates['alamat'] = $ims->alamat_pasang;
                    }
                    if (!empty($ims->nomor_hp) && $c->nomor !== $ims->nomor_hp) {
                        $updates['nomor'] = $ims->nomor_hp;
                    }
                    if (!empty($ims->nama_kategori_bandwith) && $c->layanan !== $ims->nama_kategori_bandwith) {
                        $updates['layanan'] = $ims->nama_kategori_bandwith;
                    }
                    if (!empty($ims->desc_registrasi) && $c->status !== $ims->desc_registrasi) {
                        $updates['status'] = $ims->desc_registrasi;
                    }
                    if (!empty($ims->aktivasi_note_finish) && $c->note !== $ims->aktivasi_note_finish) {
                        $updates['note'] = $ims->aktivasi_note_finish;
                    }

                    if (!empty($updates)) {
                        $c->updateQuietly($updates);
                        $updated++;
                    }
                }
            }

            return back()->with('success', "Berhasil menyinkronkan {$updated} data pelanggan dari database IMS.");
        } catch (\Throwable $e) {
            return back()->with('error', "Gagal menyinkronkan ke IMS: " . $e->getMessage());
        }
    }

    /**
     * Tambah Pelanggan / User baru ke ODP.
     */
    public function storeCustomer(Request $request, Odp $odp): RedirectResponse
    {
        $this->authorizeNetworkManager();

        $validated = $request->validate([
            'nomor_internet' => ['required', 'string', 'max:100'],
            'nama_user' => ['required', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string'],
            'layanan' => ['nullable', 'string', 'max:100'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'nomor' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $oltName = $odp->pon?->olt?->kode ?? $odp->pon?->olt?->nama_olt ?? 'MSN';

        // Auto-fetch data dari IMS jika input kosong
        $layanan = $validated['layanan'] ?? null;
        $alamat = $validated['alamat'] ?? null;
        $nomor = $validated['nomor'] ?? null;
        $note = $validated['note'] ?? null;
        $status = 'aktif';

        try {
            $ims = DB::connection('ims')
                ->table('view_batchjob')
                ->where('nomor_internet', $validated['nomor_internet'])
                ->first([
                    'alamat_pasang',
                    'nomor_hp',
                    'nama_kategori_bandwith',
                    'desc_registrasi',
                    'aktivasi_note_finish',
                ]);

            if ($ims) {
                $alamat = $alamat ?: $ims->alamat_pasang;
                $nomor = $nomor ?: $ims->nomor_hp;
                $layanan = $layanan ?: $ims->nama_kategori_bandwith;
                $status = $ims->desc_registrasi ?: $status;
                $note = $note ?: $ims->aktivasi_note_finish;
            }
        } catch (\Throwable $e) {
            Log::warning("Gagal fetch data IMS saat storeCustomer: " . $e->getMessage());
        }

        $customer = $odp->customers()->create([
            'nomor_internet' => $validated['nomor_internet'],
            'nama_user' => $validated['nama_user'],
            'keterangan' => $validated['keterangan'] ?? null,
            'layanan' => $layanan,
            'alamat' => $alamat,
            'nomor' => $nomor,
            'olt_name' => $oltName,
            'note' => $note,
            'status' => $status,
        ]);

        // Catat riwayat
        OdpUserHistory::create([
            'odp_id' => $odp->id,
            'pon_id' => $odp->pon_id,
            'user_id' => auth()->id(),
            'nomor_internet' => $customer->nomor_internet,
            'nama_pon' => $odp->pon?->nama_pon,
            'nama_odp' => $odp->nama_odp,
            'nama_user' => $customer->nama_user,
            'aksi' => 'tambah',
            'keterangan' => $customer->keterangan ?? 'Ditambahkan via Portal GoMSN2',
            'waktu_input' => now(),
        ]);

        $odp->recalculateUsage();

        return back()->with('success', "Pelanggan {$customer->nama_user} ({$customer->nomor_internet}) berhasil ditambahkan ke ODP {$odp->nama_odp}.");
    }

    /**
     * Update Pelanggan.
     */
    public function updateCustomer(Request $request, OdpCustomer $customer): RedirectResponse
    {
        $this->authorizeNetworkManager();

        $validated = $request->validate([
            'odp_id' => ['nullable', 'integer', 'exists:odps,id'],
            'nomor_internet' => ['required', 'string', 'max:100'],
            'nama_user' => ['required', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string'],
            'layanan' => ['nullable', 'string', 'max:100'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'nomor' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'in:aktif,isolir,nonaktif'],
        ]);

        $oldOdp = $customer->odp()->with('pon')->first();
        $newOdpId = ! empty($validated['odp_id']) ? (int) $validated['odp_id'] : (int) $customer->odp_id;
        $moved = $newOdpId !== (int) $customer->odp_id;

        $updateData = collect($validated)->except(['odp_id'])->all();
        $updateData['odp_id'] = $newOdpId;
        $customer->update($updateData);
        $customer->load('odp.pon');
        $newOdp = $customer->odp;

        if ($moved && $oldOdp && $newOdp) {
            $moveNote = "Pindah ODP dari {$oldOdp->nama_odp} ke {$newOdp->nama_odp}" . (! empty($customer->keterangan) ? " ({$customer->keterangan})" : '');

            OdpUserHistory::create([
                'odp_id' => $oldOdp->id,
                'pon_id' => $oldOdp->pon_id,
                'user_id' => auth()->id(),
                'nomor_internet' => $customer->nomor_internet,
                'nama_pon' => $oldOdp->pon?->nama_pon,
                'nama_odp' => $oldOdp->nama_odp,
                'nama_user' => $customer->nama_user,
                'aksi' => 'pindah_odp',
                'keterangan' => $moveNote,
                'waktu_input' => now(),
            ]);

            OdpUserHistory::create([
                'odp_id' => $newOdp->id,
                'pon_id' => $newOdp->pon_id,
                'user_id' => auth()->id(),
                'nomor_internet' => $customer->nomor_internet,
                'nama_pon' => $newOdp->pon?->nama_pon,
                'nama_odp' => $newOdp->nama_odp,
                'nama_user' => $customer->nama_user,
                'aksi' => 'pindah_odp',
                'keterangan' => $moveNote,
                'waktu_input' => now(),
            ]);

            $oldOdp->recalculateUsage();
            $newOdp->recalculateUsage();

            return back()->with('success', "Pelanggan {$customer->nama_user} berhasil dipindahkan dari {$oldOdp->nama_odp} ke {$newOdp->nama_odp}.");
        }

        // Catat riwayat
        OdpUserHistory::create([
            'odp_id' => $customer->odp_id,
            'pon_id' => $customer->odp?->pon_id,
            'user_id' => auth()->id(),
            'nomor_internet' => $customer->nomor_internet,
            'nama_pon' => $customer->odp?->pon?->nama_pon,
            'nama_odp' => $customer->odp?->nama_odp,
            'nama_user' => $customer->nama_user,
            'aksi' => 'edit',
            'keterangan' => $customer->keterangan ?? 'Perubahan data pelanggan',
            'waktu_input' => now(),
        ]);

        $customer->odp?->recalculateUsage();

        return back()->with('success', "Data pelanggan {$customer->nama_user} berhasil diperbarui.");
    }

    /**
     * Hapus Pelanggan dari ODP.
     */
    public function destroyCustomer(OdpCustomer $customer): RedirectResponse
    {
        $this->authorizeNetworkManager();

        $odp = $customer->odp;
        $namaUser = $customer->nama_user;
        $nomor = $customer->nomor_internet;

        // Catat riwayat sebelum hapus
        OdpUserHistory::create([
            'odp_id' => $customer->odp_id,
            'pon_id' => $odp?->pon_id,
            'user_id' => auth()->id(),
            'nomor_internet' => $nomor,
            'nama_pon' => $odp?->pon?->nama_pon,
            'nama_odp' => $odp?->nama_odp,
            'nama_user' => $namaUser,
            'aksi' => 'hapus',
            'keterangan' => 'Dihapus dari port ODP',
            'waktu_input' => now(),
        ]);

        $customer->delete();

        if ($odp) {
            $odp->recalculateUsage();
        }

        return back()->with('success', "Pelanggan {$namaUser} ({$nomor}) berhasil dihapus dari ODP.");
    }

    /**
     * API / JSON History logs for an ODP.
     */
    public function histories(Odp $odp): JsonResponse
    {
        $histories = $odp->histories()->take(50)->get();
        return response()->json([
            'odp' => $odp->nama_odp,
            'histories' => $histories,
        ]);
    }

    /**
     * Sinkronkan data pelanggan yang kosong dari database IMS (view_batchjob).
     * Mapping:
     * - alamat = alamat_pasang
     * - nomor = nomor_hp
     * - layanan = nama_kategori_bandwith
     * - status = desc_registrasi
     * - note = aktivasi_note_finish
     */
    protected function enrichCustomersWithImsData($customers): void
    {
        try {
            $cids = $customers->getCollection()->pluck('nomor_internet')->filter()->unique()->toArray();
            if (empty($cids)) {
                return;
            }

            $imsRecords = DB::connection('ims')
                ->table('view_batchjob')
                ->whereIn('nomor_internet', $cids)
                ->get([
                    'nomor_internet',
                    'alamat_pasang',
                    'nomor_hp',
                    'nama_kategori_bandwith',
                    'desc_registrasi',
                    'aktivasi_note_finish',
                ])
                ->keyBy('nomor_internet');

            foreach ($customers->getCollection() as $c) {
                if (isset($imsRecords[$c->nomor_internet])) {
                    $ims = $imsRecords[$c->nomor_internet];
                    $updates = [];

                    if (empty($c->alamat) && !empty($ims->alamat_pasang)) {
                        $c->alamat = $ims->alamat_pasang;
                        $updates['alamat'] = $ims->alamat_pasang;
                    }
                    if (empty($c->nomor) && !empty($ims->nomor_hp)) {
                        $c->nomor = $ims->nomor_hp;
                        $updates['nomor'] = $ims->nomor_hp;
                    }
                    if ((empty($c->layanan) || $c->layanan === 'BROADBAND FREE') && !empty($ims->nama_kategori_bandwith)) {
                        $c->layanan = $ims->nama_kategori_bandwith;
                        $updates['layanan'] = $ims->nama_kategori_bandwith;
                    }
                    if (!empty($ims->desc_registrasi) && $c->status !== $ims->desc_registrasi) {
                        $c->status = $ims->desc_registrasi;
                        $updates['status'] = $ims->desc_registrasi;
                    }
                    if (empty($c->note) && !empty($ims->aktivasi_note_finish)) {
                        $c->note = $ims->aktivasi_note_finish;
                        $updates['note'] = $ims->aktivasi_note_finish;
                    }

                    if (!empty($updates)) {
                        $c->updateQuietly($updates);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal sinkron data IMS (view_batchjob): ' . $e->getMessage());
        }
    }
}
