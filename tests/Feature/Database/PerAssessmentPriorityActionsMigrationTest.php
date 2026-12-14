<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The two migrations that give every assessment its own priority actions move real data, and MySQL cannot roll
 * schema changes back. These tests build a database as it was before them (on a scratch SQLite file), fill it,
 * run the two migrations and check where every row ended up.
 */

function migrationFiles(bool $priorityActionMigrations): array
{
    $files = glob(database_path('migrations/*.php'));
    sort($files);

    // Telescope's migrations always use their own connection, not the one being migrated, and play no part here.
    $files = array_filter($files, fn ($file) => ! str_contains($file, 'telescope'));

    return array_values(array_filter($files, fn ($file) => str_contains($file, '2026_12_09_') === $priorityActionMigrations));
}

function migrateLegacy(array $files): void
{
    // The migrator does not put the default connection back when a migration throws.
    $default = DB::getDefaultConnection();

    try {
        Artisan::call('migrate', ['--database' => 'legacy', '--path' => $files, '--realpath' => true, '--force' => true]);
    } finally {
        DB::setDefaultConnection($default);
    }
}

function legacyConnection(string $file): void
{
    config(['database.connections.legacy' => [
        'driver' => 'sqlite',
        'database' => $file,
        'prefix' => '',
        'foreign_key_constraints' => false,
    ]]);
    DB::purge('legacy');
}

/** The database as it was before the two migrations, built once and copied for each test. */
function legacyTemplate(): string
{
    static $template = null;

    if ($template === null) {
        $template = tempnam(sys_get_temp_dir(), 'legacy_template_');
        legacyConnection($template);
        migrateLegacy(migrationFiles(false));
        DB::purge('legacy');
        register_shutdown_function(fn () => @unlink($template));
    }

    return $template;
}

beforeEach(function () {
    $this->legacyFile = tempnam(sys_get_temp_dir(), 'legacy_');
    copy(legacyTemplate(), $this->legacyFile);
    legacyConnection($this->legacyFile);
    $this->legacy = DB::connection('legacy');
    // The fixtures are small: they leave out rows (scores, jurisdictions) that the data does not depend on.
    $this->legacy->statement('PRAGMA foreign_keys = OFF');
    $this->now = now()->toDateTimeString();

    // Recommendations 1 to 5, and the platform's priority actions as they were: the code is the key.
    foreach (range(1, 5) as $id) {
        $this->legacy->table('recommendations')->insert(['id' => $id, 'code' => "R{$id}", 'name' => "Recommendation {$id}", 'short_title' => "R{$id}"]);
    }
    foreach ([['1.1', 1], ['4.4', 4], ['4.5', 4], ['5.1', 5]] as [$code, $recommendation]) {
        $this->legacy->table('priority_actions')->insert(['id' => $code, 'name' => "Action {$code}", 'short_name' => "Short {$code}", 'recommendation_id' => $recommendation]);
    }
    $this->legacy->table('default_search_terms')->insert([
        ['priority_action_id' => '1.1', 'phrase' => '{"en":"agroecology"}'],
        ['priority_action_id' => '4.4', 'phrase' => '{"en":"sharing"}'],
        ['priority_action_id' => '4.5', 'phrase' => '{"en":"networks"}'],
    ]);

    // Assessment 3 is soft-deleted. Every assessment must still get its own list.
    foreach ([1, 2, 3] as $id) {
        $this->legacy->table('assessments')->insert(['id' => $id, 'title' => "Assessment {$id}", 'status' => 'In Progress', 'language_id' => 'en', 'deleted_at' => $id === 3 ? $this->now : null]);
        $this->legacy->table('policy_documents')->insert(['id' => $id, 'assessment_id' => $id, 'name' => "Doc {$id}", 'short_title' => "D{$id}"]);
        $this->legacy->table('extracts')->insert(['id' => $id, 'policy_document_id' => $id, 'page_number' => 1, 'extract' => 'x', 'start_offset' => 0, 'end_offset' => 1, 'color' => 'yellow']);
        $this->legacy->table('search_terms')->insert(['assessment_id' => $id, 'priority_action_id' => '1.1', 'phrase' => '{"en":"soil"}']);
        $this->legacy->table('themes')->insert(['id' => $id, 'assessment_id' => $id, 'priority_action_id' => '4.4', 'name' => "Theme {$id}"]);
        $this->legacy->table('statements')->insert(['assessment_id' => $id, 'priority_action_id' => '5.1', 'name' => "Statement {$id}", 'theme_id' => $id]);
    }

    // Extract 1 is linked to 4.4 (score 2) and to 4.5 (no score): they become one action. Extract 2 has 1.1.
    $this->legacy->table('extract_priority_action')->insert([
        ['extract_id' => 1, 'priority_action_id' => '4.4', 'score_id' => 2],
        ['extract_id' => 1, 'priority_action_id' => '4.5', 'score_id' => null],
        ['extract_id' => 2, 'priority_action_id' => '1.1', 'score_id' => 7],
        ['extract_id' => 3, 'priority_action_id' => '5.1', 'score_id' => null],
    ]);
});

afterEach(function () {
    DB::purge('legacy');
    @unlink($this->legacyFile);
});

it('gives every assessment, including a soft-deleted one, its own copy of the default list', function () {
    migrateLegacy(migrationFiles(true));

    // 4.4 and 4.5 are one action, 4.5: three default actions for three assessments.
    expect($this->legacy->table('default_priority_actions')->orderBy('code')->pluck('code')->all())->toBe(['1.1', '4.5', '5.1'])
        ->and($this->legacy->table('priority_actions')->count())->toBe(9)
        ->and($this->legacy->table('priority_actions')->where('assessment_id', 3)->count())->toBe(3);

    $copy = $this->legacy->table('priority_actions')->where('assessment_id', 1)->where('code', '4.5')->first();
    expect($copy->recommendation_id)->toBe(4)
        ->and($copy->number)->toBe(5)
        ->and($copy->short_name)->toBe('Short 4.5')
        ->and($copy->default_priority_action_id)->toBe($this->legacy->table('default_priority_actions')->where('code', '4.5')->value('id'));
});

