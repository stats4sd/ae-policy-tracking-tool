<?php

namespace App\Http\Controllers;

use App\Models\Recommendation;

class RecommendationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // The priority actions belong to an assessment: see PolicyDocumentController::getRecommendations.
        return Recommendation::all();
    }

    /**
     * Display the specified resource.
     */
    public function show(Recommendation $recommendation)
    {
        return $recommendation;
    }
}
