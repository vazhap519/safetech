<?php

namespace App\Filament\Widgets;

use App\Models\LocalServiceLanding;
use App\Support\Analytics\LocalLandingAnalytics;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;

class LocalLandingPerformanceTable extends TableWidget
{
    protected static ?string $heading = 'Local SEO გვერდები — კონვერსიის შედეგები';

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    /** @var array<int, array<string, int|float>> */
    private array $analyticsCache = [];

    public function table(Table $table): Table
    {
        return $table
            ->query(
                LocalServiceLanding::query()
                    ->with('service')
                    ->withCount('publicProjects as published_projects_count')
                    ->publiclyVisible(),
            )
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('service.name')
                    ->label('სერვისი')
                    ->searchable(),
                Tables\Columns\TextColumn::make('location_name')
                    ->label('ლოკაცია')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('indexing_status')
                    ->label('ინდექსირების ნებართვა')
                    ->getStateUsing(fn (LocalServiceLanding $record): string => $record->noindex ? 'Noindex' : 'Allowed')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Allowed' ? 'success' : 'warning')
                    ->tooltip('Allowed ნიშნავს, რომ CMS არ კრძალავს ინდექსირებას; Google-ში რეალური ინდექსირება მხოლოდ Search Console-ით დასტურდება.'),
                Tables\Columns\TextColumn::make('published_projects_count')
                    ->label('რეალური პროექტები')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('unique_local_viewers')
                    ->label('უნიკალური ნახვები')
                    ->getStateUsing(fn (LocalServiceLanding $record): int => (int) $this->analytics($record)['unique_viewers'])
                    ->numeric(),
                Tables\Columns\TextColumn::make('consultation_opens')
                    ->label('კონსულტაცია')
                    ->getStateUsing(fn (LocalServiceLanding $record): int => (int) $this->analytics($record)['consultation_opens'])
                    ->numeric(),
                Tables\Columns\TextColumn::make('whatsapp_clicks')
                    ->label('WhatsApp')
                    ->getStateUsing(fn (LocalServiceLanding $record): int => (int) $this->analytics($record)['whatsapp_clicks'])
                    ->numeric(),
                Tables\Columns\TextColumn::make('leads')
                    ->label('Analytics ლიდის მოვლენები')
                    ->getStateUsing(fn (LocalServiceLanding $record): int => (int) $this->analytics($record)['leads'])
                    ->numeric(),
                Tables\Columns\TextColumn::make('lead_conversion_rate')
                    ->label('Tracked Lead CVR')
                    ->getStateUsing(fn (LocalServiceLanding $record): float => (float) $this->analytics($record)['lead_conversion_rate'])
                    ->suffix('%')
                    ->tooltip('ბრაუზერის analytics მოვლენების შეფარდება უნიკალურ ვიზიტორებთან; რეალური ContactLead ჩანაწერების რაოდენობა არ არის')
                    ->badge()
                    ->color(fn (float $state): string => match (true) {
                        $state >= 5 => 'success',
                        $state > 0 => 'info',
                        default => 'gray',
                    }),
            ])
            ->emptyStateHeading('Local SEO გვერდები ჯერ არ არის გამოქვეყნებული')
            ->emptyStateDescription('შექმენით პირველი ხარისხიანი ქალაქი + სერვისი გვერდი და დატოვეთ noindex, სანამ კონტენტი სრულად არ დასრულდება.')
            ->paginated([10, 25, 50]);
    }

    /** @return array<string, int|float> */
    private function analytics(LocalServiceLanding $landing): array
    {
        if (! array_key_exists((int) $landing->id, $this->analyticsCache)) {
            $records = $this->getTableRecords();
            if ($records instanceof Paginator || $records instanceof CursorPaginator) {
                $records = $records->items();
            }

            $batch = app(LocalLandingAnalytics::class)->summarizeMany($records);
            $this->analyticsCache += $batch;
        }

        return $this->analyticsCache[(int) $landing->id] ??= app(LocalLandingAnalytics::class)
            ->summary($landing);
    }
}
