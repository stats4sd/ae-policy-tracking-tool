<?php

namespace App\Filament\App\Clusters\Setup\Resources\PriorityActions\Pages;

use App\Filament\App\Clusters\Setup\Resources\PriorityActions\PriorityActionResource;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;

class ListPriorityActions extends ListRecords
{
    protected static string $resource = PriorityActionResource::class;

    public function getSubheading(): ?string
    {
        return PriorityActionResource::userCanManage()
            ? 'Add, rename, renumber or delete the priority actions of this assessment. A priority action in use cannot be deleted.'
            : 'The priority actions of this assessment. Only an assessment admin can change them.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->authorize(fn (): bool => PriorityActionResource::userCanManage())
                ->modalWidth('2xl')
                // The assessment comes from the current tenant, never from the form.
                ->mutateDataUsing(fn (array $data): array => [...$data, 'assessment_id' => Filament::getTenant()->getKey()]),
        ];
    }
}
