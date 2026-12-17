<?php

namespace Tests\Support;

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Imports\Build\PageContentReader;
use App\Imports\Contracts\ProjectParser;
use App\Imports\Data\ParsedDocument;
use App\Imports\Data\ParsedProject;
use App\Imports\ProjectParserRegistry;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\ImportDocument;
use App\Models\ImportQuotation;
use App\Models\Score;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** An import with a confirmed mapping, ready to build, and stand-ins for the PDF and the page extraction. */
final class BuildFixtures
{
    /** The platform's page content that the fake reader returns for every document. @var array<int, string> */
    public static array $platformPages = [];

    public const PAGE_ONE = "Heading of page one.\n\nThe Government shall promote agroecological practices, including crop rotation and intercropping, in all counties.\n\nOther text.";

    public const PAGE_TWO = "Farmers will receive training on soil health every year.\n\nClosing text of the second page.";

    /** Replaces the Atlas parser and the Python page reader, and the disk of the media library. */
    public static function fake(): void
    {
        self::$platformPages = [1 => self::PAGE_ONE, 2 => self::PAGE_TWO];
        Storage::fake(config('media-library.disk_name'));

        $parser = new class implements ProjectParser
        {
            public function format(): string
            {
                return 'atlasti';
            }

            public function supports(string $path): bool
            {
                return true;
            }

            public function parse(string $path): ParsedProject
            {
                throw new RuntimeException('not used');
            }

            public function openDocument(string $path, ParsedDocument $document)
            {
                $stream = fopen('php://temp', 'w+b');
                fwrite($stream, "%PDF-1.4 {$document->name}");
                rewind($stream);

                return $stream;
            }
        };
        app()->instance(ProjectParserRegistry::class, (new ProjectParserRegistry)->register($parser));

        app()->instance(PageContentReader::class, new class extends PageContentReader
        {
            public function read(string $path): array
            {
                if (str_contains((string) file_get_contents($path), 'FAILING')) {
                    throw new RuntimeException('The extraction failed.');
                }

                return array_map(fn (int $n, string $text): array => ['page' => $n, 'text' => $text, 'page_type' => 'body'], array_keys(BuildFixtures::$platformPages), BuildFixtures::$platformPages);
            }
        });
    }

    /** An import whose mapping is confirmed, with one included document of two pages. @return array{import: Import, document: ImportDocument, admin: User, action: ImportCode, action2: ImportCode, score: ImportCode, constraint: ImportCode, ignored: ImportCode} */
    public static function scenario(string $documentName = 'KEN_Test Act_2012'): array
    {
        MappingFixtures::seedReferenceData();
        // The build checks that the project file is still on the server. The parser is a stand-in, so any file will do.
        $file = tempnam(sys_get_temp_dir(), 'project-');
        $import = MappingFixtures::import(['mapping_confirmed_at' => now(), 'stored_path' => $file]);
        $admin = MappingFixtures::assessmentAdmin($import->assessment);
        $import->update(['user_id' => $admin->id]);

        $document = MappingFixtures::document($import, $documentName, [], ['page_count' => 2, 'include' => true, 'content_hash' => hash('sha256', $documentName)]);
        $document->pages()->createMany([
            ['page_number' => 1, 'source_text' => self::PAGE_ONE],
            ['page_number' => 2, 'source_text' => self::PAGE_TWO],
        ]);

        $actions = $import->assessment->priorityActions()->orderBy('id')->get();
        $action = self::code($import, 'Action one', ['target_type' => ImportCodeTarget::PriorityAction, 'priority_action_id' => $actions[0]->id]);
        $action2 = self::code($import, 'Action two', ['target_type' => ImportCodeTarget::PriorityAction, 'priority_action_id' => $actions[1]->id]);
        $score = self::code($import, 'APIIS 4_Aligned', ['target_type' => ImportCodeTarget::Score, 'score_id' => Score::where('score', 4)->first()->id]);
        $constraint = self::code($import, 'Constraint', ['target_type' => ImportCodeTarget::Constraint, 'score_id' => Score::where('group', 'constraint')->first()->id]);
        $ignored = self::code($import, 'Memo', ['target_type' => ImportCodeTarget::Ignore]);

        return compact('import', 'document', 'admin', 'action', 'action2', 'score', 'constraint', 'ignored');
    }

    private static function code(Import $import, string $name, array $attributes): ImportCode
    {
        return MappingFixtures::code($import, $name, $attributes + ['match_status' => ImportMatchStatus::Matched, 'confirmed_at' => now()]);
    }

    /** A staged quotation of the document, coded with these codes. @param list<ImportCode> $codes */
    public static function quotation(ImportDocument $document, array $codes, string $text, array $attributes = []): ImportQuotation
    {
        $quotation = ImportQuotation::factory()->create($attributes + [
            'import_document_id' => $document->id,
            'import_id' => $document->import_id,
            'text' => $text,
            'start_index' => null,
            'end_index' => null,
        ]);
        $quotation->codes()->attach(array_map(fn (ImportCode $c): int => $c->id, $codes));

        return $quotation;
    }
}
