<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TeamMemberResource\Pages;
use App\Filament\Support\AdminIconOptions;
use App\Filament\Support\LocalizedContentFields;
use App\Filament\Support\NavigationGroup;
use App\Models\TeamMember;
use App\Support\TeamMemberSocialLinks;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TeamMemberResource extends Resource
{
    protected static ?string $model = TeamMember::class;

    protected static ?string $navigationLabel = 'გუნდი';

    protected static ?string $modelLabel = 'თანამშრომელი';

    protected static ?string $pluralModelLabel = 'გუნდის წევრები';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Content;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('თანამშრომლის ძირითადი ინფორმაცია')
                ->schema([
                    TextInput::make('first_name')->label('სახელი')->required(),
                    TextInput::make('last_name')->label('გვარი')->required(),
                    TextInput::make('position')->label('თანამდებობა')->required(),
                    SpatieMediaLibraryFileUpload::make('image')
                        ->label('ფოტო')
                        ->collection('image')
                        ->conversion('webp')
                        ->image()
                        ->imageEditor()
                        ->maxSize(10240),
                    Textarea::make('bio')->label('ბიოგრაფია'),
                    Repeater::make('socials')
                        ->label('სოციალური ბმულები')
                        ->helperText('ქსელი აირჩიეთ სიიდან — საიტზე შესაბამისი აიკონი ავტომატურად გამოჩნდება.')
                        ->schema([
                            ToggleButtons::make('network')
                                ->label('ქსელი')
                                ->options(AdminIconOptions::socials())
                                ->icons(AdminIconOptions::socialIcons())
                                ->colors(AdminIconOptions::socialColors())
                                ->tooltips(AdminIconOptions::socials())
                                ->hiddenButtonLabels()
                                ->columns(['default' => 3, 'sm' => 4, 'lg' => 6])
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                ->helperText('აირჩიეთ აიკონი, რომელიც თანამშრომლის ბარათზე გამოჩნდება.')
                                ->required()
                                ->columnSpanFull(),
                            TextInput::make('href')
                                ->label('ბმული / ელფოსტა / ნომერი')
                                ->helperText('ელფოსტა, WhatsApp და Viber შეიძლება პირდაპირი მნიშვნელობით ჩაიწეროს; სხვებისთვის გამოიყენეთ სრული ბმული.')
                                ->maxLength(2048)
                                ->required()
                                ->columnSpanFull(),
                        ])
                        ->formatStateUsing(fn (mixed $state): array => TeamMemberSocialLinks::formRows($state))
                        ->columns(1)
                        ->default([])
                        ->collapsible()
                        ->collapsed()
                        ->reorderable()
                        ->addActionLabel('სოციალური ქსელის დამატება')
                        ->itemLabel(fn (array $state): ?string => AdminIconOptions::socials()[$state['network'] ?? ''] ?? 'სოციალური ქსელი')
                        ->columnSpanFull(),
                    Toggle::make('is_active')->label('აქტიური')->default(true),
                    TextInput::make('sort_order')->label('რიგითობა')->numeric()->default(0),
                ])
                ->columns(2),

            Section::make('თანამშრომლის სერტიფიკატები')
                ->description('ატვირთეთ თანამშრომლის სერტიფიკატების სურათები. შესაძლებელია მაქსიმუმ 50 სურათის დამატება და სასურველი თანმიმდევრობით დალაგება.')
                ->schema([
                    SpatieMediaLibraryFileUpload::make('certificates')
                        ->label('სერტიფიკატების გალერია')
                        ->helperText('დაშვებულია JPG, PNG და WebP. თითოეული ფაილის მაქსიმალური ზომაა 10 MB.')
                        ->collection('certificates')
                        ->conversion('certificate-thumb')
                        ->multiple()
                        ->maxFiles(50)
                        ->appendFiles()
                        ->reorderable()
                        ->image()
                        ->imageEditor()
                        ->openable()
                        ->downloadable()
                        ->panelLayout('grid')
                        ->maxSize(10240)
                        ->columnSpanFull(),
                ]),

            Section::make('გუნდის კონტენტი 3 ენაზე')
                ->description('ფრონტი გამოიყენებს team.{id}.firstName/lastName/position/bio key-ებს.')
                ->schema([
                    ...LocalizedContentFields::inputs('firstName', 'სახელი'),
                    ...LocalizedContentFields::inputs('lastName', 'გვარი'),
                    ...LocalizedContentFields::inputs('position', 'თანამდებობა'),
                    ...LocalizedContentFields::inputs('bio', 'ბიოგრაფია', textarea: true),
                ])
                ->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('media'))
            ->columns([
                ImageColumn::make('image')
                    ->label('ფოტო')
                    ->getStateUsing(fn (TeamMember $record): ?string => $record->image)
                    ->circular(),
                TextColumn::make('first_name')->label('სახელი')->searchable(),
                TextColumn::make('last_name')->label('გვარი')->searchable(),
                TextColumn::make('position')->label('თანამდებობა'),
                IconColumn::make('is_active')->label('აქტიური')->boolean(),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->label('წაშლა')
                    ->requiresConfirmation(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('არჩეული თანამშრომლების წაშლა')
                        ->requiresConfirmation(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTeamMembers::route('/'),
            'create' => Pages\CreateTeamMember::route('/create'),
            'edit' => Pages\EditTeamMember::route('/{record}/edit'),
        ];
    }
}