it('points every table at the priority action of its own assessment', function () {
    migrateLegacy(migrationFiles(true));

    $codeOf = fn (string $table, $row) => $this->legacy->table('priority_actions')->where('id', $row->priority_action_id)->first();

    foreach (['search_terms' => '1.1', 'themes' => '4.5', 'statements' => '5.1'] as $table => $expectedCode) {
        foreach ($this->legacy->table($table)->get() as $row) {
            $priorityAction = $codeOf($table, $row);
            expect($priorityAction->code)->toBe($expectedCode)
                ->and($priorityAction->assessment_id)->toBe($row->assessment_id);
        }
    }

    $links = $this->legacy->table('extract_priority_action')->get()->map(function ($link) {
        $priorityAction = $this->legacy->table('priority_actions')->where('id', $link->priority_action_id)->first();

        return $link->extract_id.':'.$priorityAction->code.':'.$priorityAction->assessment_id.':'.($link->score_id ?? 'none');
    })->sort()->values()->all();

    // Extract 1 had 4.4 (score 2) and 4.5 (no score): one link to 4.5 that keeps the score.
    expect($links)->toBe(['1:4.5:1:2', '2:1.1:2:7', '3:5.1:3:none']);
});

it('moves the default search terms, and the terms of 4.4 go to 4.5', function () {
    migrateLegacy(migrationFiles(true));

    $terms = $this->legacy->table('default_search_terms as t')
        ->join('default_priority_actions as d', 'd.id', '=', 't.default_priority_action_id')
        ->orderBy('t.id')->pluck('d.code')->all();

    expect($terms)->toBe(['1.1', '4.5', '4.5']);
});

it('keeps both actions when there is no 4.4 to merge', function () {
    $this->legacy->table('extract_priority_action')->delete();
    $this->legacy->table('themes')->update(['priority_action_id' => '4.5']);
    $this->legacy->table('default_search_terms')->where('priority_action_id', '4.4')->delete();
    $this->legacy->table('priority_actions')->where('id', '4.4')->delete();

    migrateLegacy(migrationFiles(true));

    expect($this->legacy->table('default_priority_actions')->orderBy('code')->pluck('code')->all())->toBe(['1.1', '4.5', '5.1']);
});

it('replaces the old table and leaves integer keys with a unique link per extract and action', function () {
    migrateLegacy(migrationFiles(true));

    expect(Schema::connection('legacy')->hasTable('legacy_priority_actions'))->toBeFalse()
        ->and(Schema::connection('legacy')->getColumnType('priority_actions', 'id'))->toBe('integer')
        ->and(Schema::connection('legacy')->getColumnType('extract_priority_action', 'priority_action_id'))->toBe('integer')
        ->and(Schema::connection('legacy')->hasColumn('extract_priority_action', 'priority_action_id_new'))->toBeFalse()
        ->and(Schema::connection('legacy')->hasColumn('default_search_terms', 'priority_action_id'))->toBeFalse();

    $unique = collect(Schema::connection('legacy')->getIndexes('extract_priority_action'))
        ->contains(fn ($index) => $index['unique'] && $index['columns'] === ['extract_id', 'priority_action_id']);
    expect($unique)->toBeTrue();
});

it('stops before changing anything when a row points at a priority action that does not exist', function () {
    $this->legacy->table('themes')->where('id', 1)->update(['priority_action_id' => '9.9']);
    $this->legacy->table('search_terms')->where('assessment_id', 1)->update(['assessment_id' => 999]);

    expect(fn () => migrateLegacy(migrationFiles(true)))
        ->toThrow(RuntimeException::class, 'Nothing has been changed');

    // The old structure is untouched.
    expect(Schema::connection('legacy')->hasTable('default_priority_actions'))->toBeFalse()
        ->and($this->legacy->table('priority_actions')->count())->toBe(4)
        ->and(Schema::connection('legacy')->getColumnType('priority_actions', 'id'))->toBe('varchar');
});

it('stops when an extract link belongs to an extract that has no document', function () {
    $this->legacy->table('extract_priority_action')->insert(['extract_id' => 999, 'priority_action_id' => '1.1', 'score_id' => null]);

    expect(fn () => migrateLegacy(migrationFiles(true)))->toThrow(RuntimeException::class, 'no document or assessment');
});

it('can run the switch again after a failure half way, without damaging what is done', function () {
    migrateLegacy(migrationFiles(true));
    $before = [
        'pivot' => $this->legacy->table('extract_priority_action')->count(),
        'themes' => $this->legacy->table('themes')->count(),
        'priority_actions' => $this->legacy->table('priority_actions')->count(),
    ];

    // Forget that the switch ran, as if it had stopped before it was recorded.
    $this->legacy->table('migrations')->where('migration', 'like', '2026_12_09_110000%')->delete();
    migrateLegacy(migrationFiles(true));

    expect($this->legacy->table('extract_priority_action')->count())->toBe($before['pivot'])
        ->and($this->legacy->table('themes')->count())->toBe($before['themes'])
        ->and($this->legacy->table('priority_actions')->count())->toBe($before['priority_actions'])
        ->and(Schema::connection('legacy')->getColumnType('themes', 'priority_action_id'))->toBe('integer');
});
