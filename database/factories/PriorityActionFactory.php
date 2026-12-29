<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use Illuminate\Database\Eloquent\Factories\Factory;

class PriorityActionFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = PriorityAction::class;

    /**
     * Define the model's default state.
     *
     * The code is built from the recommendation, because a priority action takes its recommendation from its code.
     */
    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'recommendation_id' => Recommendation::factory(),
            'code' => fn (array $attributes) => $attributes['recommendation_id'].'.'.$this->faker->unique()->numberBetween(1, 9999),
            'name' => $this->faker->sentence(5),
            'short_name' => $this->faker->words(3, true),
        ];
    }
}
