<?php

namespace App\Filament\Resources\SiteSettingResource\Pages;

use App\Filament\Concerns\HasAiContentGenerator;
use App\Filament\Resources\SiteSettingResource;
use App\Filament\Support\ManagedPageTranslationFields;
use App\Support\SiteSettingValueNormalizer;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSiteSetting extends EditRecord
{
    use HasAiContentGenerator;

    protected static string $resource = SiteSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->aiContentAction(),
            DeleteAction::make()
                ->label('წაშლა')
                ->requiresConfirmation(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (is_string($data['key'] ?? null)) {
            $data['value'] = SiteSettingValueNormalizer::normalize(
                $data['key'],
                $data['value'] ?? [],
            );
        }

        if (($data['key'] ?? null) === 'contact') {
            $rows = $data['value']['phone_labels'];
            $main = array_shift($rows);
            foreach (['label', 'label_en', 'label_ru'] as $field) {
                $data['value']['phone_'.$field] = $main[$field] ?? '';
            }
            $data['value']['phones'] = $rows;
            unset($data['value']['phone_labels']);
        }

        return ManagedPageTranslationFields::hydrate($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = ManagedPageTranslationFields::dehydrate($data);

        if (is_string($data['key'] ?? null)) {
            $data['value'] = SiteSettingValueNormalizer::normalize(
                $data['key'],
                $data['value'] ?? [],
            );
        }

        return $data;
    }
}
