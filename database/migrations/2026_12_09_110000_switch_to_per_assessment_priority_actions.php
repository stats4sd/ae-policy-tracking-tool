<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Part 2 of 2. Points every table at the new integer ids, then drops the old table. One way.
 *
 * MySQL cannot roll back schema changes, so a failure half way leaves the database half switched. Every step checks
 * what is already done, so after fixing the cause the migration can simply be run again. Back up before running.
 *
 * A priority action is deleted by the app only when nothing uses it (see PriorityAction). The foreign keys cascade so
 * that an assessment can still be deleted for good: a restrict here would block that.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 4.4 merged into 4.5 can leave an extract linked twice to the same priority action. Keep one link and the score.
        $this->removeDuplicateLinks();

        // MySQL lets the foreign key on extract_id borrow the (extract_id, priority_action_id) unique index, and then
        // refuses to drop that index. Give extract_id an index of its own first.
        if (Schema::hasColumn('extract_priority_action', 'priority_action_id')
            && ! Schema::hasIndex('extract_priority_action', ['extract_id'])) {
            Schema::table('extract_priority_action', fn (Blueprint $t) => $t->index('extract_id'));
        }

        $this->switchColumn('default_search_terms', 'priority_action_id', 'default_priority_action_id', 'default_priority_action_id', 'default_priority_actions', 'cascade');
        $this->switchColumn('search_terms', 'priority_action_id', 'priority_action_id_new', 'priority_action_id', 'priority_actions', 'cascade');
        $this->switchColumn('themes', 'priority_action_id', 'priority_action_id_new', 'priority_action_id', 'priority_actions', 'cascade');
        $this->switchColumn('statements', 'priority_action_id', 'priority_action_id_new', 'priority_action_id', 'priority_actions', 'cascade');
        $this->switchColumn('extract_priority_action', 'priority_action_id', 'priority_action_id_new', 'priority_action_id', 'priority_actions', 'cascade');

        if (! Schema::hasIndex('extract_priority_action', ['extract_id', 'priority_action_id'], 'unique')) {
            Schema::table('extract_priority_action', fn (Blueprint $t) => $t->unique(['extract_id', 'priority_action_id']));
        }

        Schema::dropIfExists('legacy_priority_actions');
    }

    public function down(): void
    {
        throw new RuntimeException('This migration cannot be reversed. Restore a backup instead.');
    }

    private function removeDuplicateLinks(): void
    {
        if (! Schema::hasColumn('extract_priority_action', 'priority_action_id_new')) {
            return;
        }

        $duplicates = DB::table('extract_priority_action as a')
            ->join('extract_priority_action as b', function ($join) {
                $join->on('a.extract_id', '=', 'b.extract_id')
                    ->on('a.priority_action_id_new', '=', 'b.priority_action_id_new')
                    ->whereColumn('a.id', '>', 'b.id');
            })
            ->orderBy('a.id')
            ->get(['a.id as drop_id', 'b.id as keep_id', 'a.score_id as drop_score']);

        foreach ($duplicates as $duplicate) {
            if ($duplicate->drop_score !== null) {
                DB::table('extract_priority_action')->where('id', $duplicate->keep_id)->whereNull('score_id')->update(['score_id' => $duplicate->drop_score]);
            }
            DB::table('extract_priority_action')->where('id', $duplicate->drop_id)->delete();
        }
    }

    /** Replace the old string column by the new integer one, under its final name, with a real foreign key. */
    private function switchColumn(string $table, string $old, string $new, string $final, string $references, string $onDelete): void
    {
        // The old column is still there when it has not been replaced yet. Once renamed, `$old` can be the new column.
        $oldColumnPresent = Schema::hasColumn($table, $old) && ($new === $final || Schema::hasColumn($table, $new));

        if ($oldColumnPresent) {
            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if (in_array($old, $foreignKey['columns'], true)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropForeign(DB::connection()->getDriverName() === 'sqlite' ? [$old] : $foreignKey['name']));
                }
            }
            foreach (Schema::getIndexes($table) as $index) {
                if (in_array($old, $index['columns'], true) && ! $index['primary']) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($index['name']));
                }
            }

            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($old));
        }

        if ($new !== $final && Schema::hasColumn($table, $new)) {
            Schema::table($table, fn (Blueprint $t) => $t->renameColumn($new, $final));
        }

        Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger($final)->nullable(false)->change());

        $hasForeignKey = collect(Schema::getForeignKeys($table))->contains(fn ($fk) => in_array($final, $fk['columns'], true));
        if (! $hasForeignKey) {
            Schema::table($table, function (Blueprint $t) use ($final, $references, $onDelete) {
                $foreign = $t->foreign($final)->references('id')->on($references)->cascadeOnUpdate();
                $onDelete === 'cascade' ? $foreign->cascadeOnDelete() : $foreign->restrictOnDelete();
            });
        }
    }
};
