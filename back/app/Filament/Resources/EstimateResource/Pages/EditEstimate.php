<?php

namespace App\Filament\Resources\EstimateResource\Pages;

use App\Filament\Resources\EstimateResource;
use App\Jobs\SendEstimateInvoiceEmail;
use App\Models\Estimate;
use App\Models\EstimateEmailDelivery;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditEstimate extends EditRecord
{
    protected static string $resource = EstimateResource::class;

    #[Locked]
    public ?string $loadedInvoiceRevision = null;

    protected function afterFill(): void
    {
        $this->loadedInvoiceRevision = $this->record->invoiceRevision();
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $record->getConnection()->transaction(function () use ($record, $data) {
            $current = Estimate::query()->lockForUpdate()->findOrFail($record->getKey());
            if ($current->invoiceRevision() !== $this->loadedInvoiceRevision) {
                throw ValidationException::withMessages([
                    'data.payment_status' => 'ინვოისი შეიცვალა. განაახლეთ გვერდი და გადაამოწმეთ მონაცემები.',
                ]);
            }

            parent::handleRecordUpdate($record, $data);
            $record->refresh();
            $this->loadedInvoiceRevision = $record->invoiceRevision();
            $this->data['payment_status'] = $record->payment_status;

            return $record;
        });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('PDF შეთავაზება')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(fn (): string => route('admin.estimates.pdf', $this->record))
                ->openUrlInNewTab(),
            Action::make('sendInvoice')
                ->label('ინვოისის ელფოსტით გაგზავნა')
                ->icon('heroicon-o-envelope')
                ->visible(fn (): bool => $this->record->payment_status !== 'cancelled')
                ->schema([
                    TextInput::make('recipient_email')
                        ->label('მიმღების ელფოსტა')
                        ->email()
                        ->required(),
                ])
                ->fillForm(fn (): array => ['recipient_email' => $this->record->email])
                ->authorize('update')
                ->action(function (array $data): void {
                    if ($this->record->invoiceRevision() !== $this->loadedInvoiceRevision) {
                        Notification::make()->title('ინვოისი შეიცვალა. განაახლეთ გვერდი და გადაამოწმეთ მიმღები.')->danger()->send();

                        return;
                    }
                    if ($this->record->hasInvalidInvoice()) {
                        Notification::make()->title(Estimate::RETAIL_WARNING)->danger()->send();

                        return;
                    }

                    $delivery = EstimateEmailDelivery::query()->create([
                        'estimate_id' => $this->record->getKey(),
                        'recipient_email' => $data['recipient_email'],
                        'status' => 'pending',
                        'created_by' => auth()->id(),
                    ]);
                    SendEstimateInvoiceEmail::dispatch($delivery->getKey(), $this->loadedInvoiceRevision, $delivery->recipient_email);
                    Notification::make()
                        ->title('ინვოისი გაგზავნის რიგში დაემატა')
                        ->body($data['recipient_email'])
                        ->success()
                        ->send();
                }),
            Action::make('cancelInvoice')
                ->label('ინვოისის გაუქმება')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->record->payment_status !== 'cancelled')
                ->schema([
                    Textarea::make('reason')
                        ->label('გაუქმების მიზეზი')
                        ->required()
                        ->rows(4),
                ])
                ->requiresConfirmation()
                ->modalDescription('დარჩენილ თანხაზე შეიქმნება კრედიტ-ნოტა. გადახდების ისტორია არ წაიშლება.')
                ->authorize('update')
                ->action(function (array $data): void {
                    $this->record->cancelWithCreditNote($data['reason'], auth()->id());

                    Notification::make()
                        ->title('ინვოისი გაუქმებულია')
                        ->body('გადახდების ისტორია შენარჩუნდა და დარჩენილ თანხაზე კრედიტ-ნოტა შეიქმნა.')
                        ->success()
                        ->send();
                }),
            DeleteAction::make()
                ->visible(fn (): bool => ! $this->record->hasInvoiceHistory())
                ->failureNotificationTitle('ინვოისი არ წაიშალა. განაახლეთ გვერდი და გადაამოწმეთ ისტორია.')
                ->label('წაშლა')
                ->requiresConfirmation(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ((bool) data_get($this->record->calculation, 'quote_engine', false)) {
            $data['final_total'] = $this->record->final_total;
            $data['vat_amount'] = $this->record->vat_amount;

            return EstimateResource::applyInvoiceFields($data);
        }

        return EstimateResource::hydrateCalculatedFields($data);
    }
}
