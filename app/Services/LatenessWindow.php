<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * When a lateness request may still be filed.
 *
 * Up to the moment lateness starts counting at the person's own site: the
 * start of work plus that site's grace minutes, the same line the clock-in
 * uses to mark somebody late. A site resuming at 8:00 with 30 minutes' grace
 * takes requests until 8:30; from 8:31 the arrival is late and the day stands
 * as unexplained lateness for the attendance report to pick up.
 */
class LatenessWindow
{
    /**
     * The last minute filing is open for that person on that day, or null
     * where their site's hours are unknown. A person with no location has no
     * resumption time to go by, and refusing them on a deadline nobody can
     * name would be worse than letting the request through.
     */
    public function closesAt(User $user, CarbonInterface $date): ?CarbonInterface
    {
        $location = $user->loadMissing('location')->location;

        if ($location === null) {
            return null;
        }

        return $location->latenessCutoffFor($date);
    }

    /**
     * Whether filing is still open for that person on that day. Read on the
     * minute, as the clock-in is: 8:30 and 8:30:59 are both still 8:30, which
     * is not yet late.
     */
    public function isOpen(User $user, CarbonInterface $date, ?CarbonInterface $now = null): bool
    {
        $closes = $this->closesAt($user, $date);

        if ($closes === null) {
            return true;
        }

        return ($now ?? Carbon::now())->copy()->startOfMinute()->lessThanOrEqualTo($closes);
    }
}
