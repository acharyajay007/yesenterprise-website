<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ManagePages;
use App\Filament\Schemas\LocalizedFields;
use App\Filament\Schemas\SeoFields;
use App\Models\Page;
use App\Services\Seo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Pages & banners';

    protected static string|\UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Page workspace')->persistTabInQueryString()->columnSpanFull()->tabs([
                    Tab::make('Publishing')->icon(Heroicon::OutlinedDocumentText)->schema([
                        TextInput::make('slug')->required()->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->maxLength(150)->unique(ignoreRecord: true)->disabled(fn (?Page $record) => $record !== null)->dehydrated(fn (?Page $record) => $record === null)
                            ->helperText('Existing page URLs are preserved. New pages use /{language}/pages/{slug}.'),
                        Toggle::make('published')->default(false)->helperText('New pages start as drafts. Existing built-in pages stay available.'),
                        Toggle::make('show_in_navigation')->label('Show link in website navigation')->default(false),
                    ]),
                    Tab::make('Content & languages')->icon(Heroicon::OutlinedLanguage)->schema([
                        ...LocalizedFields::sections(['title', 'description', 'seo_description']),
                        ...array_map(fn ($section) => $section->visible(fn (?Page $record) => $record?->slug === 'home'), LocalizedFields::sections(['awning_title', 'awning_body'])),
                    ]),
                    Tab::make('Media & banners')->icon(Heroicon::OutlinedPhoto)->schema([
                        FileUpload::make('hero_image')->disk('media')->directory('uploads')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)->label('Page photograph')->visible(fn (?Page $record) => $record?->slug !== 'contact'),
                        TextInput::make('hero_source_url')->label('Photograph source URL (private)')->url()->maxLength(2048)->visible(fn (?Page $record) => $record?->slug !== 'contact'),
                        Toggle::make('media_approved')->helperText('Confirm publication rights before enabling.'),
                        Repeater::make('hero_banners')
                            ->label('Homepage category banners')
                            ->helperText('Use original HD images of at least 1920 x 1080. Supplier scenes illustrate applications, not Yes Enterprise customer work or an exact product model. Sources and approval notices stay private. Confirm rights and category suitability before approval.')
                            ->visible(fn (?Page $record) => $record?->slug === 'home')
                            ->maxItems(count(config('website.categories')))
                            ->collapsed()
                            ->itemLabel(fn (array $state): string => __($state['category'] ?? 'photos.featured'))
                            ->schema([
                                Select::make('category')->options(collect(config('website.categories'))->mapWithKeys(fn (string $category): array => [$category => __($category)])->all())->required()->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                FileUpload::make('image_path')->label('HD banner photograph')->disk('media')->directory('uploads/banners')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)->required(),
                                TextInput::make('source_url')->label('Source URL (private)')->url()->maxLength(2048),
                                Toggle::make('media_approved')->helperText('Confirm publication rights and category suitability before enabling.'),
                            ]),
                    ]),
                    Tab::make('SEO & sharing')->icon(Heroicon::OutlinedMagnifyingGlass)->schema(SeoFields::sections()),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Page $record): string => static::getUrl('edit', ['record' => $record]))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('slug')->label('Page')->formatStateUsing(fn (Page $record): string => $record->text('title') ?: ucfirst($record->slug))->description(fn (Page $record): string => $record->publicUrl())->searchable(['slug', 'translations'])->wrap(),
                IconColumn::make('published')->label('Published')->boolean(),
                IconColumn::make('show_in_navigation')->label('In navigation')->boolean(),
                TextColumn::make('designs')->label('Visual design')->getStateUsing(fn (Page $record): string => collect($record->designs ?? [])->contains(fn (array $design): bool => ! empty($design['published'])) ? 'Published design' : 'Original layout')->badge(),
                TextColumn::make('updated_at')->label('Last updated')->dateTime('d M Y, H:i')->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make()->url(fn (Page $record): string => static::getUrl('edit', ['record' => $record])),
                Action::make('design')->label('Visual builder')->url(fn (Page $record) => route('editor.edit', ['page' => $record->id, 'locale' => 'en'])),
                Action::make('preview')->url(fn (Page $record) => $record->publicUrl('en'))->openUrlInNewTab(),
                Action::make('seoCheck')->label('SEO check')->action(fn (Page $record) => Notification::make()->title('SEO review')->body(implode("\n", app(Seo::class)->audit($record)))->warning()->persistent()->send()),
            ]);
    }

    public static function canCreate(): bool
    {
        return true;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePages::route('/'),
            'create' => CreatePage::route('/create'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }
}
