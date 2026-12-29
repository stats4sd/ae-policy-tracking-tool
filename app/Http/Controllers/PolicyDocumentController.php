<?php

namespace App\Http\Controllers;

use App\Http\Resources\ExtractResource;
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
            ->with(['priorityActions', 'searchTerms', 'score', 'policyDocument'])
            ->get();

        return response()->json(ExtractResource::collection($extracts));
    }
}
