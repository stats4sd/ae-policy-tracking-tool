<?php

use App\Imports\Mapping\DocumentTypeMapper;
use App\Models\DocumentType;
use App\Models\ImportDocumentGroupAlias;
use Tests\Support\MappingFixtures;

beforeEach(fn () => MappingFixtures::seedReferenceData());

function typeOf(string $name, array $groups, $import): ?string
{
    $document = MappingFixtures::document($import, $name, $groups);
    app(DocumentTypeMapper::class)->map($import);

    return $document->fresh()->documentType?->name;
}

it('gives a document the type that its group is named after', function () {
    $import = MappingFixtures::import();

    expect(typeOf('A', ['KEN_Acts'], $import))->toBe('Act')
        ->and(typeOf('B', ['KEN_Policies'], $import))->toBe('Policy')
        ->and(typeOf('C', ['constitution'], $import))->toBe('Constitution')
        ->and(typeOf('D', ['Strategy or plan'], $import))->toBe('Strategy or plan');
});

it('leaves the type empty when no group matches, there is no group, or the groups disagree', function () {
    $import = MappingFixtures::import();

    expect(typeOf('A', ['KEN_Strategies, Plans and Constitution'], $import))->toBeNull()
        ->and(typeOf('B', [], $import))->toBeNull()
        ->and(typeOf('C', ['KEN_Acts', 'KEN_Policies'], $import))->toBeNull()
        // Two groups that point at the same type are no conflict.
        ->and(typeOf('D', ['KEN_Acts', 'Act'], $import))->toBe('Act')
        // One group matches, the other matches nothing.
        ->and(typeOf('E', ['KEN_Acts', 'Mixed bag'], $import))->toBe('Act');
});

it('prefers a confirmed alias to the name', function () {
    $import = MappingFixtures::import();
    ImportDocumentGroupAlias::create(['normalised_name' => 'strategy plan and constitution', 'document_type_id' => DocumentType::where('name', 'Strategy or plan')->value('id')]);
    ImportDocumentGroupAlias::create(['normalised_name' => 'act', 'document_type_id' => DocumentType::where('name', 'Other')->value('id')]);

    expect(typeOf('A', ['KEN_Strategies, Plans and Constitution'], $import))->toBe('Strategy or plan')
        ->and(typeOf('B', ['KEN_Acts'], $import))->toBe('Other');
});

it('starts from scratch each time it runs', function () {
    $import = MappingFixtures::import();
    $document = MappingFixtures::document($import, 'A', ['KEN_Acts'], ['document_type_id' => DocumentType::where('name', 'Policy')->value('id')]);

    app(DocumentTypeMapper::class)->map($import);

    expect($document->fresh()->documentType->name)->toBe('Act');
});
