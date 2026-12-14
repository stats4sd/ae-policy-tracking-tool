<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExtractRequest;
use App\Models\Extract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

        $extract = Extract::create(Arr::except($validated, ['priority_actions', 'priority_action_scores']));

        $extract->syncPriorityActions(
            $validated['priority_actions'] ?? [],
            $validated['priority_action_scores'] ?? [],
        );

        return response()->json($extract, 201);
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
            // Only the priority actions of the extract's own assessment.
            'priority_actions.*' => [
                'integer',
                Rule::exists('priority_actions', 'id')->where('assessment_id', $extract->policyDocument?->assessment_id),
            ],
            'priority_action_scores' => 'array',
            'priority_action_scores.*' => 'nullable|integer|exists:scores,id',
        ]);

        // A score must belong to one of the extract's priority actions. Without a new list of
        // priority actions, the extract's current ones apply.
        $priorityActionIds = $validated['priority_actions'] ?? $extract->priorityActions()->pluck('priority_actions.id')->all();
        if (array_diff(array_keys($validated['priority_action_scores'] ?? []), $priorityActionIds) !== []) {
            throw ValidationException::withMessages([
                'priority_action_scores' => 'A score must belong to one of the extract\'s priority actions.',
            ]);
        }

        if (isset($validated['verified'])) {
            $extract->verified = $validated['verified'];
        }

        $extract->save();

        // Only touch the priority actions and scores when the request includes them. An empty array
        // clears the priority actions. Without a scores list, existing scores are kept.
        if (array_key_exists('priority_actions', $validated)) {
            $extract->syncPriorityActions($validated['priority_actions'], $validated['priority_action_scores'] ?? null);
        } elseif (array_key_exists('priority_action_scores', $validated)) {
            $extract->syncPriorityActions($priorityActionIds, $validated['priority_action_scores']);
        }

        return response()->json($extract, 200);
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
