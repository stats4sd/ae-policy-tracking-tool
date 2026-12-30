<?php

use App\Imports\Atlasti\AtlastiProjectParser;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * The CFRA workbook holds the text of the Kenya quotations as the team exported them from Atlas. It is not an import
 * source, only an independent check that the text recovered from the project file is the text the coders saw
 * (spec sections 3 and 12). Runs only where the large files exist.
 */
function kenyaFiles(): ?array
{
    $dir = base_path('documents/Kenya 2026/');
    $project = $dir.'Kenya_Policy Analysis_V3 (Beatrice Adoyo (2) 2026-10-05).atlasti';
    $book = $dir.'CFRA Policy Analysis  Code Quotations for Kenya-FINAL.xlsx';

    return is_file($project) && is_file($book) ? [$project, $book] : null;
}

it('recovers the text of the Kenya quotations that the CFRA workbook holds', function () {
    [$project, $book] = kenyaFiles() ?? $this->markTestSkipped('The Kenya project and CFRA workbook are not available.');

    $mine = [];
    foreach ((new AtlastiProjectParser)->parse($project)->quotations as $q) {
        $mine[$q->sourceRef] = $q;
    }

    $reader = IOFactory::createReaderForFile($book);
    $reader->setReadDataOnly(true);
    $reader->setLoadSheetsOnly('Consolidated');
    $sheet = $reader->load($book)->getActiveSheet();
    $rows = $sheet->rangeToArray('A2:G'.$sheet->getHighestRow(), null, false, false);

    $norm = fn ($s) => trim(preg_replace('/\s+/u', ' ', (string) $s));
    $noSpace = fn ($s) => preg_replace('/\s+/u', '', (string) $s);

    $identical = 0;       // same text, ignoring differences in white space (line breaks, spacing at page joins)
    $differing = [];
    $missing = [];
    $pageMismatch = [];
    $seen = [];

    foreach ($rows as $row) {
        [$id, , , $text, , , $reference] = $row;
        // Excel turned some IDs such as "87:3" into times; those cannot be matched and are skipped.
        if (! is_string($id) || ! preg_match('/^\d+:\d+$/', $id) || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;

        if (! isset($mine[$id])) {
            $missing[] = $id;

            continue;
        }
        $q = $mine[$id];
        if ($noSpace($text) === $noSpace($q->text)) {
            $identical++;
        } else {
            $differing[] = $id;
        }
        // "10 - 11" is start and end page. Excel turned some into dates, which are numbers here: skip those.
        if (is_string($reference) && preg_match('/^(\d+) - (\d+)$/', $reference, $m) && ((int) $m[1] !== $q->startPage || (int) $m[2] !== $q->endPage)) {
            $pageMismatch[] = $id;
        }
    }

    // 2,078 identical is the figure the spec reports (1,842 single page + 236 cross page).
    expect($identical)->toBe(2078)
        ->and($pageMismatch)->toBe([])
        // Quotations in the workbook that are not coded in this project file any more (the workbook is an earlier export).
        ->and($missing)->toEqualCanonicalizing(['85:594', '57:287']);

    // The rest differ only by the bullet glyph (the workbook shows a symbol-font character, the PLUT file a private-use
    // character) or because the workbook text was shortened by hand. Listed so that any change shows up.
    sort($differing);
    $expected = ['53:466', '65:71', '65:91', '81:60', '81:61', '81:62', '81:63', '81:64', '81:66', '83:70', '83:71', '84:614', '84:615'];
    sort($expected);
    expect($differing)->toBe($expected);
});
