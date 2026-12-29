<?php

namespace App\Http\Controllers;

use App\Models\Score;
use Illuminate\Database\Eloquent\Collection;

class ScoreController extends Controller
{
    /** The scoring scale, for the score lists of the document viewer. */
    public function index(): Collection
    {
        return Score::select('id', 'name', 'score', 'group', 'description')->get();
    }
}
