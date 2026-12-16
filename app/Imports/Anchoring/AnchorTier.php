<?php

namespace App\Imports\Anchoring;

/** How well a quotation was located in the platform's page content (spec 7). */
enum AnchorTier: string
{
    case Exact = 'exact';
    case High = 'high';
    case Approximate = 'approximate';
    case PageOnly = 'page_only';

    /** The review flag this tier raises, or null when the position can be trusted. */
    public function flag(): ?string
    {
        return match ($this) {
            self::Approximate => 'anchor_approximate',
            self::PageOnly => 'anchor_page_only',
            default => null,
        };
    }

    /** 3 for the best, 0 for the worst. */
    public function rank(): int
    {
        return match ($this) {
            self::Exact => 3,
            self::High => 2,
            self::Approximate => 1,
            self::PageOnly => 0,
        };
    }

    public static function worse(self $a, self $b): self
    {
        return $a->rank() <= $b->rank() ? $a : $b;
    }
}
