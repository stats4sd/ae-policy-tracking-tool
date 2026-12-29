<?php

namespace Tests\Support;

use App\Enums\ScoreGroup;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Score;

/**
 * Builds scored quotations for the dashboard tests: the five recommendations, the score scale, and verified
 * quotations of a document linked to a priority action with a score.
 */
class ScoredEvidence
{
    /** Creates the five CFS recommendations and the scoring scale. */
    public static function scale(): void
    {
        foreach (range(1, 5) as $id) {
            Recommendation::factory()->create(['id' => $id, 'code' => (string) $id, 'short_title' => "Recommendation {$id}"]);
        }

        foreach ([1, 2, 3, 4] as $value) {
            Score::factory()->create(['name' => "Alignment {$value}", 'score' => $value, 'group' => ScoreGroup::Alignment]);
            Score::factory()->create(['name' => "Regressive {$value}", 'score' => -$value, 'group' => ScoreGroup::PerverseIncentive]);
        }

        Score::factory()->create(['name' => 'Exemplary', 'score' => 5, 'group' => ScoreGroup::GoingBeyond]);
        Score::factory()->create(['name' => 'Constraint', 'score' => null, 'group' => ScoreGroup::Constraint]);
    }

    public static function priorityAction(Assessment $assessment, string $code): PriorityAction
    {
        return PriorityAction::factory()->create(['assessment_id' => $assessment->id, 'recommendation_id' => (int) $code, 'code' => $code]);
    }

    /**
     * Adds one verified quotation for each score given. A score is a value from -4 to 5, 'constraint', or null for
     * a quotation that is not scored yet.
     *
     * @param  list<int|string|null>  $scores
     * @return list<Extract>
     */
    public static function quotations(PolicyDocument $document, PriorityAction $priorityAction, array $scores): array
    {
        return array_map(function (int|string|null $score) use ($document, $priorityAction) {
            $extract = Extract::factory()->verified()->create(['policy_document_id' => $document->id]);
            $extract->priorityActions()->attach($priorityAction->id, ['score_id' => self::scoreId($score)]);

            return $extract;
        }, $scores);
    }

    private static function scoreId(int|string|null $score): ?int
    {
        return match (true) {
            $score === null => null,
            $score === 'constraint' => Score::where('group', ScoreGroup::Constraint)->value('id'),
            default => Score::where('score', $score)->value('id'),
        };
    }
}
