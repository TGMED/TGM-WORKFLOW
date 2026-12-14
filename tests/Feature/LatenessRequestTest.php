<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Models\Attendance;
use App\Models\LatenessRequest;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LatenessRequestTest extends TestCase
{
    use RefreshDatabase;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->location = Location::factory()->create();

        // Every one of these posts has to happen before filing closes. The
        // site resumes at 9am Lagos with 10 minutes' grace, so filing is open
        // until 9:10, and seven o'clock is well inside it.
        Carbon::setTestNow(Carbon::parse('07:00', 'Africa/Lagos'));
    }

    private function staff(): User
    {
        return User::factory()->create(['location_id' => $this->location->id]);
    }

    private function lateDay(User $staff, Carbon $date, int $minutes = 25): Attendance
    {
        return Attendance::query()->create([
            'user_id' => $staff->id,
            'location_id' => $this->location->id,
            'work_date' => $date,
            'clocked_in_at' => $date->copy()->setTime(9, $minutes),
            'status' => AttendanceStatus::Late,
            'late_minutes' => $minutes,
        ]);
    }

    public function test_staff_can_explain_todays_late_arrival(): void
    {
        $staff = $this->staff();
        $today = Carbon::now()->startOfDay();
        $attendance = $this->lateDay($staff, $today, 42);

        $this->actingAs($staff)
            ->post('/lateness', [
                'work_date' => $today->toDateString(),
                'reason' => 'Third Mainland Bridge was shut for repairs.',
            ])
            ->assertSessionHasNoErrors();

        $late = LatenessRequest::query()->firstOrFail();

        $this->assertSame($staff->id, $late->user_id);
        $this->assertSame($attendance->id, $late->attendance_id);
        $this->assertSame(RequestStatus::Pending, $late->status);
    }

    public function test_the_minutes_come_from_the_clock_in_not_the_form(): void
    {
        $staff = $this->staff();
        $today = Carbon::now()->startOfDay();
        $this->lateDay($staff, $today, 42);

        $this->actingAs($staff)->post('/lateness', [
            'work_date' => $today->toDateString(),
            'reason' => 'Traffic on the expressway held everyone up.',
            'minutes_late' => 2,
        ]);

        $this->assertSame(42, LatenessRequest::query()->firstOrFail()->minutes_late);
    }

    public function test_a_day_cannot_be_explained_twice(): void
    {
        $staff = $this->staff();
        $today = Carbon::now()->startOfDay();

        LatenessRequest::factory()->create([
            'user_id' => $staff->id,
            'work_date' => $today,
        ]);

        $this->actingAs($staff)
            ->post('/lateness', [
                'work_date' => $today->toDateString(),
                'reason' => 'Another go at the same morning entirely.',
            ])
            ->assertSessionHasErrors('work_date');

        $this->assertSame(1, LatenessRequest::query()->count());
    }

    public function test_a_future_day_cannot_be_explained(): void
    {
        $this->actingAs($this->staff())
            ->post('/lateness', [
                'work_date' => Carbon::now()->addDays(2)->toDateString(),
                'reason' => 'I expect to be late on Thursday morning.',
            ])
            ->assertSessionHasErrors('work_date');
    }

    public function test_a_reason_is_required(): void
    {
        $this->actingAs($this->staff())
            ->post('/lateness', [
                'work_date' => Carbon::now()->toDateString(),
                'reason' => 'traffic',
            ])
            ->assertSessionHasErrors('reason');
    }

    public function test_todays_late_arrival_is_offered_but_older_days_are_not(): void
    {
        $staff = $this->staff();
        $this->lateDay($staff, Carbon::now()->startOfDay(), 15);
        // Yesterday is out of reach now, so it is not offered either.
        $this->lateDay($staff, Carbon::now()->subDay()->startOfDay(), 20);

        $this->actingAs($staff)
            ->get('/lateness')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Lateness')
                ->where('today', Carbon::now()->toDateString())
                ->where('explained_today', false)
                ->has('unexplained', 1)
                ->where('unexplained.0.late_minutes', 15));
    }

    public function test_a_past_day_can_no_longer_be_explained(): void
    {
        $staff = $this->staff();
        $yesterday = Carbon::now()->subDay()->startOfDay();
        $this->lateDay($staff, $yesterday, 30);

        $this->actingAs($staff)
            ->post('/lateness', [
                'work_date' => $yesterday->toDateString(),
                'reason' => 'The bridge was closed for repairs all morning.',
            ])
            ->assertSessionHasErrors('work_date');

        $this->assertSame(0, LatenessRequest::query()->count());
    }

    public function test_the_page_knows_when_today_is_already_explained(): void
    {
        $staff = $this->staff();

        LatenessRequest::factory()->create([
            'user_id' => $staff->id,
            'work_date' => Carbon::now()->startOfDay(),
        ]);

        $this->actingAs($staff)
            ->get('/lateness')
            ->assertInertia(fn ($page) => $page
                ->where('explained_today', true)
                ->has('unexplained', 0));
    }

    public function test_lateness_cannot_be_raised_once_filing_has_closed(): void
    {
        $staff = $this->staff();
        $today = Carbon::now()->startOfDay();

        // 9:11 at the site: work starts at nine with ten minutes' grace, so
        // lateness is counting and filing has closed.
        Carbon::setTestNow(Carbon::parse('09:11', 'Africa/Lagos'));

        $this->actingAs($staff)
            ->post('/lateness', [
                'work_date' => $today->toDateString(),
                'reason' => 'The bridge was closed and traffic is at a standstill.',
            ])
            ->assertSessionHasErrors('work_date');

        $this->assertSame(0, LatenessRequest::query()->count());
    }

    public function test_filing_stays_open_until_lateness_starts_counting(): void
    {
        // Resumption at 8:00 with 30 minutes' grace: late from 8:31.
        $this->location->update(['work_starts_at' => '08:00', 'grace_minutes' => 30]);

        // Past the start of work, still in grace, to the last second of 8:30.
        Carbon::setTestNow(Carbon::parse('08:30:59', 'Africa/Lagos'));

        $this->actingAs($this->staff())
            ->post('/lateness', [
                'work_date' => Carbon::now()->startOfDay()->toDateString(),
                'reason' => 'The bridge was closed and traffic is at a standstill.',
            ])
            ->assertSessionHasNoErrors();

        // 8:31 is late, and the form has shut.
        Carbon::setTestNow(Carbon::parse('08:31', 'Africa/Lagos'));

        $this->actingAs($this->staff())
            ->post('/lateness', [
                'work_date' => Carbon::now()->startOfDay()->toDateString(),
                'reason' => 'The bridge was closed and traffic is at a standstill.',
            ])
            ->assertSessionHasErrors(['work_date' => 'Lateness has to be raised before it starts counting. Filing was open until 8:30am today.']);

        $this->assertSame(1, LatenessRequest::query()->count());
    }

    public function test_somebody_with_no_site_is_not_held_to_a_deadline(): void
    {
        // No location means no resumption time to count back from, so the
        // form stays open rather than refusing on a deadline nobody can name.
        $staff = User::factory()->create(['location_id' => null]);

        Carbon::setTestNow(Carbon::parse('11:00', 'Africa/Lagos'));

        $this->actingAs($staff)
            ->post('/lateness', [
                'work_date' => Carbon::now()->startOfDay()->toDateString(),
                'reason' => 'Held up at the clinic with a sick child this morning.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, LatenessRequest::query()->count());
    }

    public function test_the_page_says_when_filing_closes(): void
    {
        $this->actingAs($this->staff())
            ->get('/lateness')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('window.open', true)
                ->where('window.closes_at_label', '9:10am'));
    }

    public function test_the_page_knows_when_filing_has_closed(): void
    {
        $staff = $this->staff();

        Carbon::setTestNow(Carbon::parse('09:11', 'Africa/Lagos'));

        $this->actingAs($staff)
            ->get('/lateness')
            ->assertInertia(fn ($page) => $page->where('window.open', false));
    }

    public function test_staff_can_withdraw_a_pending_explanation(): void
    {
        $staff = $this->staff();
        $late = LatenessRequest::factory()->create(['user_id' => $staff->id]);

        $this->actingAs($staff)->delete("/lateness/{$late->id}");

        $this->assertSame(RequestStatus::Cancelled, $late->refresh()->status);
    }

    public function test_staff_cannot_withdraw_someone_elses_explanation(): void
    {
        $late = LatenessRequest::factory()->create();

        $this->actingAs($this->staff())
            ->delete("/lateness/{$late->id}")
            ->assertForbidden();
    }
}
