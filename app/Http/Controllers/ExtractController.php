<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExtractRequest;
use App\Http\Resources\ExtractResource;
use App\Models\Extract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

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

        $extract = Extract::create(Arr::except($validated, ['priority_actions']));

        $extract->syncPriorityActions($validated['priority_actions'] ?? []);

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

        $validated = $request->validate([
            'verified' => 'boolean',
            ...ExtractRequest::priorityActionRules($extract->policyDocument?->assessment_id),
        ]);

        if (isset($validated['verified'])) {
            $extract->verified = $validated['verified'];
        }

        $extract->save();

        // Only touch the priority actions when the request includes them. An empty array clears them.
        if (array_key_exists('priority_actions', $validated)) {
            $extract->syncPriorityActions($validated['priority_actions'] ?? []);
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
