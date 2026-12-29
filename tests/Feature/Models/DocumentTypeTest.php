<?php

use App\Models\DocumentType;
use App\Models\PolicyDocument;
use Database\Seeders\DocumentTypesTableSeeder;

it('seeds the proposed document types without duplicating them', function () {
    $this->seed(DocumentTypesTableSeeder::class);
    $this->seed(DocumentTypesTableSeeder::class);

    expect(DocumentType::orderBy('name')->pluck('name')->all())
        ->toBe(['Act', 'Constitution', 'Other', 'Policy', 'Strategy or plan']);
});

it('links a policy document to a type, which is optional', function () {
    $type = DocumentType::factory()->create(['name' => 'Act']);
    $typed = PolicyDocument::factory()->create(['document_type_id' => $type->id]);
    $untyped = PolicyDocument::factory()->create();

    expect($typed->documentType->name)->toBe('Act')
        ->and($untyped->documentType)->toBeNull()
        ->and($type->policyDocuments)->toHaveCount(1);
});

it('keeps documents when their type is deleted', function () {
    $type = DocumentType::factory()->create();
    $document = PolicyDocument::factory()->create(['document_type_id' => $type->id]);

    $type->delete();

    expect($document->fresh()->document_type_id)->toBeNull();
});
