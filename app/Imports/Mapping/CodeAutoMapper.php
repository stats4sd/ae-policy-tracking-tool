<?php

namespace App\Imports\Mapping;

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Enums\ScoreGroup;
use App\Imports\CodeClassifier;
use App\Models\DefaultPriorityAction;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\ImportCodeAlias;
use App\Models\PriorityAction;
use App\Models\Score;
use Illuminate\Support\Collection;

/**
 * Proposes a mapping for every code of an import (spec 6.3): which priority action, score, `Constraint` or nothing it
 * becomes. It only writes to the staging rows of the import. A person confirms the result.
 *
 * Priority action codes:
 * - matched (green): a confirmed alias with exactly this name, or the code's number equals a default action's code and
 *   the names are similar.
 * - suggested (amber): the name is close to a default action with a different number, or the code has no number. The
 *   link is pre-filled.
 * - new (amber): no default action is close. No link. A number match alone never turns a row green and never pre-fills a link.
 *
 * Two codes never link to the same default action. Score codes (`APIIS 4.1_…` becomes 4) and `Constraint` are matched
 * to the scores table.
 */
class CodeAutoMapper
{
    private const NAME_LENGTH = 400;

    private const SHORT_NAME_LENGTH = 255;

    public function __construct(private readonly CodeClassifier $classifier) {}

    /** Resets and recomputes the mapping of every code of the import. */
    public function map(Import $import): void
    {
        /** @var Collection<int, ImportCode> $codes */
        $codes = $import->codes()->orderBy('id')->get();
        $defaults = DefaultPriorityAction::orderBy('recommendation_id')->orderBy('number')->get();
        $copies = $import->assessment->priorityActions()->orderBy('id')->get()
            ->whereNotNull('default_priority_action_id')->unique('default_priority_action_id')->keyBy('default_priority_action_id');
        $aliases = ImportCodeAlias::whereIn('normalised_name', $codes->map(fn (ImportCode $c) => NameMatcher::aliasKey($c->name))->all())
            ->get()->keyBy('normalised_name');

        foreach ($codes as $code) {
            $code->forceFill([
                'target_type' => ImportCodeTarget::Unmapped,
                'match_status' => ImportMatchStatus::Unmapped,
                'match_reason' => null,
                'proposed_code' => null,
                'proposed_short_name' => null,
                'proposed_name' => null,
                'default_priority_action_id' => null,
                'merge_into_import_code_id' => null,
                'priority_action_id' => null,
                'score_id' => null,
                'confirmed_by_id' => null,
                'confirmed_at' => null,
            ]);
        }

        $usedDefaults = [];
        $pending = [];

        foreach ($codes as $code) {
            $alias = $aliases->get(NameMatcher::aliasKey($code->name));
            if ($alias !== null && $this->applyAlias($code, $alias, $defaults, $copies)) {
                if ($code->default_priority_action_id !== null) {
                    $usedDefaults[$code->default_priority_action_id] = true;
                }

                continue;
            }

            match ($this->classifier->classify($code->name)) {
                CodeClassifier::PRIORITY_ACTION => $pending[] = $code,
                CodeClassifier::SCORE => $this->mapScore($code),
                CodeClassifier::CONSTRAINT => $this->mapConstraint($code),
                default => $this->leaveUnmapped($code),
            };
        }

        $this->mapPriorityActions($pending, $codes, $defaults, $copies, $usedDefaults);

        foreach ($codes as $code) {
            $code->save();
        }
    }

