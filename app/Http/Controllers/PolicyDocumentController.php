<?php

namespace App\Http\Controllers;

use App\Http\Resources\ExtractResource;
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

        $extracts = $document->extracts()
            ->with(['priorityActions', 'searchTerms', 'policyDocument'])
            ->get();

        return response()->json(ExtractResource::collection($extracts));
    }
}
