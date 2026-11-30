<?php

namespace App\Http\Requests\Workflow;

use App\Models\Workflow\Opportunities;
use Illuminate\Validation\Validator;

/**
 * Activité / événement commercial saisi avec une société ET une opportunité :
 * l'opportunité doit être celle de cette société.
 */
class OpportunityOfCompany
{
    public function __invoke(Validator $validator): void
    {
        $data = $validator->getData();
        $opportunityId = $data['opportunities_id'] ?? null;
        $companyId     = $data['companies_id'] ?? null;

        if (! $opportunityId || ! $companyId || $validator->errors()->isNotEmpty()) {
            return;
        }

        $owner = Opportunities::whereKey($opportunityId)->value('companies_id');
        if ((int) $owner !== (int) $companyId) {
            $validator->errors()->add('opportunities_id', __('commercial_activities.opportunity_of_other_company'));
        }
    }
}
