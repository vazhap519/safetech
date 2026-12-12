<?php

namespace App\Filament\Pages;

use App\Filament\Resources\B2bLeadResource;
use App\Filament\Support\NavigationGroup;
use App\Mail\B2bOutreachMail;
use App\Models\B2bLead;
use App\Support\Outreach\B2bOutreachDiagnostics;
use App\Support\Outreach\B2bOutreachTemplateStore;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Mail;
use Throwable;

class B2bOutreachSettingsPage extends Page
{
    protected static ?string $navigationLabel = 'Outreach პარამეტრები და DNS';

    protected static ?string $title = 'B2B Outreach — შაბლონები, SMTP და DNS';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope-open';

    protected static ?int $navigationSort = 51;

    protected string $view = 'filament.pages.b2b-outreach-settings';

    /** @var array<int, array{subject: string, body: string}> */
    public array $templates = [];

    public string $previewCompany = 'შპს ალფა სერვისი';

    public string $previewCategory = 'საწყობი';

    public int $previewStep = 0;

    public string $testRecipient = '';

    public string $selectedProvider = 'zoho';

    public string $dkimSelector = '';

    private bool $forceDnsRefresh = false;

    public static function canAccess(): bool
    {
        return B2bLeadResource::canViewAny();
    }

    public function mount(): void
    {
        $this->loadTemplates();
        $this->testRecipient = (string) (auth()->user()?->email ?? config('outreach.from_address', ''));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('leads')
                ->label('B2B ლიდების სია')
                ->icon('heroicon-o-users')
                ->color('gray')
                ->url(fn (): string => B2bLeadResource::getUrl()),
        ];
    }

    public function loadTemplates(): void
    {
        $this->templates = app(B2bOutreachTemplateStore::class)->allForEditor();
    }

    public function saveTemplates(B2bOutreachTemplateStore $store): void
    {
        $rules = [];
        foreach (range(0, 3) as $step) {
            $rules["templates.{$step}.subject"] = ['required', 'string', 'max:200'];
            $rules["templates.{$step}.body"] = ['required', 'string', 'max:5000'];
        }

        $this->validate($rules);

        $store->saveAll($this->templates);
        $this->loadTemplates();

        Notification::make()
            ->title('Outreach შაბლონები შენახულია')
            ->body('შენახული Plain-Text ტექსტები გამოიყენება მომდევნო გაგზავნებისთვის.')
            ->success()
            ->send();
    }

    public function resetTemplates(B2bOutreachTemplateStore $store): void
    {
        $store->resetAll();
        $this->loadTemplates();

        Notification::make()
            ->title('შაბლონები აღდგა სტანდარტულ ტექსტებზე')
            ->success()
            ->send();
    }

    public function refreshDiagnostics(): void
    {
        $this->forceDnsRefresh = true;

        Notification::make()
            ->title('SMTP და DNS დიაგნოსტიკა განახლდა')
            ->success()
            ->send();
    }

    public function sendTestEmail(): void
    {
        $this->validate([
            'testRecipient' => ['required', 'email:rfc', 'max:190'],
            'previewCompany' => ['required', 'string', 'max:180'],
            'previewCategory' => ['nullable', 'string', 'max:120'],
            'previewStep' => ['required', 'integer', 'min:0', 'max:3'],
        ]);

        $step = max(0, min(3, (int) $this->previewStep));
        $lead = new B2bLead([
            'company_name' => trim($this->previewCompany),
            'email' => trim($this->testRecipient),
            'category' => trim($this->previewCategory) !== '' ? trim($this->previewCategory) : null,
            'step' => $step,
            'status' => B2bLead::STATUS_ACTIVE,
        ]);

        $mailable = new B2bOutreachMail($lead, $step);
        $configuredMailer = config('outreach.mailer');

        try {
            if (is_string($configuredMailer) && trim($configuredMailer) !== '') {
                Mail::mailer(trim($configuredMailer))->to(trim($this->testRecipient))->send($mailable);
            } else {
                Mail::to(trim($this->testRecipient))->send($mailable);
            }

            Notification::make()
                ->title("სატესტო წერილი (ეტაპი {$step}) გაიგზავნა: {$this->testRecipient}")
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('სატესტო წერილის გაგზავნა ვერ შესრულდა')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getDiagnosticsProperty(): array
    {
        $result = app(B2bOutreachDiagnostics::class)->inspect(
            $this->forceDnsRefresh,
            $this->selectedProvider,
            $this->dkimSelector,
        );
        $this->forceDnsRefresh = false;

        return $result;
    }

    /**
     * @return array<int, string>
     */
    public function getStepLabelsProperty(): array
    {
        return B2bOutreachTemplateStore::stepLabels();
    }

    /**
     * @return array<int, bool>
     */
    public function getCustomStepMapProperty(): array
    {
        return app(B2bOutreachTemplateStore::class)->customStatusMap();
    }

    /**
     * @return array{subject: string, body: string}
     */
    public function getPreviewProperty(): array
    {
        $step = max(0, min(3, (int) $this->previewStep));
        $defaults = B2bOutreachTemplateStore::defaults()[$step];
        $entry = $this->templates[$step] ?? $this->templates[(string) $step] ?? $defaults;

        $subjectTemplate = (string) ($entry['subject'] ?? $defaults['subject']);
        $bodyTemplate = (string) ($entry['body'] ?? $defaults['body']);

        return [
            'subject' => B2bOutreachTemplateStore::interpolate(
                $subjectTemplate,
                $this->previewCompany !== '' ? $this->previewCompany : 'შპს ალფა სერვისი',
                $this->previewCategory,
            ),
            'body' => B2bOutreachTemplateStore::interpolate(
                $bodyTemplate,
                $this->previewCompany !== '' ? $this->previewCompany : 'შპს ალფა სერვისი',
                $this->previewCategory,
            ),
        ];
    }
}
