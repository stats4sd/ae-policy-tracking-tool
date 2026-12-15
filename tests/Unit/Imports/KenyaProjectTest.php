<?php

use App\Imports\Atlasti\AtlastiProjectParser;

/**
 * Acceptance numbers for the real Kenya project (spec sections 3 and 12). The file is large and not in git, so
 * these tests run only where it exists. Set KENYA_ATLASTI to another path to use a different copy.
 */
function kenyaPath(): ?string
{
    $path = getenv('KENYA_ATLASTI') ?: base_path('documents/Kenya 2026/Kenya_Policy Analysis_V3 (Beatrice Adoyo (2) 2026-10-05).atlasti');

    return is_file($path) ? $path : null;
}

it('parses the Kenya project to the numbers in the spec', function () {
    $path = kenyaPath() ?? $this->markTestSkipped('The Kenya project file is not available.');
    $p = (new AtlastiProjectParser)->parse($path);

    $distinct = collect($p->documents)->pluck('contentHash')->unique()->count();
    $groups = collect($p->documents)->flatMap(fn ($d) => $d->groups)->countBy()->all();

    expect($p->documents)->toHaveCount(86)
        ->and($distinct)->toBe(85)
        ->and(collect($p->documents)->sum('pageCount'))->toBe(6032)
        ->and($p->facts['text_file_pages'])->toBe(5975)
        ->and($groups)->toBe(['KEN_Acts' => 38, 'KEN_Policies' => 19, 'KEN_Strategies, Plans and Constitution' => 29])
        ->and($p->codes)->toHaveCount(29)
        ->and($p->quotations)->toHaveCount(2678)
        ->and($p->uncodedQuotationCount)->toBe(1987)
        ->and($p->codings)->toHaveCount(5653)
        ->and($p->unsupportedQuotations)->toBe([])
        ->and($p->warnings)->toBe([])
        ->and(collect($p->quotations)->filter->spansPages()->count())->toBe(300)
        ->and(collect($p->quotations)->filter(fn ($q) => $q->endPage - $q->startPage >= 2)->count())->toBe(10)
        ->and(collect($p->quotations)->whereNotNull('comment')->count())->toBe(14)
        ->and(collect($p->documents)->where('pageCount', 0)->pluck('name')->all())->toBe(['National Agrifood systems Investment Plan (NASIP) 2026-2027'])
        ->and(serialize($p))->not->toContain('f76ec07d2b20139fa4225daf');
});
