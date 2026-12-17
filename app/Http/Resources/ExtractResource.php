<?php

namespace App\Http\Resources;

use App\Models\Extract;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The JSON shape of an extract, used wherever the reader receives one
 * (loading a document, creating and updating an extract).
 *
 * @mixin Extract
 */
class ExtractResource extends JsonResource
{
    /** Relations the resource reads. Load them before building it. */
    public const RELATIONS = ['priorityActions.recommendation', 'searchTerms', 'policyDocument'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $languageId = $this->policyDocument->language_id;
        $terms = $this->searchTerms->sortBy('id');

        return [
            'id' => $this->id,
            'policy_document_id' => $this->policy_document_id,
            'page_number' => $this->page_number,
            'end_page_number' => $this->end_page_number,
            'extract' => $this->extract,
            'start_offset' => $this->start_offset,
            'end_offset' => $this->end_offset,
            'color' => $this->color,
            'automatic' => $this->automatic,
            'verified' => $this->verified,
            'search_terms' => $terms
                ->map(fn ($term) => [
                    'id' => $term->id,
                    'phrase' => $term->getTranslation('phrase', $languageId, useFallbackLocale: false) ?? '',
                    'priority_action_id' => $term->priority_action_id,
                ])
                ->values(),
            'search_terms_list' => $terms
                ->map(fn ($term) => $term->getTranslation('phrase', $languageId, useFallbackLocale: false) ?? '')
                ->unique()
                ->join(', ', ' and '),
            // each priority action with its own score, in the order of the codes (4.9 before 4.10)
            'priority_actions' => $this->priorityActions
                ->sortBy([['recommendation_id', 'asc'], ['number', 'asc']])
                ->map(fn ($action) => [
                    'priority_action_id' => $action->id,
                    'score_id' => $action->pivot->score_id,
                ])
                ->values(),
        ];
    }
}
