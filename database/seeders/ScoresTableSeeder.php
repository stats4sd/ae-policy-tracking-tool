<?php

namespace Database\Seeders;

use App\Enums\ScoreGroup;
use App\Models\Score;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads the scoring scale from docs/CFS Policy Tracking Scoring System.md: nine scores and Constraint.
 *
 * Replaces any existing rows. Extracts that pointed at an old row lose their score (the foreign key
 * is set to null on delete), because scores from the earlier scheme do not translate.
 */
class ScoresTableSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            Score::query()->delete();

            foreach (self::scores() as $id => $score) {
                Score::create(['id' => $id] + $score);
            }
        });
    }

    /** @return array<int, array{name: string, score: int|null, group: ScoreGroup, description: string}> */
    public static function scores(): array
    {
        return [
            1 => [
                'name' => 'Exemplary',
                'score' => 5,
                'group' => ScoreGroup::GoingBeyond,
                'description' => 'Meets the bar for Operationalized and goes beyond normal CFS practice: enforceable accountability, sanctions for non-compliance, rights-based remedies, results-based financing, or systemic innovation.',
            ],
            2 => [
                'name' => 'Operationalized',
                'score' => 4,
                'group' => ScoreGroup::Alignment,
                'description' => 'Formally in place and backed by delivery arrangements: at least one of dedicated funding, measurable targets, a monitoring or reporting framework, a timeline, or an accountable agency. It is clear who does what, with what resources, by when.',
            ],
            3 => [
                'name' => 'Institutionalized',
                'score' => 3,
                'group' => ScoreGroup::Alignment,
                'description' => 'Already in place and formally embedded in law, regulation or institutions, using binding language ("shall", "must", "establishes") and naming an authority with a clear mandate. May have no funding or KPIs.',
            ],
            4 => [
                'name' => 'Programmatic',
                'score' => 2,
                'group' => ScoreGroup::Alignment,
                'description' => 'A commitment to act set out in a plan, strategy or programme ("will promote", "will support"). Looks forward; not binding, not legally established, no dedicated funding shown.',
            ],
            5 => [
                'name' => 'Nominal',
                'score' => 1,
                'group' => ScoreGroup::Alignment,
                'description' => 'Recognises or describes the issue ("recognises", "acknowledges", "plays an important role") without committing to action, an implementing body, or any legal, budget or monitoring reference.',
            ],
            6 => [
                'name' => 'Nominally regressive',
                'score' => -1,
                'group' => ScoreGroup::PerverseIncentive,
                'description' => 'Language that reinforces harmful norms, exclusion or practices that undermine agroecology, with no policy mechanism attached.',
            ],
            7 => [
                'name' => 'Programmatically regressive',
                'score' => -2,
                'group' => ScoreGroup::PerverseIncentive,
                'description' => 'Planned or proposed measures that exclude, disadvantage or undermine agroecological transition, without legal standing.',
            ],
            8 => [
                'name' => 'Institutionally regressive',
                'score' => -3,
                'group' => ScoreGroup::PerverseIncentive,
                'description' => 'Harmful or exclusionary provisions written into law, regulation or formal governance, such as legal barriers or formal exclusion from decision-making.',
            ],
            9 => [
                'name' => 'Operationalized regressive',
                'score' => -4,
                'group' => ScoreGroup::PerverseIncentive,
                'description' => 'Harmful measures that are formally in place and funded, enforced or monitored, such as subsidies for harmful inputs or budgets for exclusionary programmes.',
            ],
            10 => [
                'name' => 'Constraint',
                'score' => null,
                'group' => ScoreGroup::Constraint,
                'description' => 'A capacity, infrastructure or system gap that limits implementation, without proposing a measure or reinforcing harm ("lack of…", "limited capacity to…").',
            ],
        ];
    }
}
