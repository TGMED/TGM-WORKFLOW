<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\ProfileEditedByAdmin;
use Illuminate\Http\Request;

/**
 * Whose HR record a profile request is about.
 *
 * The profile pages are reached two ways: by somebody keeping their own record
 * at /profile, and by a super admin keeping a member of staff's at
 * /admin/staff/{staff}/profile. The forms and controllers are the same for
 * both; the only difference is whose record is written. On the admin routes
 * ResolveProfileSubject has already looked that person up and left them on the
 * request; everywhere else it is the person signed in.
 */
class ProfileSubject
{
    public const ATTRIBUTE = 'profile_subject';

    public static function of(Request $request): User
    {
        return $request->attributes->get(self::ATTRIBUTE) ?? $request->user();
    }

    /**
     * True when a super admin is keeping somebody else's record.
     */
    public static function isAdminEdit(Request $request): bool
    {
        return $request->attributes->has(self::ATTRIBUTE);
    }

    /**
     * "Your" for somebody keeping their own record, "Ada Obi's" for an admin
     * keeping somebody else's, for the toasts.
     */
    public static function whose(Request $request): string
    {
        return self::isAdminEdit($request) ? self::of($request)->name."'s" : 'Your';
    }

    /**
     * Email the member of staff what a super admin has just changed on their
     * record. Nothing is sent when they are keeping their own record, when an
     * admin has their own record open, or when the save changed nothing.
     *
     * @param  array<int, string>  $changes  one line per thing changed
     */
    public static function tellStaff(Request $request, array $changes): void
    {
        $staff = self::of($request);

        if (! self::isAdminEdit($request) || $changes === [] || $staff->is($request->user())) {
            return;
        }

        $staff->notify(new ProfileEditedByAdmin($changes, $request->user()->name));
    }
}