    /**
     * @param  Collection<int, DefaultPriorityAction>  $defaults
     * @param  Collection<int, PriorityAction>  $copies  the assessment's actions by default id
     * @return bool whether the alias could be used
     */
    private function applyAlias(ImportCode $code, ImportCodeAlias $alias, Collection $defaults, Collection $copies): bool
    {
        $from = $alias->source_import_id !== null ? "Confirmed in import #{$alias->source_import_id}." : 'Confirmed in an earlier import.';

        switch ($alias->target_type) {
            case ImportCodeTarget::PriorityAction:
                $default = $alias->default_priority_action_id !== null ? $defaults->firstWhere('id', $alias->default_priority_action_id) : null;
                $removed = $alias->links_to_default && $default === null;

                $code->forceFill([
                    'target_type' => ImportCodeTarget::PriorityAction,
                    'match_status' => $removed ? ImportMatchStatus::New : ImportMatchStatus::Matched,
                    'match_reason' => $removed ? "{$from} The default action it was linked to no longer exists, so a new action is proposed." : $from,
                    'proposed_code' => $alias->code,
                    'proposed_short_name' => $alias->short_name,
                    'proposed_name' => $alias->name,
                    'default_priority_action_id' => $default?->id,
                    'priority_action_id' => $default !== null ? $copies->get($default->id)?->id : null,
                ]);

                return true;

            case ImportCodeTarget::Score:
            case ImportCodeTarget::Constraint:
                if ($alias->score_id === null || ! Score::whereKey($alias->score_id)->exists()) {
                    return false;
                }
                $code->forceFill([
                    'target_type' => $alias->target_type,
                    'match_status' => ImportMatchStatus::Matched,
                    'match_reason' => $from,
                    'score_id' => $alias->score_id,
                ]);

                return true;

            case ImportCodeTarget::Ignore:
                $code->forceFill([
                    'target_type' => ImportCodeTarget::Ignore,
                    'match_status' => ImportMatchStatus::Matched,
                    'match_reason' => "{$from} Ignored.",
                ]);

                return true;

            default:
                return false;
        }
    }

    private function mapScore(ImportCode $code): void
    {
        // `APIIS 4.1_…`, `APIIS 4.2_…` and `APIIS 4.3_…` are sub-levels of 4 and collapse to it.
        preg_match('/^\s*APIIS\s+(-?\d+)/i', $code->name, $m);
        $value = (int) ($m[1] ?? 0);
        $score = Score::where('score', $value)->orderBy('id')->first();

        if ($score === null) {
            $code->forceFill(['match_reason' => "No score has the value {$value}. Choose a score or ignore the code."]);

            return;
        }

        $code->forceFill([
            'target_type' => ImportCodeTarget::Score,
            'match_status' => ImportMatchStatus::Matched,
            'match_reason' => "Score value {$value} ({$score->name}).",
            'score_id' => $score->id,
        ]);
    }

    private function mapConstraint(ImportCode $code): void
    {
        $score = Score::where('group', ScoreGroup::Constraint->value)->orderBy('id')->first();

        if ($score === null) {
            $code->forceFill(['match_reason' => 'The scores table has no Constraint row. Choose a score or ignore the code.']);

            return;
        }

        $code->forceFill([
            'target_type' => ImportCodeTarget::Constraint,
            'match_status' => ImportMatchStatus::Matched,
            'match_reason' => 'The Constraint score.',
            'score_id' => $score->id,
        ]);
    }

    private function leaveUnmapped(ImportCode $code): void
    {
        $code->forceFill(['match_reason' => 'The name does not look like a priority action, a score or Constraint. Choose what it is, or ignore it.']);
    }

