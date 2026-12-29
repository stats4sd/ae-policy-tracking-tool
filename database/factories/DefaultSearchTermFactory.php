<?php

namespace Database\Factories;

use App\Models\DefaultPriorityAction;
use App\Models\DefaultSearchTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

class DefaultSearchTermFactory extends Factory
{
    protected $model = DefaultSearchTerm::class;

    public function definition(): array
    {
        return [
            'default_priority_action_id' => DefaultPriorityAction::factory(),
            'phrase' => ['en' => fake()->words(3, true)],
        ];
    }
}
