<?php

namespace App\Filament\Resources\SeoSettings;

use App\Filament\Resources\SeoSettings\Pages\ManageSeoSettings;
use App\Models\SeoSetting;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SeoSettingResource extends Resource
{
    protected static ?string $model = SeoSetting::class;

    protected static ?string $navigationLabel = 'Global SEO';

    protected static string|\UnitEnum|null $navigationGroup = 'Search & SEO';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Site SEO')->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('Search & indexing')->schema([
                    TextInput::make('title_suffix')->required()->maxLength(100),
                    Toggle::make('allow_indexing')->helperText('Production must also have WEBSITE_INDEXABLE=true. This switch cannot override the staging/development noindex setting.'),
                ]),
                Tab::make('Social sharing')->schema([
                    FileUpload::make('social_image')->disk('media')->directory('uploads/seo')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)->helperText('Default sharing image; upload only with publication rights.'),
                ]),
                Tab::make('Search console verification')->schema([
                    TextInput::make('google_verification')->label('Google Search Console verification token')->maxLength(200)->helperText('Token only, not an HTML tag.'),
                    TextInput::make('bing_verification')->label('Bing verification token')->maxLength(200),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title_suffix'), TextColumn::make('updated_at')->dateTime()])
            ->recordActions([EditAction::make()->slideOver()]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageSeoSettings::route('/')];
    }
}