    /**
     * @param  list<ImportCode>  $pending  priority action codes that no alias settled
     * @param  Collection<int, ImportCode>  $allCodes
     * @param  Collection<int, DefaultPriorityAction>  $defaults
     * @param  Collection<int, PriorityAction>  $copies
     * @param  array<int, true>  $usedDefaults  default ids already taken by an alias
     */
    private function mapPriorityActions(array $pending, Collection $allCodes, Collection $defaults, Collection $copies, array $usedDefaults): void
    {
        $sameNumber = (float) config('imports.mapping.same_number_threshold', 0.45);
        $suggest = (float) config('imports.mapping.suggest_threshold', 0.6);
        $defaultsByCode = $defaults->keyBy('code');

        $assigned = []; // import code id => the default action it is linked to
        $similarities = []; // import code id => how similar the names are
        $matched = []; // import code id => true when the row is green

        // Pass 1: same number and similar name. These are the green rows.
        foreach ($pending as $code) {
            $number = NameMatcher::number($code->name);
            $default = $number !== null ? $defaultsByCode->get($number) : null;
            if ($default === null || isset($usedDefaults[$default->id])) {
                continue;
            }
            $similarity = NameMatcher::similarity(NameMatcher::withoutPrefix($code->name), $default->short_name, $default->name);
            if ($similarity >= $sameNumber) {
                $assigned[$code->id] = $default;
                $similarities[$code->id] = $similarity;
                $matched[$code->id] = true;
                $usedDefaults[$default->id] = true;
            }
        }

        // Pass 2: the closest remaining pairs, best first, each default used once.
        $pairs = [];
        foreach ($pending as $code) {
            if (isset($assigned[$code->id])) {
                continue;
            }
            foreach ($defaults as $default) {
                if (isset($usedDefaults[$default->id])) {
                    continue;
                }
                $similarity = NameMatcher::similarity(NameMatcher::withoutPrefix($code->name), $default->short_name, $default->name);
                if ($similarity >= $suggest) {
                    $pairs[] = [$similarity, $code, $default];
                }
            }
        }
        usort($pairs, fn (array $a, array $b) => [$b[0], $a[1]->id, $a[2]->id] <=> [$a[0], $b[1]->id, $b[2]->id]);
        foreach ($pairs as [$similarity, $code, $default]) {
            if (isset($assigned[$code->id]) || isset($usedDefaults[$default->id])) {
                continue;
            }
            $assigned[$code->id] = $default;
            $similarities[$code->id] = $similarity;
            $usedDefaults[$default->id] = true;
        }

        // Numbers in use per recommendation, so a code without a number can be offered the next free one.
        $numbers = [];
        foreach ($allCodes as $code) {
            $proposed = $code->proposed_code ?? NameMatcher::number($code->name);
            if ($proposed !== null && preg_match('/^(\d+)\.(\d+)$/', $proposed, $m) === 1) {
                $numbers[(int) $m[1]][] = (int) $m[2];
            }
        }

        foreach ($pending as $code) {
            $default = $assigned[$code->id] ?? null;
            $similarity = $similarities[$code->id] ?? 0.0;
            $isMatched = $matched[$code->id] ?? false;
            $number = NameMatcher::number($code->name);
            $label = NameMatcher::withoutPrefix($code->name);
            $percent = (int) round($similarity * 100);

            if ($default !== null) {
                $status = $isMatched ? ImportMatchStatus::Matched : ImportMatchStatus::Suggested;
                $reason = $isMatched
                    ? "Same number as default action {$default->code} and a similar name ({$percent}%)."
                    : "The name is close to default action {$default->code} ({$percent}%)".($number === null ? ', and the code has no number.' : ', but the number differs.');
            } else {
                $status = ImportMatchStatus::New;
                $reason = 'No default action has a similar name. Confirming creates a new action.';
            }

            $proposedCode = $number;
            if ($proposedCode === null) {
                $recommendation = $default !== null ? $default->recommendation_id : $this->recommendationOfGroup($code);
                if ($recommendation !== null) {
                    $next = (max($numbers[$recommendation] ?? [0])) + 1;
                    $numbers[$recommendation][] = $next;
                    $proposedCode = "{$recommendation}.{$next}";
                }
            }

            $code->forceFill([
                'target_type' => ImportCodeTarget::PriorityAction,
                'match_status' => $status,
                'match_reason' => $reason,
                'proposed_code' => $proposedCode,
                'proposed_short_name' => mb_substr($label, 0, self::SHORT_NAME_LENGTH),
                'proposed_name' => mb_substr($this->fullText($code, $default, $label), 0, self::NAME_LENGTH),
                'default_priority_action_id' => $default?->id,
                'priority_action_id' => $default !== null ? $copies->get($default->id)?->id : null,
            ]);
        }
    }

    /** The full text of a new action: the linked default's text, else the code's description, else its short name. */
    private function fullText(ImportCode $code, ?DefaultPriorityAction $default, string $label): string
    {
        if ($default !== null) {
            return $default->name;
        }

        return $code->description !== null && trim($code->description) !== '' ? trim($code->description) : $label;
    }

    /** The recommendation number a code group such as `3. Foster resilient & diversified food systems` stands for. */
    private function recommendationOfGroup(ImportCode $code): ?int
    {
        foreach ($code->group_names ?? [] as $group) {
            if (preg_match('/^\s*([1-5])\./', (string) $group, $m) === 1) {
                return (int) $m[1];
            }
        }

        return null;
    }
}
