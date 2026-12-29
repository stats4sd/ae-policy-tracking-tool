<?php

namespace App\Filament\App\Resources\Imports\RelationManagers\Concerns;

use App\Filament\App\Resources\Imports\ImportResource;
use App\Filament\App\Resources\Imports\Pages\ViewImport;
use App\Models\Import;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * Shared by the three tables of the mapping screen: who may see and change them, and how they tell each other and the
 * page that something changed.
 */
trait ChangesImportMapping
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $pageClass === ViewImport::class && ImportResource::userCanManage();
    }

    /** The tables sit on a "view" page, and are still editable there. */
    public function isReadOnly(): bool
    {
        return false;
    }

    /** The import as it is now in the database. */
    protected function import(): Import
    {
        /** @var Import $owner */
        $owner = $this->getOwnerRecord();

        return Import::findOrFail($owner->getKey());
    }

    /** Whether the person may change the mapping now: an admin, and the mapping is not confirmed yet. */
    protected function canChangeMapping(): bool
    {
        return ImportResource::userCanManage() && $this->import()->isMappingEditable();
    }

    /** Tells the other tables and the summary to show the new state. */
    protected function mappingChanged(): void
    {
        $this->dispatch('import-mapping-changed');
    }

    /** Another table or the page changed the mapping: nothing to do but be drawn again. */
    #[On('import-mapping-changed')]
    public function onMappingChanged(): void {}
}
