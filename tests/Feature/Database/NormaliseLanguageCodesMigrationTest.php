<?php

use App\Models\Assessment;
use App\Models\Language;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\SearchTerm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function runLanguageCleanupMigration(): void
{
    (require base_path('database/migrations/2026_12_14_100000_normalise_language_codes_and_wrap_plain_search_terms.php'))->up();
}

beforeEach(function () {
    Language::factory()->create(['id' => 'en', 'name' => ['en' => 'English']]);
    Language::factory()->create(['id' => 'fr', 'name' => ['en' => 'French']]);

    $this->assessment = Assessment::factory()->create(['language_id' => 'en']);
    $this->priorityAction = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
});

describe('Cleaning up old language codes and search terms', function () {

    it('changes an upper case language code to lower case on assessments and documents', function () {
        $document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id, 'language_id' => 'en']);

        // Old data has the upper case code. The check on the foreign key is off to be able to write it on every database.
        Schema::disableForeignKeyConstraints();
        DB::table('assessments')->where('id', $this->assessment->id)->update(['language_id' => 'EN']);
        DB::table('policy_documents')->where('id', $document->id)->update(['language_id' => 'EN']);
        Schema::enableForeignKeyConstraints();

        runLanguageCleanupMigration();

        expect(DB::table('assessments')->where('id', $this->assessment->id)->value('language_id'))->toBe('en')
            ->and(DB::table('policy_documents')->where('id', $document->id)->value('language_id'))->toBe('en');
    });

    it('leaves a document without a language without one', function () {
        $document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id, 'language_id' => null]);

        runLanguageCleanupMigration();

        expect(DB::table('policy_documents')->where('id', $document->id)->value('language_id'))->toBeNull();
    });

    it('wraps a plain text search term in the language of its assessment', function () {
        $french = Assessment::factory()->create(['language_id' => 'fr']);
        $frenchAction = PriorityAction::factory()->create(['assessment_id' => $french->id]);

        $plainEnglish = DB::table('search_terms')->insertGetId(['assessment_id' => $this->assessment->id, 'priority_action_id' => $this->priorityAction->id, 'phrase' => 'local context', 'created_at' => now(), 'updated_at' => now()]);
        $plainFrench = DB::table('search_terms')->insertGetId(['assessment_id' => $french->id, 'priority_action_id' => $frenchAction->id, 'phrase' => 'agroécologie', 'created_at' => now(), 'updated_at' => now()]);

        runLanguageCleanupMigration();

        expect(SearchTerm::find($plainEnglish)->getTranslations('phrase'))->toBe(['en' => 'local context'])
            ->and(SearchTerm::find($plainFrench)->getTranslations('phrase'))->toBe(['fr' => 'agroécologie']);
    });

    it('does not change a search term that is already translatable', function () {
        $term = SearchTerm::factory()->create([
            'assessment_id' => $this->assessment->id,
            'priority_action_id' => $this->priorityAction->id,
            'phrase' => ['en' => 'farmer', 'fr' => 'agriculteur'],
        ]);
        $before = DB::table('search_terms')->where('id', $term->id)->value('phrase');

        runLanguageCleanupMigration();

        expect(DB::table('search_terms')->where('id', $term->id)->value('phrase'))->toBe($before);
    });

    it('can be run again without changing anything', function () {
        $id = DB::table('search_terms')->insertGetId(['assessment_id' => $this->assessment->id, 'priority_action_id' => $this->priorityAction->id, 'phrase' => 'resilience', 'created_at' => now(), 'updated_at' => now()]);

        runLanguageCleanupMigration();
        $once = DB::table('search_terms')->where('id', $id)->value('phrase');
        runLanguageCleanupMigration();

        expect(DB::table('search_terms')->where('id', $id)->value('phrase'))->toBe($once)
            ->and(SearchTerm::find($id)->getTranslation('phrase', 'en'))->toBe('resilience');
    });
});
