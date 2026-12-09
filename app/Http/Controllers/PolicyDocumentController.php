<?php

namespace App\Http\Controllers;

use App\Models\Extract;
use App\Models\PolicyDocument;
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

    public function getExtracts(Request $request, PolicyDocument $document): JsonResponse
    {
        abort_unless($document->isAccessibleBy($request->user()), 403);

        $extracts = $document->extracts()
            ->with(['priorityActions.recommendation', 'searchTerms'])
            ->get()->map(function (Extract $extract) {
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
                        ->map(function ($term) use ($extract) {
                            return [
                                'id' => $term->id,
                                'phrase' => $term->getTranslation('phrase', $extract->policyDocument->language_id, useFallbackLocale: false) ?? '',
                                'priority_action_id' => $term->priority_action_id,
                            ];
                        })
                        ->toArray(),
                    'search_terms_list' => $extract->searchTerms
                        ->sortby('id')
                        ->map(fn ($term) => $term->getTranslation('phrase', $extract->policyDocument->language_id, useFallbackLocale: false) ?? '')
                        ->unique()
                        ->join(', ', ' and '),
                    'priority_actions' => $extract->priorityActions
                        ->sortby('id')
                        ->pluck('id')
                        ->toArray(),
                    // [priority action id => score id or null]. Each priority action has its own score.
                    'priority_action_scores' => (object) $extract->priorityActionScores(),
                ];
            });

        return response()->json($extracts);
    }
}
