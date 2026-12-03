<?php

namespace App\Services;

use App\Models\AttendanceLocation;
use App\Models\Employee;

class GeofenceService
{
    private const EARTH_RADIUS_M = 6371000;

    /**
     * Jarak dua titik koordinat (rumus Haversine), dalam meter.
     */
    public function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_M * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Lokasi paling "cocok" di antara lokasi aktif milik karyawan: yang selisih
     * jarak terhadap radiusnya paling kecil. Null jika karyawan tidak punya lokasi.
     *
     * @return array{location: AttendanceLocation, distance: int, within: bool}|null
     */
    public function check(Employee $employee, float $lat, float $lng): ?array
    {
        $best = null;

        foreach ($employee->locations()->where('is_active', true)->get() as $location) {
            $distance = $this->distanceMeters($lat, $lng, (float) $location->latitude, (float) $location->longitude);
            $margin = $distance - $location->radius_m;

            if ($best === null || $margin < $best['margin']) {
                $best = ['location' => $location, 'distance' => $distance, 'margin' => $margin];
            }
        }

        if ($best === null) {
            return null;
        }

        return [
            'location' => $best['location'],
            'distance' => (int) round($best['distance']),
            'within' => $best['margin'] <= 0,
        ];
    }
}
