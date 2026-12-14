<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cleans up two kinds of old data. Both are safe to run again: rows that are already right are not touched.
 *
 * 1. Language codes written in upper case ("EN"). Translations are stored under lower case keys ("en"), so the
 *    upper case code never found them. The codes are changed to lower case, on assessments and policy documents.
 * 2. Search terms saved as plain text ("local context") before terms became translatable. The Edit form could not
 *    read them and showed empty fields. Each is wrapped as {"<assessment language>": "<text>"}.
 *
 * MySQL compares text without regard to case, so changed rows are found in PHP, not with a WHERE on the code.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['assessments', 'policy_documents'] as $table) {
            DB::table($table)->whereNotNull('language_id')->select('id', 'language_id')->orderBy('id')
                ->each(function ($row) use ($table) {
                    $lower = strtolower($row->language_id);

                    if ($row->language_id !== $lower) {
                        DB::table($table)->where('id', $row->id)->update(['language_id' => $lower]);
                    }
                });
        }

        DB::table('search_terms')
            ->join('assessments', 'assessments.id', '=', 'search_terms.assessment_id')
            ->select('search_terms.id', 'search_terms.phrase', 'assessments.language_id')
            ->orderBy('search_terms.id')
            ->each(function ($row) {
                if ($this->isTranslations($row->phrase)) {
                    return;
                }

                DB::table('search_terms')->where('id', $row->id)->update([
                    'phrase' => json_encode([strtolower($row->language_id ?: 'en') => $row->phrase], JSON_UNESCAPED_UNICODE),
                ]);
            });
    }

    /** Not reversible: which rows were plain text is not recorded. The result is still valid for the app. */
    public function down(): void {}

    /** A search term phrase is stored as a JSON object of translations. Anything else is plain text. */
    private function isTranslations(?string $phrase): bool
    {
        if ($phrase === null || $phrase === '') {
            return true;
        }

        return str_starts_with(ltrim($phrase), '{') && is_array(json_decode($phrase, true));
    }
};
