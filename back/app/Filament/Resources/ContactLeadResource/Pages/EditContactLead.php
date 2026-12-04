<?php

namespace App\Filament\Resources\ContactLeadResource\Pages;

use App\Filament\Pages\QuoteEnginePage;
use App\Filament\Resources\ContactLeadResource;
use App\Filament\Resources\EstimateResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditContactLead extends EditRecord
{
    protected static string $resource = ContactLeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create_quote')
                ->label('შეთავაზების შექმნა')
                ->visible(fn (): bool => EstimateResource::canCreate())
                ->url(fn (): string => QuoteEnginePage::getUrl(['contact_lead' => $this->getRecord()->getKey()])),
            DeleteAction::make()
                ->label('წაშლა')
                ->requiresConfirmation(),
        ];
    }
}
