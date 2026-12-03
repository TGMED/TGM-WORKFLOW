<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEmployeeRelationRequest;
use App\Models\EmployeeRelation;
use App\Support\ProfileFieldLabels;
use App\Support\ProfileSubject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Family tab: next of kin, dependants and family members. One controller
 * for all three, since the only thing that differs is the kind.
 */
class RelationController extends Controller
{
    public function store(StoreEmployeeRelationRequest $request): RedirectResponse
    {
        $user = ProfileSubject::of($request);

        $relation = $user->relations()->create($request->validated());

        $user->stampProfileCompletion();

        ProfileSubject::tellStaff($request, ["{$relation->kind->label()} added: {$relation->name}"]);

        return $this->done("{$relation->kind->label()} added.");
    }

    public function update(StoreEmployeeRelationRequest $request, EmployeeRelation $relation): RedirectResponse
    {
        $this->authorise($request, $relation);

        $relation->fill($request->validated());
        $changed = ProfileFieldLabels::for(array_keys($relation->getDirty()));
        $relation->save();

        if ($changed !== []) {
            ProfileSubject::tellStaff($request, [
                "{$relation->kind->label()} updated: {$relation->name} (".implode(', ', $changed).')',
            ]);
        }

        return $this->done("{$relation->kind->label()} updated.");
    }

    public function destroy(Request $request, EmployeeRelation $relation): RedirectResponse
    {
        $this->authorise($request, $relation);

        $label = $relation->kind->label();
        $relation->delete();

        ProfileSubject::tellStaff($request, ["{$label} removed: {$relation->name}"]);

        return $this->done("{$label} removed.");
    }

    /**
     * These are personal records, so only the record they belong to may be
     * changed through them: the person's own, or the one a super admin has
     * open. Route model binding will happily hand over anyone else's.
     */
    protected function authorise(Request $request, EmployeeRelation $relation): void
    {
        abort_unless($relation->user_id === ProfileSubject::of($request)->id, 403);
    }

    protected function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
