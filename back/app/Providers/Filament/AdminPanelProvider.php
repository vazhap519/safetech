<?php

namespace App\Providers\Filament;

use App\Filament\AdminDashboard;
use App\Filament\Support\NavigationGroup;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->revealablePasswords(false)
            ->brandName('SafeTech CMS')
            ->colors(['primary' => Color::Blue])
            ->sidebarWidth('18rem')
            ->sidebarCollapsibleOnDesktop()
            ->collapsedSidebarWidth('5.5rem')
            ->maxContentWidth(Width::Full)
            ->bootUsing(function (): void {
                Repeater::configureUsing(
                    fn (Repeater $repeater): Repeater => $repeater->collapsible(),
                );

                TextInput::configureUsing(function (TextInput $input): TextInput {
                    if ($input->getName() === 'slug') {
                        $input->readOnly(fn (?Model $record): bool => $record !== null);
                    }

                    return $input;
                });
            })
            ->databaseTransactions()
            ->unsavedChangesAlerts()
            ->registerErrorNotification(
                title: fn (): string => app()->getLocale() === 'ka'
                    ? 'მოთხოვნის შესრულება ვერ მოხერხდა'
                    : 'Unable to complete the request',
                body: fn (): string => app()->getLocale() === 'ka'
                    ? 'გადაამოწმეთ, შენახულია თუ არა ცვლილებები და სცადეთ ხელახლა. თუ პრობლემა განმეორდება, დაუკავშირდით ადმინისტრატორს.'
                    : 'Check whether your changes were saved before trying again. If the problem persists, contact the administrator.',
            )
            ->broadcasting(false)
            ->databaseNotifications()
            ->databaseNotificationsPolling('5s')
            ->navigationGroups(NavigationGroup::class)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([AdminDashboard::class])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->middleware([
                EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class,
                AuthenticateSession::class, ShareErrorsFromSession::class, VerifyCsrfToken::class,
                SubstituteBindings::class, DisableBladeIconComponents::class, DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
