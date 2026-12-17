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
            ...self::priorityActionRules(PolicyDocument::find($this->input('policy_document_id'))?->assessment_id),
            'verified' => 'boolean',
        ];
    }

    /**
     * Rules for the priority actions of an extract: a list of priority actions, each with its own score.
     * Shared with the update request. Only the priority actions of the extract's own assessment are allowed.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function priorityActionRules(?int $assessmentId): array
    {
        return [
            'priority_actions' => 'nullable|array',
            'priority_actions.*.priority_action_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('priority_actions', 'id')->where('assessment_id', $assessmentId),
            ],
            'priority_actions.*.score_id' => 'nullable|integer|exists:scores,id',
        ];
    }
}
