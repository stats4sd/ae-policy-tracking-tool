<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives every assessment its own priority actions.
 *
 * - `default_priority_actions` is the default list, filled by DefaultPriorityActionsTableSeeder.
 *   Each new assessment gets a copy of it (Assessment::copyDefaultPriorityActions).
 * - `priority_actions` is rebuilt as the per-assessment table, with an integer id instead of the code.
 * - The tables that pointed at a priority action by code now point at the integer id.
 *
 * There is no live data to keep, so nothing is carried over: the rows that pointed at the old codes are deleted.
 * After running it, run the DefaultPriorityActionsTableSeeder and the DefaultSearchTermsSeeder, or migrate:fresh --seed.
 */
return new class extends Migration
{
    /** Tables that point at a priority action of an assessment. */
    private const DEPENDENTS = ['search_terms', 'themes', 'statements', 'extract_priority_action'];

    public function up(): void
    {
        foreach ([...self::DEPENDENTS, 'default_search_terms'] as $table) {
            DB::table($table)->delete();
            $this->dropColumnWithKeys($table, 'priority_action_id');
        }

        Schema::dropIfExists('priority_actions');

        Schema::create('default_priority_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recommendation_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $this->addDetails($table);
            $table->unique('code');
        });

        Schema::create('priority_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('recommendation_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('default_priority_action_id')->nullable()->constrained('default_priority_actions')->nullOnDelete()->cascadeOnUpdate();
            $this->addDetails($table);
            $table->unique(['assessment_id', 'code']);
            $table->index(['assessment_id', 'recommendation_id', 'number']);
        });

        Schema::table('default_search_terms', function (Blueprint $table) {
            $table->foreignId('default_priority_action_id')->constrained('default_priority_actions')->cascadeOnDelete()->cascadeOnUpdate();
        });

        foreach (self::DEPENDENTS as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->foreignId('priority_action_id')->constrained('priority_actions')->cascadeOnDelete()->cascadeOnUpdate();
                if ($name === 'extract_priority_action') {
                    $table->unique(['extract_id', 'priority_action_id']);
                }
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('This migration cannot be reversed. Use migrate:fresh instead.');
    }

    /** The columns the default and the per-assessment table share. */
    private function addDetails(Blueprint $table): void
    {
        $table->string('code', 20);
        $table->unsignedSmallInteger('number');
        $table->string('name', 400);
        $table->string('short_name');
        $table->string('code_and_name', 500)->virtualAs("(CONCAT(code, ' - ', name))")->nullable();
        $table->string('code_and_short_name', 300)->virtualAs("(CONCAT(code, ' - ', short_name))")->nullable();
        $table->timestamps();
    }

    /** Drop a column together with its foreign keys and indexes, which MySQL would otherwise keep without it. */
    private function dropColumnWithKeys(string $table, string $column): void
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';

        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (in_array($column, $foreignKey['columns'], true)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropForeign($sqlite ? [$column] : $foreignKey['name']));
            }
        }
        foreach (Schema::getIndexes($table) as $index) {
            if (in_array($column, $index['columns'], true) && ! $index['primary']) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($index['name']));
            }
        }

        Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
    }
};
