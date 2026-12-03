<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ProfileSubject;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the admin copy of the profile routes: turns the {staff} on the address
 * into the member of staff whose record is being kept, and takes it off the
 * route.
 *
 * Taking it off matters. The profile controllers are shared with /profile,
 * which has no {staff}, and Laravel hands route parameters to a controller in
 * order, so a leftover {staff} would land where the relation or address goes.
 */
class ResolveProfileSubject
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->route('staff');

        $request->attributes->set(
            ProfileSubject::ATTRIBUTE,
            $staff instanceof User ? $staff : User::query()->findOrFail($staff),
        );

        $request->route()->forgetParameter('staff');

        return $next($request);
    }
}
