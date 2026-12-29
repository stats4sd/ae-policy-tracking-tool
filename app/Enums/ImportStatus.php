<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where a source import is in its life (spec 6). */
enum ImportStatus: string implements HasColor, HasLabel
{
    case Uploaded = 'uploaded';
    case Parsing = 'parsing';
    case AwaitingMapping = 'awaiting_mapping';
    case Building = 'building';
    case AwaitingReview = 'awaiting_review';
    case Completed = 'completed';
    case Failed = 'failed';
    case RolledBack = 'rolled_back';

    /** An import that still blocks a new one for the same assessment. */
    public function isActive(): bool
    {
        return ! in_array($this, [self::Completed, self::Failed, self::RolledBack], true);
    }

    /** @return array<int, string> values of all active statuses */
    public static function activeValues(): array
    {
        return array_map(fn (self $s) => $s->value, array_filter(self::cases(), fn (self $s) => $s->isActive()));
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Uploaded => 'Uploaded',
            self::Parsing => 'Reading the file',
            self::AwaitingMapping => 'Waiting for the mapping',
            self::Building => 'Building',
            self::AwaitingReview => 'Waiting for review',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
            self::RolledBack => 'Rolled back',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::AwaitingMapping, self::AwaitingReview => 'warning',
            self::Completed => 'success',
            self::Failed => 'danger',
            self::RolledBack => 'gray',
            default => 'info',
        };
    }
}
