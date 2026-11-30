<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;

class StoreOpportunityActivityRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Opportunité facultative : une relance peut viser la société seule
            'opportunities_id' => 'nullable|required_without:companies_id|integer|exists:opportunities,id',
            'companies_id' => 'nullable|required_without:opportunities_id|integer|exists:companies,id',
            'user_id' => 'nullable|integer|exists:users,id',
            'label' => 'required|string|max:255',
            'type' => 'required|integer|in:1,2,3,4,5',
            'priority' => 'required|integer|in:1,2,3,4',
            'due_date' => 'nullable|date',
            'comment' => 'nullable|string',
        ];
    }

    public function after(): array
    {
        return [new OpportunityOfCompany];
    }
}
