<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Auto-mapping of source codes to priority actions (spec 6.3)
    |--------------------------------------------------------------------------
    |
    | A code name is compared with the names of the default priority actions and gets a similarity from 0 to 1
    | (App\Imports\Mapping\NameMatcher). Every row is confirmed by a person anyway, so these only decide how a row is
    | shown and what is pre-filled.
    |
    | same_number_threshold: the code's number equals a default action's code. With the number agreeing, a looser name
    |   match is enough for the row to be shown as matched (green).
    | suggest_threshold: the number differs or is missing. The name has to be closer before the default action is
    |   suggested (amber, link pre-filled). Below it the row is shown as a new action with no link.
    |
    */
    'mapping' => [
        'same_number_threshold' => (float) env('IMPORT_MAPPING_SAME_NUMBER_THRESHOLD', 0.45),
        'suggest_threshold' => (float) env('IMPORT_MAPPING_SUGGEST_THRESHOLD', 0.6),
    ],

];
