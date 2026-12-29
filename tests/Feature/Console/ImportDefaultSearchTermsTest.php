<?php

use App\Models\DefaultPriorityAction;
use App\Models\DefaultSearchTerm;
use App\Models\Recommendation;
use Database\Seeders\DefaultPriorityActionsTableSeeder;

function writeSearchTermsCsv(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'terms').'.csv';
    file_put_contents($path, $content);

    return $path;
}

beforeEach(function () {
    foreach ([1, 2, 3, 4, 5] as $id) {
        Recommendation::factory()->create(['id' => $id]);
    }

    $this->action = DefaultPriorityAction::factory()->create(['code' => '1.1']);
    $this->other = DefaultPriorityAction::factory()->create(['code' => '4.5']);
});

describe('app:import-default-search-terms', function () {

    it('replaces the default search terms and links each to its default priority action', function () {
        DefaultSearchTerm::factory()->count(3)->create(['default_priority_action_id' => $this->action->id]);

        $path = writeSearchTermsCsv("code,search_term_en,search_term_fr\n1.1,agroecology,agroécologie\n4.5,farmer,agriculteur\n");

        $this->artisan('app:import-default-search-terms', ['--path' => $path])->assertSuccessful();

        expect(DefaultSearchTerm::count())->toBe(2);

        $term = DefaultSearchTerm::where('default_priority_action_id', $this->action->id)->sole();
        expect($term->getTranslation('phrase', 'en'))->toBe('agroecology')
            ->and($term->getTranslation('phrase', 'fr'))->toBe('agroécologie')
            ->and(DefaultSearchTerm::where('default_priority_action_id', $this->other->id)->count())->toBe(1);
    });

    it('sends rows for the old 4.4 to 4.5 when the default list has no 4.4', function () {
        $path = writeSearchTermsCsv("code,search_term_en\n4.4,old code\n");

        $this->artisan('app:import-default-search-terms', ['--path' => $path])->assertSuccessful();

        expect(DefaultSearchTerm::where('default_priority_action_id', $this->other->id)->count())->toBe(1);
    });

    it('stops and changes nothing when a code is not in the default list', function () {
        DefaultSearchTerm::factory()->count(2)->create(['default_priority_action_id' => $this->action->id]);

        $path = writeSearchTermsCsv("code,search_term_en\n1.1,fine\n9.9,unknown\n");

        $this->artisan('app:import-default-search-terms', ['--path' => $path])->assertFailed();

        expect(DefaultSearchTerm::count())->toBe(2);
    });

    it('imports the bundled CSV against the default list from the seeder', function () {
        // The seeder needs every recommendation of the real default list.
        $this->artisan('db:seed', ['--class' => DefaultPriorityActionsTableSeeder::class])->assertSuccessful();

        $this->artisan('app:import-default-search-terms')->assertSuccessful();

        expect(DefaultSearchTerm::count())->toBeGreaterThan(200);
    });
});
