<?php

namespace Tests\Feature;

use App\Models\AttendanceLocation;
use App\Services\GeofenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class GeofenceServiceTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkplace();
    }

    public function test_haversine_distance(): void
    {
        $service = new GeofenceService();

        $this->assertEqualsWithDelta(0, $service->distanceMeters(-6.2, 106.8, -6.2, 106.8), 0.001);
        // 1 derajat lintang ~ 111,19 km
        $this->assertEqualsWithDelta(111195, $service->distanceMeters(0, 0, 1, 0), 100);
        // Jakarta - Bandung ~ 116 km
        $this->assertEqualsWithDelta(116000, $service->distanceMeters(-6.2088, 106.8456, -6.9175, 107.6191), 3000);
    }

    public function test_inside_and_outside_radius(): void
    {
        $employee = $this->makeEmployee();
        $service = new GeofenceService();

        [$lat, $lng] = $this->atOffice();
        $inside = $service->check($employee, $lat, $lng);
        $this->assertTrue($inside['within']);
        $this->assertSame(0, $inside['distance']);

        // ~55 m ke utara masih di dalam radius 100 m
        $near = $service->check($employee, $lat + 0.0005, $lng);
        $this->assertTrue($near['within']);
        $this->assertEqualsWithDelta(55, $near['distance'], 2);

        [$farLat, $farLng] = $this->farAway();
        $this->assertFalse($service->check($employee, $farLat, $farLng)['within']);
    }

    public function test_employee_without_active_location_gets_null(): void
    {
        $service = new GeofenceService();
        [$lat, $lng] = $this->atOffice();

        $this->assertNull($service->check($this->makeEmployee(withLocation: false), $lat, $lng));

        $employee = $this->makeEmployee();
        $this->office->update(['is_active' => false]);
        $this->assertNull($service->check($employee, $lat, $lng));
    }

    public function test_picks_the_location_with_the_best_margin(): void
    {
        $employee = $this->makeEmployee();
        $branch = AttendanceLocation::create(['name' => 'Cabang', 'latitude' => -6.1800000, 'longitude' => 106.8271528, 'radius_m' => 1000]);
        $employee->locations()->attach($branch->id);

        // ~500 m dari kantor (di luar radius 100) tetapi di dalam radius cabang 1000 m
        $result = (new GeofenceService())->check($employee, -6.1800000 + 0.0001, 106.8271528);

        $this->assertTrue($result['within']);
        $this->assertSame($branch->id, $result['location']->id);
    }
}
