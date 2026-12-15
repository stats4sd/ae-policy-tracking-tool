<?php

namespace App\Enums;

enum ImportQuotationStatus: string
{
    case Pending = 'pending';
    case Built = 'built';
    case NeedsReview = 'needs_review';
    case Resolved = 'resolved';
    case Skipped = 'skipped';
}
