<?php

namespace App\Imports;

/**
 * Guesses what kind of code a source code is from its name. The patterns are the teams' naming habit
 * (`1.1_…`, `CFS_…`, `APIIS 4_…`, `Constraint`), not a feature of any source tool, so this class is meant to be
 * replaced or extended when another team names codes differently. A guess is only a hint for the report and for
 * auto-mapping: a person confirms the mapping.
 */
class CodeClassifier
{
    public const PRIORITY_ACTION = 'priority_action';

    public const SCORE = 'score';

    public const CONSTRAINT = 'constraint';

    public const UNKNOWN = 'unknown';

    public function classify(string $name): string
    {
        $name = trim($name);

        return match (true) {
            preg_match('/^\d+\.\d+\s*_/', $name) === 1, preg_match('/^CFS\s*_/i', $name) === 1 => self::PRIORITY_ACTION,
            preg_match('/^APIIS\s+-?\d/i', $name) === 1 => self::SCORE,
            strcasecmp($name, 'Constraint') === 0 => self::CONSTRAINT,
            default => self::UNKNOWN,
        };
    }
}
