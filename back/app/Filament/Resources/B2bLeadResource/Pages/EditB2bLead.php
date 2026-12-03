<?php

namespace App\Filament\Resources\B2bLeadResource\Pages;

use App\Filament\Resources\B2bLeadResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditB2bLead extends EditRecord
{
    protected static string $resource = B2bLeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('წაშლა'),
        ];
    }
}
