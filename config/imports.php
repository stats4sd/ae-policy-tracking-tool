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

    /*
    |--------------------------------------------------------------------------
    | Browser upload of a project file (spec 6.1)
    |--------------------------------------------------------------------------
    |
    | The file is sent in pieces of chunk_size bytes, one request each, and put together on the server. Project files
    | are large (the Kenya one is 420 MB), so an ordinary form upload does not work. Keep chunk_size under the smallest
    | request body limit on the way (nginx allows 1 MB unless it is changed), and under PHP's post_max_size.
    |
    */
    'upload' => [
        // Where uploaded project files and unfinished pieces are kept. Tests point it at a temporary folder.
        'storage_path' => env('IMPORT_STORAGE_PATH', storage_path('app')),
        'chunk_size' => (int) env('IMPORT_UPLOAD_CHUNK_SIZE', 1_000_000),
        'max_size' => (int) env('IMPORT_UPLOAD_MAX_SIZE', 2_000_000_000),
        'formats' => ['atlasti' => 'atlasti'],
        // Unfinished uploads older than this many hours are deleted by import:prune-uploads.
        'stale_after_hours' => 24,
    ],

];
