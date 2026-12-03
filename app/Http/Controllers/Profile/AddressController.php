<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEmployeeAddressRequest;
use App\Models\EmployeeAddress;
use App\Support\ProfileFieldLabels;
use App\Support\ProfileSubject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    public function store(StoreEmployeeAddressRequest $request): RedirectResponse
    {
        $user = ProfileSubject::of($request);

        $address = $user->addresses()->create($request->validated());

        $user->stampProfileCompletion();

        ProfileSubject::tellStaff($request, ["{$address->label} address added"]);

        return $this->done('Address added.');
    }

    public function update(StoreEmployeeAddressRequest $request, EmployeeAddress $address): RedirectResponse
    {
        $this->authorise($request, $address);

        $address->fill($request->validated());
        $changed = ProfileFieldLabels::for(array_keys($address->getDirty()));
        $address->save();

        if ($changed !== []) {
            ProfileSubject::tellStaff($request, ["{$address->label} address updated (".implode(', ', $changed).')']);
        }

        return $this->done('Address updated.');
    }

    public function destroy(Request $request, EmployeeAddress $address): RedirectResponse
    {
        $this->authorise($request, $address);

        $address->delete();

        ProfileSubject::tellStaff($request, ["{$address->label} address removed"]);

        return $this->done('Address removed.');
    }

    /**
     * Route model binding will hand over anyone's address, so check it belongs
     * to the record being kept.
     */
    protected function authorise(Request $request, EmployeeAddress $address): void
    {
        abort_unless($address->user_id === ProfileSubject::of($request)->id, 403);
    }

    protected function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
