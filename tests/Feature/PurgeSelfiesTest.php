<?php

namespace Tests\Feature;

use App\Models\Attendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class PurgeSelfiesTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-11-25 10:00:00');
        $this->setUpWorkplace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function withPhotos(string $date, string $name): Attendance
    {
        Storage::disk('local')->put("attendance-selfies/{$name}-in.jpg", 'x');
        Storage::disk('local')->put("attendance-selfies/{$name}-out.jpg", 'x');

        return Attendance::create([
            'employee_id' => $this->makeEmployee()->id, 'attendance_date' => $date, 'status' => 'present',
            'check_in_photo' => "attendance-selfies/{$name}-in.jpg", 'check_out_photo' => "attendance-selfies/{$name}-out.jpg",
        ]);
    }

    public function test_old_photos_are_deleted_but_attendance_rows_and_recent_photos_stay(): void
    {
        $old = $this->withPhotos('2025-01-10', 'old');
        $recent = $this->withPhotos('2026-11-20', 'recent');

        $this->artisan('attendance:purge-selfies', ['--days' => 365])
            ->expectsOutputToContain('2 foto dihapus dari 1 catatan')
            ->assertSuccessful();

        Storage::disk('local')->assertMissing(['attendance-selfies/old-in.jpg', 'attendance-selfies/old-out.jpg']);
        Storage::disk('local')->assertExists(['attendance-selfies/recent-in.jpg', 'attendance-selfies/recent-out.jpg']);

        $this->assertNull($old->fresh()->check_in_photo);
        $this->assertNull($old->fresh()->check_out_photo);
        $this->assertSame('present', $old->fresh()->status->value);
        $this->assertNotNull($recent->fresh()->check_in_photo);
    }

    public function test_retention_uses_the_config_default_and_can_be_disabled(): void
    {
        $old = $this->withPhotos('2025-01-10', 'old');

        config(['attendance.selfie_retention_days' => 0]);
        $this->artisan('attendance:purge-selfies')->expectsOutputToContain('tidak dibatasi')->assertSuccessful();
        $this->assertNotNull($old->fresh()->check_in_photo);

        config(['attendance.selfie_retention_days' => 365]);
        $this->artisan('attendance:purge-selfies')->assertSuccessful();
        $this->assertNull($old->fresh()->check_in_photo);
    }
}
