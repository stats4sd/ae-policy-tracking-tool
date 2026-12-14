<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Part 1 of 2. Adds the new structure and fills it. Nothing is dropped, and down() undoes it.
 *
 * - `priority_actions` (global, key = code) is renamed `legacy_priority_actions`.
 * - `default_priority_actions` is the default list, copied from the old table.
 * - `priority_actions` is the new per-assessment table: every assessment gets a copy of the default list.
 * - `<table>.priority_action_id_new` / `default_priority_action_id` hold the new integer ids.
 *   They are filled by matching assessment + code. Part 2 switches the tables over.
 *
 * The platform's 4.4 and 4.5 are one action in the published tracker: 4.4 is merged into 4.5 when both exist.
 */
return new class extends Migration
{
    /** Tables that point at a priority action of an assessment, and how to find that assessment. */
    private const DEPENDENTS = ['search_terms', 'themes', 'statements', 'extract_priority_action'];

    public function up(): void
    {
        $legacy = DB::table('priority_actions')->orderBy('id')->get();
        $codes = $legacy->pluck('id')->all();
        $merge = in_array('4.4', $codes, true) && in_array('4.5', $codes, true);

        $this->checkBeforeChanging($legacy, $merge);

        // The old foreign key name would clash with the new table's (MySQL foreign key names are unique per database).
        $this->dropForeignKeysOn('priority_actions', 'recommendation_id');
        Schema::rename('priority_actions', 'legacy_priority_actions');

        $this->createTables();
        $this->copyDefaults($legacy, $merge);
        $this->copyToAssessments();
        $this->addAndFillNewColumns($merge);

        $this->checkAfterFilling();
    }

    public function down(): void
    {
        foreach (self::DEPENDENTS as $table) {
            if (Schema::hasColumn($table, 'priority_action_id_new')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('priority_action_id_new'));
            }
        }
        if (Schema::hasColumn('default_search_terms', 'default_priority_action_id')) {
            Schema::table('default_search_terms', fn (Blueprint $t) => $t->dropColumn('default_priority_action_id'));
        }
        Schema::dropIfExists('priority_actions');
        Schema::dropIfExists('default_priority_actions');
        if (Schema::hasTable('legacy_priority_actions')) {
            Schema::rename('legacy_priority_actions', 'priority_actions');
            Schema::table('priority_actions', fn (Blueprint $t) => $t->foreign('recommendation_id')->references('id')->on('recommendations')->cascadeOnDelete()->cascadeOnUpdate());
        }
    }

    /** SQL for "the code of this row, with 4.4 counted as 4.5 when merging". */
    private function code(string $column, bool $merge): string
    {
        return $merge ? "CASE WHEN {$column} = '4.4' THEN '4.5' ELSE {$column} END" : $column;
    }

    /** Stop with a clear message, before anything has changed, if the data cannot be moved without loss. */
    private function checkBeforeChanging($legacy, bool $merge): void
    {
        $problems = [];

        foreach ($legacy as $row) {
            if (! preg_match('/^\d+\.\d+$/', $row->id)) {
                $problems[] = "priority_actions: code '{$row->id}' is not in the form <recommendation>.<number>";
            }
        }

        $known = $legacy->pluck('id')->all();
        foreach (['search_terms', 'themes', 'statements', 'extract_priority_action', 'default_search_terms'] as $table) {
            $unknown = DB::table($table)->whereNotIn('priority_action_id', $known)->distinct()->pluck('priority_action_id');
            if ($unknown->isNotEmpty()) {
                $problems[] = "{$table}: points at unknown priority actions: ".$unknown->join(', ');
            }
        }

        foreach (['search_terms', 'themes', 'statements'] as $table) {
            $count = DB::table($table)->whereNotIn('assessment_id', DB::table('assessments')->select('id'))->count();
            if ($count > 0) {
                $problems[] = "{$table}: {$count} rows belong to an assessment that does not exist";
            }
        }

        $noAssessment = DB::table('extract_priority_action as p')
            ->leftJoin('extracts as e', 'e.id', '=', 'p.extract_id')
            ->leftJoin('policy_documents as d', 'd.id', '=', 'e.policy_document_id')
            ->whereNull('d.assessment_id')
            ->count();
        if ($noAssessment > 0) {
            $problems[] = "extract_priority_action: {$noAssessment} rows belong to an extract with no document or assessment";
        }

        if ($problems !== []) {
            throw new RuntimeException("Priority actions cannot be moved. Nothing has been changed. Fix these first:\n- ".implode("\n- ", $problems));
        }
    }

    private function createTables(): void
    {
        foreach (['default_priority_actions', 'priority_actions'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                if ($name === 'priority_actions') {
                    $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
                }
                $table->foreignId('recommendation_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
                if ($name === 'priority_actions') {
                    $table->foreignId('default_priority_action_id')->nullable()->constrained('default_priority_actions')->nullOnDelete()->cascadeOnUpdate();
                }
                $table->string('code', 20);
                $table->unsignedSmallInteger('number');
                $table->string('name', 400);
                $table->string('short_name');
                $table->string('code_and_name', 500)->virtualAs("(CONCAT(code, ' - ', name))")->nullable();
                $table->string('code_and_short_name', 300)->virtualAs("(CONCAT(code, ' - ', short_name))")->nullable();
                $table->timestamps();

                if ($name === 'priority_actions') {
                    $table->unique(['assessment_id', 'code']);
                    $table->index(['assessment_id', 'recommendation_id', 'number']);
                } else {
                    $table->unique('code');
                }
            });
        }
    }

    private function copyDefaults($legacy, bool $merge): void
    {
        $now = now();
        $rows = $legacy
            ->reject(fn ($row) => $merge && $row->id === '4.4')
            ->map(fn ($row) => [
                'recommendation_id' => $row->recommendation_id,
                'code' => $row->id,
                'number' => (int) explode('.', $row->id)[1],
                'name' => $row->name,
                'short_name' => $row->short_name,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all();

        DB::table('default_priority_actions')->insert($rows);
    }

    private function copyToAssessments(): void
    {
        $defaults = DB::table('default_priority_actions')->get();
        $now = now();

        // Every assessment, including soft-deleted ones.
        DB::table('assessments')->orderBy('id')->pluck('id')->chunk(50)->each(function ($ids) use ($defaults, $now) {
            $rows = [];
            foreach ($ids as $assessmentId) {
                foreach ($defaults as $default) {
                    $rows[] = [
                        'assessment_id' => $assessmentId,
                        'recommendation_id' => $default->recommendation_id,
                        'default_priority_action_id' => $default->id,
                        'code' => $default->code,
                        'number' => $default->number,
                        'name' => $default->name,
                        'short_name' => $default->short_name,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            DB::table('priority_actions')->insert($rows);
        });
    }

    private function addAndFillNewColumns(bool $merge): void
    {
        Schema::table('default_search_terms', fn (Blueprint $t) => $t->unsignedBigInteger('default_priority_action_id')->nullable()->after('priority_action_id'));
        DB::table('default_search_terms')->update([
            'default_priority_action_id' => DB::raw('(select d.id from default_priority_actions d where d.code = '.$this->code('default_search_terms.priority_action_id', $merge).')'),
        ]);

        foreach (self::DEPENDENTS as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('priority_action_id_new')->nullable()->after('priority_action_id'));
        }

        $code = fn (string $table) => $this->code("{$table}.priority_action_id", $merge);

        foreach (['search_terms', 'themes', 'statements'] as $table) {
            DB::table($table)->update([
                'priority_action_id_new' => DB::raw("(select pa.id from priority_actions pa where pa.assessment_id = {$table}.assessment_id and pa.code = ".$code($table).')'),
            ]);
        }

        // An extract has no assessment of its own: it is the assessment of its document.
        DB::table('extract_priority_action')->update([
            'priority_action_id_new' => DB::raw(
                '(select pa.id from priority_actions pa'
                .' join policy_documents pd on pd.assessment_id = pa.assessment_id'
                .' join extracts e on e.policy_document_id = pd.id'
                .' where e.id = extract_priority_action.extract_id and pa.code = '.$code('extract_priority_action').')'
            ),
        ]);
    }

    /** Every row must have found its new priority action. If not, put everything back. */
    private function checkAfterFilling(): void
    {
        $missing = [];
        foreach (self::DEPENDENTS as $table) {
            $count = DB::table($table)->whereNull('priority_action_id_new')->count();
            if ($count > 0) {
                $missing[] = "{$table}: {$count} rows";
            }
        }
        $count = DB::table('default_search_terms')->whereNull('default_priority_action_id')->count();
        if ($count > 0) {
            $missing[] = "default_search_terms: {$count} rows";
        }

        if ($missing !== []) {
            $this->down();
            throw new RuntimeException('Some rows did not find their new priority action, so the migration was undone: '.implode(', ', $missing));
        }
    }

    private function dropForeignKeysOn(string $table, string $column): void
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (in_array($column, $foreignKey['columns'], true)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropForeign(DB::connection()->getDriverName() === 'sqlite' ? [$column] : $foreignKey['name']));
            }
        }
    }
};
