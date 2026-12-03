<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateBankDetailsRequest;
use App\Support\ProfileFieldLabels;
use App\Support\ProfileSubject;
use Illuminate\Http\RedirectResponse;

class BankDetailsController extends Controller
{
    /**
     * Bank, pension and tax details all sit on the same profile row, so the
     * whole Bank Account tab saves in one go.
     */
    public function update(UpdateBankDetailsRequest $request): RedirectResponse
    {
        $user = ProfileSubject::of($request);

        $profile = $user->profile()->firstOrNew()->fill($request->details());
        $changed = ProfileController::changedFields($profile);
        $profile->save();

        $user->stampProfileCompletion();

        ProfileSubject::tellStaff($request, ProfileFieldLabels::for($changed));

        return back()->with('toast', [
            'type' => 'success',
            'message' => ProfileSubject::whose($request).' bank details have been saved.',
        ]);
    }
}
