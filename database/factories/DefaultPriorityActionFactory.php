<?php

namespace Database\Factories;

use App\Models\DefaultPriorityAction;
use App\Models\Recommendation;
use Illuminate\Database\Eloquent\Factories\Factory;

class DefaultPriorityActionFactory extends Factory
{
    protected $model = DefaultPriorityAction::class;

    public function definition(): array
    {
        return [
            'recommendation_id' => Recommendation::factory(),
            'code' => fn (array $attributes) => $attributes['recommendation_id'].'.'.$this->faker->unique()->numberBetween(1, 9999),
            'name' => $this->faker->sentence(5),
            'short_name' => $this->faker->words(3, true),
        ];
    }
}
