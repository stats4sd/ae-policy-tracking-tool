<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExtractRequest;
use App\Http\Resources\ExtractResource;
use App\Models\Extract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExtractController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ExtractRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $extract = Extract::create($validated);

        $priorityActions = $request->input('priority_actions', []);
        if (! empty($priorityActions)) {
            $extract->priorityActions()->attach($priorityActions);
        }

        return response()->json(new ExtractResource($extract->load(ExtractResource::RELATIONS)), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Extract $extract)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Extract $extract): JsonResponse
    {
        abort_unless($extract->isAccessibleBy($request->user()), 403);

        // check priority actions exist
        $validated = $request->validate([
            'verified' => 'boolean',
            'priority_actions' => 'array',
            'priority_actions.*' => 'exists:priority_actions,id',
            'score_id' => 'nullable|exists:scores,id',
        ]);

        if (isset($validated['verified'])) {
            $extract->verified = $validated['verified'];
        }

        if (isset($validated['score_id'])) {
            $extract->score_id = $validated['score_id'];
        }

        $extract->save();

        // Only touch the priority actions when the request includes them. An empty array clears them.
        if (array_key_exists('priority_actions', $validated)) {
            $extract->priorityActions()->sync($validated['priority_actions']);
        }

        return response()->json(new ExtractResource($extract->load(ExtractResource::RELATIONS)), 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Extract $extract)
    {
        abort_unless($extract->isAccessibleBy($request->user()), 403);

        $extract->delete();

        return response()->json(null, 204);
    }
}
