<?php

namespace App\Imports\Exceptions;

use App\Imports\Mapping\MappingPlan;
use RuntimeException;

/** The mapping of an import cannot be confirmed yet. The plan lists every problem. */
class MappingNotConfirmable extends RuntimeException
{
    public function __construct(public readonly MappingPlan $plan)
    {
        $count = count($plan->problems);
        parent::__construct("The mapping cannot be confirmed yet: {$count} ".($count === 1 ? 'problem' : 'problems').".\n- ".implode("\n- ", $plan->problemMessages()));
    }
}
