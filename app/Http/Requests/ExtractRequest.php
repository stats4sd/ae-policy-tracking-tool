<?php

namespace App\Http\Requests;

use App\Models\PolicyDocument;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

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
            'score_id' => 'nullable|integer|exists:scores,id',
            'verified' => 'boolean',
        ];
    }
}
