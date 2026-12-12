<?php

namespace App\Filament\Resources\TestimonialResource\Pages;

use App\Filament\Resources\ReviewInvitationResource;
use App\Filament\Resources\TestimonialResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTestimonials extends ListRecords
{
    protected static string $resource = TestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createInvitation')
                ->label('შეფასების ბმულის შექმნა')
                ->icon('heroicon-o-link')
                ->color('gray')
                ->url(fn (): string => ReviewInvitationResource::getUrl('create')),
            CreateAction::make(),
        ];
    }
}
