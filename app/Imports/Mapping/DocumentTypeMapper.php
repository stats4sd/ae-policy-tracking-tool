<?php

namespace App\Imports\Mapping;

use App\Models\DocumentType;
use App\Models\Import;
use App\Models\ImportDocumentGroupAlias;

/**
 * Pre-fills the document type of every document of an import from its document groups (spec 6.3, Documents).
 *
 * A group is matched to a type by a confirmed alias first, then by name (`KEN_Acts` is `Act`, `KEN_Policies` is `Policy`).
 * A document whose groups point at exactly one type gets it. A document in no group, in a group that matches nothing,
 * or in groups that point at different types gets none, and the person chooses. That never blocks confirmation.
 */
class DocumentTypeMapper
{
    public function map(Import $import): void
    {
        $types = DocumentType::orderBy('id')->get()->unique(fn (DocumentType $t) => NameMatcher::groupKey($t->name))->keyBy(fn (DocumentType $t) => NameMatcher::groupKey($t->name));
        $aliases = ImportDocumentGroupAlias::orderBy('id')->get()->keyBy('normalised_name');

        foreach ($import->documents()->orderBy('id')->get() as $document) {
            $typeIds = [];
            foreach ($document->group_names ?? [] as $group) {
                $key = NameMatcher::groupKey((string) $group);
                $typeId = $aliases->has($key) ? $aliases[$key]->document_type_id : ($types->has($key) ? $types[$key]->id : null);
                if ($typeId !== null) {
                    $typeIds[$typeId] = true;
                }
            }

            $document->document_type_id = count($typeIds) === 1 ? array_key_first($typeIds) : null;
            $document->save();
        }
    }
}
