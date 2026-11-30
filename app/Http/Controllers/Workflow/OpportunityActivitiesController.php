<?php

namespace App\Http\Controllers\Workflow;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\Workflow\OpportunitiesActivitiesLogs;
use App\Http\Requests\Workflow\StoreOpportunityActivityRequest;
use App\Http\Requests\Workflow\UpdateOpportunityActivityRequest;

/**
 * Activités commerciales (appels, e-mails, relances), saisies depuis l'opportunité ou
 * depuis la fiche société (opportunité alors facultative).
 */
class OpportunityActivitiesController extends Controller
{
    /**
     * @param \App\Http\Requests\Workflow\StoreOpportunityActivityRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(StoreOpportunityActivityRequest $request)
    {
        $Activity = OpportunitiesActivitiesLogs::create($request->validated());
        return $this->redirectFor($request, $Activity)->with('success', 'Successfully created activity.');
    }

    /**
     * @param \App\Http\Requests\Workflow\UpdateOpportunityActivityRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(UpdateOpportunityActivityRequest $request)
    {
        $Activity = OpportunitiesActivitiesLogs::findOrFail($request->id);
        $Activity->update($request->validated());

        return $this->redirectFor($request, $Activity)->with('success', 'Successfully updated activity.');
    }

    /** Retour à la fiche d'où vient la saisie : société si demandé ou sans opportunité, sinon opportunité. */
    public static function redirectFor(Request $request, $line)
    {
        if (($request->input('return_to') === 'company' || ! $line->opportunities_id) && $line->companies_id) {
            return redirect()->to(route('companies.show', ['id' => $line->companies_id]) . '#Activities');
        }

        return redirect()->route('opportunities.show', ['id' => $line->opportunities_id]);
    }
}
