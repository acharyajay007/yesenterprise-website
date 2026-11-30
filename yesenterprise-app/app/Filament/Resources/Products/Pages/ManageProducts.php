<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\CatalogueTransfer;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ManageProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    public function getSubheading(): ?string
    {
        return 'Organize your catalogue, review publication status and open a product to manage its content, media, variants and SEO.';
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All products')->badge(Product::count()),
            'published' => Tab::make('Published')->badge(Product::published()->count())->modifyQueryUsing(fn (Builder $query) => $query->where('published', true)),
            'drafts' => Tab::make('Drafts')->badge(Product::where('published', false)->count())->modifyQueryUsing(fn (Builder $query) => $query->where('published', false)),
            'popular' => Tab::make('Popular')->modifyQueryUsing(fn (Builder $query) => $query->where('is_popular', true)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add product')->url(ProductResource::getUrl('create')),
            Action::make('export')->label('Export catalogue JSON')->url(route('catalogue.export')),
            Action::make('import')->label('Import catalogue JSON')->requiresConfirmation()
                ->modalDescription('Use an exported catalogue JSON file. Matching slugs/SKUs are updated; omitted products/variants are never deleted. Photos, SEO settings and private enquiries are not changed.')
                ->schema([FileUpload::make('file')->disk('local')->directory('catalogue-imports')->acceptedFileTypes(['application/json'])->maxSize(16384)->required()])
                ->action(function (array $data): void {
                    $path = $data['file'];
                    try {
                        $count = app(CatalogueTransfer::class)->import(Storage::disk('local')->get($path));
                        Notification::make()->title($count.' products imported')->success()->send();
                    } finally {
                        if (! Storage::disk('local')->delete($path)) {
                            Log::warning('Catalogue import temporary file could not be removed.');
                        }
                    }
                }),
        ];
    }
}
