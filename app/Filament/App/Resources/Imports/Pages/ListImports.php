<?php

namespace App\Filament\App\Resources\Imports\Pages;

use App\Filament\App\Resources\Imports\ImportResource;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;

class ListImports extends ListRecords
{
    protected static string $resource = ImportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label('Upload a project file')
                ->icon('heroicon-o-arrow-up-tray')
                ->authorize(fn (): bool => ImportResource::userCanManage())
                ->modalHeading('Upload a project file')
                ->modalContent(fn () => view('filament.imports.upload', ['assessmentId' => Filament::getTenant()?->getKey()]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),
        ];
    }
}
