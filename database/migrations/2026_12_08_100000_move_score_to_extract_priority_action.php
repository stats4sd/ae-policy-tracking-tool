<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A score belongs to one priority action on one extract, not to the extract as a whole.
     * An extract can be linked to several priority actions, each with its own score, as in Atlas.ti.
     *
     * - `extract_priority_action.score_id` holds the score.
     * - An extract's old score is copied to each of its priority actions, then `extracts.score_id` is dropped.
     *   An extract with no priority action loses its score: a score must belong to a priority action.
     * - The same priority action cannot be linked twice to one extract. Duplicate rows are removed first.
     */
    public function up(): void
    {
        Schema::table('extract_priority_action', function (Blueprint $table) {
            $table->foreignId('score_id')->nullable()->after('priority_action_id')
                ->constrained('scores')->nullOnDelete()->cascadeOnUpdate();
        });

        DB::table('extract_priority_action')->update([
            'score_id' => DB::raw('(select extracts.score_id from extracts where extracts.id = extract_priority_action.extract_id)'),
        ]);

        // Keep the oldest row of any duplicated extract + priority action pair.
        $duplicates = DB::table('extract_priority_action as a')
            ->join('extract_priority_action as b', function ($join) {
                $join->on('a.extract_id', '=', 'b.extract_id')
                    ->on('a.priority_action_id', '=', 'b.priority_action_id')
                    ->whereColumn('a.id', '>', 'b.id');
            })
            ->pluck('a.id');
        DB::table('extract_priority_action')->whereIn('id', $duplicates)->delete();

        Schema::table('extract_priority_action', function (Blueprint $table) {
            $table->unique(['extract_id', 'priority_action_id']);
        });

        Schema::table('extracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('score_id');
        });
    }

    /**
     * Reverse the migrations. Lossy: an extract keeps the score of its first priority action only.
     */
    public function down(): void
    {
        Schema::table('extracts', function (Blueprint $table) {
            $table->foreignId('score_id')->nullable()->after('end_offset')
                ->constrained('scores')->nullOnDelete()->cascadeOnUpdate();
        });

        DB::table('extracts')->update([
            'score_id' => DB::raw('(select p.score_id from extract_priority_action p where p.extract_id = extracts.id and p.score_id is not null order by p.id limit 1)'),
        ]);

        Schema::table('extract_priority_action', function (Blueprint $table) {
            $table->dropUnique(['extract_id', 'priority_action_id']);
            $table->dropConstrainedForeignId('score_id');
        });
    }
};
