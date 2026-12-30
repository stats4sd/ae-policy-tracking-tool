<?php

namespace Database\Seeders;

use App\Models\Assessment;
use App\Models\Country;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class TestSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $user->assignRole(Role::findByName('admin'));

        $country = Country::create(['id' => 'UGA', 'name' => 'Uganda', 'iso2' => 'UG', 'un_code' => '800']);
        $country2 = Country::create(['id' => 'KEN', 'name' => 'Kenya', 'iso2' => 'KE', 'un_code' => '404']);

        $jurisdiction = Jurisdiction::create([
            'name' => 'Uganda',
            'type' => 'National',
            'country_id' => $country->id,
        ]);

        $jurisdiction2 = Jurisdiction::create([
            'name' => 'Kenya',
            'type' => 'National',
            'country_id' => $country2->id,
        ]);

        $assessment = Assessment::create([
            'jurisdiction_id' => $jurisdiction->id,
            'status' => 'In Progress',
            'finalised_at' => null,
            'title' => 'Test Assessment 1',
            'language_id' => 'en',
        ]);

        $assessment2 = Assessment::create([
            'jurisdiction_id' => $jurisdiction2->id,
            'status' => 'In Progress',
            'finalised_at' => null,
            'title' => 'Test Assessment 2',
            'language_id' => 'fr',
        ]);

        $user->assessments()->sync([$assessment->id, $assessment2->id]);

    }
}
