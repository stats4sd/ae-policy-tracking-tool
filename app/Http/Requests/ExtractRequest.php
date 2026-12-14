<?php

namespace App\Http\Requests;

use App\Models\PolicyDocument;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExtractRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $document = PolicyDocument::find($this->input('policy_document_id'));

        // A missing or unknown document is reported by the validation rules (422), not here.
        if (! $document) {
            return true;
        }

        return $document->isAccessibleBy($this->user());
    }

    /**
     * Reject a score for a priority action the extract is not linked to.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator) {
                $unknown = array_diff(
                    array_keys($this->input('priority_action_scores') ?? []),
                    $this->input('priority_actions') ?? [],
                );

                if ($unknown !== []) {
                    $validator->errors()->add('priority_action_scores', 'A score must belong to one of the extract\'s priority actions.');
                }
            },
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'policy_document_id' => 'required|integer|exists:policy_documents,id',
            'page_number' => 'required|integer|min:1',
            'end_page_number' => 'nullable|integer|gte:page_number',
            'extract' => 'required|string',
            'start_offset' => 'required|integer',
            'end_offset' => 'required|integer',
            'color' => 'required|string',
            'priority_actions' => 'nullable|array',
            // Only the priority actions of the document's own assessment.
            'priority_actions.*' => [
                'integer',
                Rule::exists('priority_actions', 'id')->where('assessment_id', PolicyDocument::find($this->input('policy_document_id'))?->assessment_id),
            ],
            // [priority action id => score id]. A score must belong to one of the extract's priority actions.
            'priority_action_scores' => 'nullable|array',
            'priority_action_scores.*' => 'nullable|integer|exists:scores,id',
            'verified' => 'boolean',
        ];
    }
}
