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
     * Reject a score for a priority action the extract is not linked to, an end that is not after the start on a
     * single page, and an end page the document does not have.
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

                $page = $this->input('page_number');
                $endPage = $this->input('end_page_number');
                $start = $this->input('start_offset');
                $end = $this->input('end_offset');

                // Offsets are relative to their own page, so they can only be compared when the extract stays on one page.
                $crossesPages = is_numeric($page) && is_numeric($endPage) && (int) $endPage > (int) $page;
                if (! $crossesPages && is_numeric($start) && is_numeric($end) && (int) $end <= (int) $start) {
                    $validator->errors()->add('end_offset', 'On a single page the end offset must be greater than the start offset.');
                }

                // Documents that were never split into pages have none to check against.
                $document = PolicyDocument::find($this->input('policy_document_id'));
                $lastPage = $document?->pages()->max('page_number');
                if ($lastPage !== null && is_numeric($endPage) && (int) $endPage > (int) $lastPage) {
                    $validator->errors()->add('end_page_number', "The document has {$lastPage} pages.");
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
            'start_offset' => 'required|integer|min:0',
            'end_offset' => 'required|integer|min:0',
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
