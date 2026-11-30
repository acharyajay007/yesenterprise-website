<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ManageProducts;
use App\Filament\Schemas\LocalizedFields;
use App\Filament\Schemas\SeoFields;
use App\Models\Product;
use App\Services\ProductContent;
use App\Services\Seo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Product workspace')->persistTabInQueryString()->columnSpanFull()->tabs([
                    Tab::make('Overview')->icon(Heroicon::OutlinedCube)->schema([
                        TextInput::make('slug')->required()->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true)->maxLength(150),
                        Select::make('category')->options(array_combine(config('website.categories'), config('website.categories')))->required(),
                        Select::make('brand')->options(array_combine(config('website.brands'), config('website.brands')))->nullable(),
                        Toggle::make('published')->default(false)->helperText('Show this product in the public catalogue. Preview/staging indexing remains controlled separately.'),
                        Toggle::make('is_popular')->label('Popular product')->helperText('Curated selection, not an automatic sales ranking. Published popular products appear on the homepage.'),
                        TextInput::make('popular_order')->label('Popular display order')->numeric()->integer()->minValue(0)->maxValue(4294967295)->default(0)->required()->helperText('Lower numbers appear first. The homepage shows up to eight popular products.'),
                    ])->columns(2),
                    Tab::make('Content & languages')->icon(Heroicon::OutlinedLanguage)->schema([
                        Placeholder::make('verification_follow_up')->label('Verification follow-up')
                            ->content(fn (?Product $record): string => $record
                                ? implode("\n", app(ProductContent::class)->review($record)) ?: 'No automated gaps detected. Confirm current supply before quoting.'
                                : 'Record verified specifications only. Do not invent colours, dimensions or SKUs.')->columnSpanFull(),
                        ...LocalizedFields::sections(['title', 'description', 'details', 'selection_guide', 'ordering_notes', 'seo_description', 'source_note']),
                    ]),
                    Tab::make('Media')->icon(Heroicon::OutlinedPhoto)->schema([
                        FileUpload::make('image_path')->label('Product or application photo')->disk('media')->directory('uploads')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096),
                        Select::make('image_notice')->options(array_combine(['supplierApplication', 'supplierCategory', 'supplierProduct', 'site.supplierCatalogueImage', 'merchandising.rangeImage', 'ownerCategory', 'supplied'], ['Supplier application (not exact model)', 'Supplier category (not exact model)', 'Exact supplier product image', 'Supplier catalogue image (not confirmed stock)', 'Category/application illustration (exact brand/model photo pending)', 'Owner stock (grade/brand pending)', 'Owner photo (caption pending)']))->required(),
                        TextInput::make('image_source_url')->label('Photograph source URL')->url()->maxLength(1000),
                        Select::make('image_fit')->label('Catalogue photo framing')->options([
                            'cover' => 'Fill the photograph area (applications / textures)',
                            'contain' => 'Show the complete product (rolls / packaging)',
                        ])->default('cover')->required(),
                        Toggle::make('media_approved')->helperText('Enable only after publication rights and the factual caption are confirmed.'),
                        Repeater::make('additional_images')->label('Additional product photographs')->defaultItems(0)
                            ->helperText('Drag to reorder. The primary photo stays first. Each additional photo has its own publication approval. Source/type fields remain admin-only.')
                            ->schema([
                                FileUpload::make('image_path')->label('Photograph')->disk('media')->directory('uploads')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)->required(),
                                TextInput::make('captions.en')->label('English image description')->maxLength(180),
                                TextInput::make('captions.gu')->label('Gujarati image description')->maxLength(180),
                                TextInput::make('captions.hi')->label('Hindi image description')->maxLength(180),
                                Select::make('notice')->label('Internal photo type')->options([
                                    'supplierProduct' => 'Exact supplier product',
                                    'supplierCategory' => 'Supplier material / family (not exact model)',
                                    'site.supplierCatalogueImage' => 'Supplier catalogue image (not confirmed stock)',
                                    'supplierApplication' => 'Supplier application / range',
                                    'merchandising.rangeImage' => 'Category reference (not exact brand/model)',
                                    'awning.customerPhoto' => 'Customer awning application (fabric model not established)',
                                    'supplied' => 'Owner supplied',
                                ])->default('merchandising.rangeImage')->required(),
                                TextInput::make('source_url')->label('Internal photograph source URL')->url()->maxLength(1000),
                                Toggle::make('media_approved')->default(false)->helperText('Confirm publication rights for this photograph.'),
                            ])->collapsible()->collapsed()->columnSpanFull(),
                    ])->columns(2),
                    Tab::make('Variants')->icon(Heroicon::OutlinedSquares2x2)->schema([
                        TagsInput::make('variants')->helperText('Only confirmed variant names; leave empty when unconfirmed.'),
                        Repeater::make('catalogueVariants')->relationship()->label('Structured catalogue variants')->defaultItems(0)->collapsible()->collapsed()
                            ->schema([
                                TextInput::make('sku')->label('Unique SKU')->required()->maxLength(100)->unique(ignoreRecord: true),
                                TextInput::make('name')->label('Default variant name')->required()->maxLength(150),
                                TextInput::make('translations.en.title')->label('English name')->maxLength(150),
                                TextInput::make('translations.gu.title')->label('Gujarati name')->maxLength(150),
                                TextInput::make('translations.hi.title')->label('Hindi name')->maxLength(150),
                                Repeater::make('attributes')->schema([TextInput::make('label')->required()->maxLength(150), TextInput::make('value')->required()->maxLength(250)])->columns(2),
                                FileUpload::make('image_path')->disk('media')->directory('uploads/variants')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096),
                                Toggle::make('media_approved')->helperText('Confirm image rights before enabling.'),
                                Toggle::make('published')->default(false),
                                TextInput::make('sort_order')->numeric()->integer()->minValue(0)->default(0)->required(),
                            ])->columnSpanFull(),
                    ]),
                    Tab::make('Specifications & related')->icon(Heroicon::OutlinedListBullet)->schema([
                        TextInput::make('source_url')->label('Official supplier source URL')->url()->maxLength(1000),
                        Select::make('related_product_ids')->label('Related products')->multiple()->searchable()
                            ->options(fn (?Product $record) => Product::where('id', '!=', $record?->id ?? 0)->orderBy('slug')->pluck('slug', 'id')->all()),
                        Repeater::make('specifications')->schema([
                            TextInput::make('label')->required()->maxLength(150),
                            TextInput::make('value')->required()->maxLength(250),
                        ])->columns(2)->columnSpanFull(),
                    ]),
                    Tab::make('SEO & sharing')->icon(Heroicon::OutlinedMagnifyingGlass)->schema(SeoFields::sections()),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Product $record): string => static::getUrl('edit', ['record' => $record]))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                ImageColumn::make('image_path')->disk('media')->label('Photo')->imageSize(44)->square()
                    ->extraImgAttributes(fn (Product $record): array => ['style' => 'object-fit: '.$record->image_fit]),
                TextColumn::make('slug')->label('Product')
                    ->formatStateUsing(fn (Product $record): string => $record->text('title'))
                    ->description(fn (Product $record): string => $record->slug)
                    ->searchable(['slug', 'translations'])->wrap(),
                TextColumn::make('brand')->searchable(),
                TextColumn::make('category')->formatStateUsing(fn (string $state): string => __($state))->badge(),
                IconColumn::make('published')->boolean(),
                IconColumn::make('media_approved')->boolean(),
                IconColumn::make('is_popular')->label('Popular')->boolean()->sortable(),
                TextColumn::make('content_review')->label('Content follow-up')->badge()
                    ->state(fn (Product $record): string => count(app(ProductContent::class)->review($record)).' checks')
                    ->tooltip(fn (Product $record): string => implode("\n", app(ProductContent::class)->review($record))),
                TextColumn::make('popular_order')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('image_notice')->label('Photo type')->formatStateUsing(fn (string $state) => __($state))->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')->options(array_combine(config('website.categories'), config('website.categories'))),
                Filter::make('popular')->query(fn (Builder $query) => $query->where('is_popular', true)),
                SelectFilter::make('photography')->label('Photo follow-up')->options([
                    'missing' => 'Missing photograph',
                    'reference' => 'Exact model photograph needed',
                    'approval' => 'Publication approval needed',
                ])->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                    'missing' => $query->where(fn (Builder $query) => $query->whereNull('image_path')->orWhere('image_path', '')),
                    'reference' => $query->whereNotNull('image_path')->where('image_notice', '!=', 'supplierProduct'),
                    'approval' => $query->whereNotNull('image_path')->where('media_approved', false),
                    default => $query,
                }),
            ])
            ->recordActions([
                EditAction::make()->url(fn (Product $record): string => static::getUrl('edit', ['record' => $record])),
                Action::make('preview')->url(fn (Product $record) => route('product', ['locale' => 'en', 'product' => $record]))->openUrlInNewTab()->visible(fn (Product $record) => $record->published),
                Action::make('seoCheck')->label('SEO check')->action(fn (Product $record) => Notification::make()->title('SEO review')->body(implode("\n", app(Seo::class)->audit($record)))->warning()->persistent()->send()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    BulkAction::make('publish')->requiresConfirmation()->action(fn (Collection $records) => $records->each->update(['published' => true]))->deselectRecordsAfterCompletion(),
                    BulkAction::make('unpublish')->requiresConfirmation()->action(fn (Collection $records) => $records->each->update(['published' => false]))->deselectRecordsAfterCompletion(),
                    BulkAction::make('category')->label('Change category')->schema([
                        Select::make('category')->options(fn () => array_combine(config('website.categories'), config('website.categories')))->required(),
                    ])->action(fn (Collection $records, array $data) => $records->each->update(['category' => $data['category']]))->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
