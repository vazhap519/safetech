<?php

namespace App\Filament\Resources\ServicePackageResource\Pages;

use App\Filament\Resources\ServicePackageResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditServicePackage extends EditRecord
{
    protected static string $resource = ServicePackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recalculatePrice')
                ->label('ფასის გადათვლა')
                ->icon('heroicon-o-calculator')
                ->action(function (): void {
                    $this->record->recalculatePrice();
                    $this->refreshFormData(['display_price', 'calculated_price', 'price_complete']);
                    Notification::make()->title('ფასი გადაითვალა')->success()->send();
                }),
            DeleteAction::make(),
        ];
    }
}
