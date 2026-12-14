<?php

namespace App\Http\Controllers;

use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\Recommendation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PolicyDocumentController extends Controller
{
    public function getPages(Request $request, PolicyDocument $document): JsonResponse
    {
        abort_unless($document->isAccessibleBy($request->user()), 403);

        $pages = $document->pages()->orderBy('page_number')->get(['page_number', 'content']);

        return response()->json($pages);
    }

    /**
     * The recommendations, each with the priority actions of this document's assessment. The viewer needs
     * the assessment's own list, which can differ from one assessment to the next.
     */
    public function getRecommendations(Request $request, PolicyDocument $document): JsonResponse
    {
        abort_unless($document->isAccessibleBy($request->user()), 403);

        $priorityActions = $document->assessment
            ? $document->assessment->priorityActions()->ordered()->get()->groupBy('recommendation_id')
            : collect();

        return response()->json(
            Recommendation::all()->map(fn (Recommendation $recommendation) => [
                ...$recommendation->toArray(),
                'priority_actions' => ($priorityActions[$recommendation->id] ?? collect())->values(),
            ])
        );
    }

    public function getExtracts(Request $request, PolicyDocument $document): JsonResponse
    {
        abort_unless($document->isAccessibleBy($request->user()), 403);

        // Old documents have no language of their own: the assessment's language is used then.
        $language = $document->searchLanguage();

        $extracts = $document->extracts()
            ->with(['priorityActions.recommendation', 'searchTerms'])
            ->get()->map(function (Extract $extract) use ($language) {
                return [
                    'id' => $extract->id,
                    'policy_document_id' => $extract->policy_document_id,
                    'page_number' => $extract->page_number,
                    'end_page_number' => $extract->end_page_number,
                    'extract' => $extract->extract,
                    'start_offset' => $extract->start_offset,
                    'end_offset' => $extract->end_offset,
                    'color' => $extract->color,
                    'automatic' => $extract->automatic,
                    'verified' => $extract->verified,
                    'search_terms' => $extract->searchTerms
                        ->sortby('id')
                        ->map(function ($term) use ($language) {
                            return [
                                'id' => $term->id,
                                'phrase' => $term->getTranslation('phrase', $language, useFallbackLocale: false) ?? '',
                                'priority_action_id' => $term->priority_action_id,
                            ];
                        })
                        ->toArray(),
                    'search_terms_list' => $extract->searchTerms
                        ->sortby('id')
                        ->map(fn ($term) => $term->getTranslation('phrase', $language, useFallbackLocale: false) ?? '')
                        ->unique()
                        ->join(', ', ' and '),
                    // ids, in the order of the codes (4.9 before 4.10)
                    'priority_actions' => $extract->priorityActions
                        ->sortBy([['recommendation_id', 'asc'], ['number', 'asc']])
                        ->pluck('id')
                        ->values()
                        ->toArray(),
                    // [priority action id => score id or null]. Each priority action has its own score.
                    'priority_action_scores' => (object) $extract->priorityActionScores(),
                ];
            });

        return response()->json($extracts);
    }
}
