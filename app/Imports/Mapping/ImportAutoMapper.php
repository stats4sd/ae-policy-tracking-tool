<?php

namespace App\Imports\Mapping;

use App\Enums\ImportMatchStatus;
use App\Enums\ImportStatus;
use App\Models\Import;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Runs auto-mapping for an import that is waiting for its mapping (spec 6.2, 6.3): codes first, then documents.
 * Running it again starts the proposal from scratch, so it refuses once a person has confirmed the mapping.
 */
class ImportAutoMapper
{
    public function __construct(
        private readonly CodeAutoMapper $codes,
        private readonly DocumentTypeMapper $documents,
    ) {}

    /** @return array{total: int, matched: int, suggested: int, new: int, unmapped: int} */
    public function run(Import $import): array
    {
        if ($import->status !== ImportStatus::AwaitingMapping || $import->isMappingConfirmed()) {
            throw new LogicException("Auto-mapping needs an import that is waiting for its mapping and not yet confirmed (this one is {$import->status->value}).");
        }

        DB::transaction(function () use ($import) {
            $this->codes->map($import);
            $this->documents->map($import);
            $import->update(['kept_priority_action_ids' => null]);
        });

        return $this->summary($import);
    }

    /** @return array{total: int, matched: int, suggested: int, new: int, unmapped: int} */
    public function summary(Import $import): array
    {
        $counts = $import->codes()->selectRaw('match_status, count(*) as n')->groupBy('match_status')->pluck('n', 'match_status');
        $count = fn (ImportMatchStatus $s): int => (int) ($counts[$s->value] ?? 0);

        return [
            'total' => (int) $counts->sum(),
            'matched' => $count(ImportMatchStatus::Matched),
            'suggested' => $count(ImportMatchStatus::Suggested),
            'new' => $count(ImportMatchStatus::New),
            'unmapped' => $count(ImportMatchStatus::Unmapped),
        ];
    }
}
