<?php

namespace App\Imports\Build;

use App\Enums\ImportCodeTarget;
use App\Models\ImportQuotation;

/**
 * What the codes of one staged quotation mean once the mapping is confirmed (spec 8): which priority actions, which
 * score, or why a person must decide first. Atlas records codes on a quotation, not which score belongs to which
 * priority action, so the pairing is only made when it is certain. It never guesses.
 */
final readonly class QuotationPairing
{
    public const NO_PRIORITY_ACTION = 'no_priority_action';

    public const SCORE_AND_CONSTRAINT = 'score_and_constraint';

    public const SCORE_CONFLICT = 'score_conflict';

    public const ONLY_IGNORED_CODES = 'only_ignored_codes';

    /**
     * @param  list<int>  $priorityActionIds
     * @param  list<string>  $blocking  flags that stop an extract from being created
     * @param  string|null  $skipReason  set when nothing is to be imported for this quotation
     */
    public function __construct(
        public array $priorityActionIds,
        public ?int $scoreId,
        public array $blocking,
        public ?string $skipReason = null,
    ) {}

    public static function for(ImportQuotation $quotation): self
    {
        $actions = [];
        $numeric = [];
        $constraint = [];
        $any = false;

        foreach ($quotation->codes as $code) {
            switch ($code->target_type) {
                case ImportCodeTarget::PriorityAction:
                    $any = true;
                    if ($code->priority_action_id !== null) {
                        $actions[$code->priority_action_id] = true;
                    }
                    break;
                case ImportCodeTarget::Score:
                    $any = true;
                    if ($code->score_id !== null) {
                        $numeric[$code->score_id] = true;
                    }
                    break;
                case ImportCodeTarget::Constraint:
                    $any = true;
                    if ($code->score_id !== null) {
                        $constraint[$code->score_id] = true;
                    }
                    break;
                default:
                    break; // ignored or undecided codes say nothing
            }
        }

        if (! $any) {
            return new self([], null, [], self::ONLY_IGNORED_CODES);
        }

        $actionIds = array_keys($actions);
        $hasScore = $numeric !== [] || $constraint !== [];
        $blocking = [];

        if ($actionIds === [] && $hasScore) {
            $blocking[] = self::NO_PRIORITY_ACTION;
        }
        if ($numeric !== [] && $constraint !== []) {
            $blocking[] = self::SCORE_AND_CONSTRAINT;
        } elseif (count($numeric) > 1) {
            $blocking[] = self::SCORE_CONFLICT;
        }

        $scoreId = null;
        if ($blocking === []) {
            $scoreId = array_key_first($numeric) ?? array_key_first($constraint);
        }

        return new self($actionIds, $scoreId, $blocking);
    }
}
