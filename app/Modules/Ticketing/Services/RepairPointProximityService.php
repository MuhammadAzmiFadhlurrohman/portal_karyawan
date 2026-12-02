<?php

namespace App\Modules\Ticketing\Services;

use App\Models\RepairPoint;
use App\Models\Tiket;
use Illuminate\Support\Collection;

class RepairPointProximityService
{
    public const DEFAULT_RADIUS_METERS = 150;

    /**
     * Calculate distance between two GPS coordinates in meters using the Haversine formula.
     */
    public function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return $earthRadius * $c;
    }

    /**
     * Find historical repair points from OTHER tickets within $radiusMeters of ($lat, $lng).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function findNearbyHistoricalPoints(
        float $lat,
        float $lng,
        int $excludeTiketId,
        int $radiusMeters = self::DEFAULT_RADIUS_METERS,
        int $limit = 10
    ): Collection {
        // ~111,320 meters per degree latitude
        $latDelta = ($radiusMeters / 111320.0) * 1.25;
        $cosLat = max(0.1, abs(cos(deg2rad($lat))));
        $lngDelta = ($radiusMeters / (111320.0 * $cosLat)) * 1.25;

        $candidates = RepairPoint::query()
            ->with(['ticket:id,no_tiket,kategori_tiket,status,customer_name,backbone_segment,problem_temuan,action_taken,tanggal_open,created_at'])
            ->where('tiket_id', '!=', $excludeTiketId)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereBetween('latitude', [$lat - $latDelta, $lat + $latDelta])
            ->whereBetween('longitude', [$lng - $lngDelta, $lng + $lngDelta])
            ->whereHas('ticket', function ($q) {
                $q->where('status', '!=', 'CANCELLED');
            })
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $matches = collect();
        foreach ($candidates as $rp) {
            if (! $rp->ticket) {
                continue;
            }
            $dist = $this->haversineMeters($lat, $lng, (float) $rp->latitude, (float) $rp->longitude);
            if ($dist <= $radiusMeters) {
                $refDate = $rp->ticket->tanggal_open ?? $rp->ticket->created_at ?? $rp->created_at;
                $matches->push([
                    'repair_point_id' => $rp->id,
                    'nama_titik' => $rp->nama_titik ?: 'Titik Perbaikan',
                    'jenis_kerusakan' => $rp->jenis_kerusakan,
                    'latitude' => (float) $rp->latitude,
                    'longitude' => (float) $rp->longitude,
                    'distance_meters' => (int) round($dist),
                    'tiket_id' => $rp->ticket->id,
                    'no_tiket' => $rp->ticket->no_tiket,
                    'kategori_tiket' => $rp->ticket->kategori_tiket,
                    'target_label' => $rp->ticket->kategori_tiket === 'BACKBONE'
                        ? ($rp->ticket->backbone_segment ?: '-')
                        : ($rp->ticket->customer_name ?: '-'),
                    'problem_temuan' => $rp->ticket->problem_temuan,
                    'action_taken' => $rp->ticket->action_taken,
                    'tanggal' => $refDate ? $refDate->format('d M Y H:i') : '-',
                ]);
            }
        }

        return $matches
            ->sortBy('distance_meters')
            ->unique('tiket_id')
            ->take($limit)
            ->values();
    }

    /**
     * Find all nearby historical outages across all repair points of a given ticket.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findNearbyForTicket(Tiket $tiket, int $radiusMeters = self::DEFAULT_RADIUS_METERS): array
    {
        $all = collect();
        foreach ($tiket->repairPoints as $rp) {
            if ($rp->latitude === null || $rp->longitude === null) {
                continue;
            }
            $nearby = $this->findNearbyHistoricalPoints(
                (float) $rp->latitude,
                (float) $rp->longitude,
                (int) $tiket->id,
                $radiusMeters
            );
            foreach ($nearby as $match) {
                $match['current_point_name'] = $rp->nama_titik ?: 'Titik Perbaikan';
                $all->push($match);
            }
        }

        return $all
            ->sortBy('distance_meters')
            ->unique('tiket_id')
            ->take(10)
            ->values()
            ->all();
    }
}
