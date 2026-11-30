<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManagePages extends ListRecords
{
    protected static string $resource = PageResource::class;

    public function getSubheading(): ?string
    {
        return 'Manage page content and publication. Open an editor for languages, banners and SEO, or launch the visual builder.';
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All pages')->badge(Page::count()),
            'published' => Tab::make('Published')->modifyQueryUsing(fn (Builder $query) => $query->where('published', true)),
            'drafts' => Tab::make('Drafts')->modifyQueryUsing(fn (Builder $query) => $query->where('published', false)),
            'navigation' => Tab::make('In navigation')->modifyQueryUsing(fn (Builder $query) => $query->where('show_in_navigation', true)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add page')->url(PageResource::getUrl('create')),
        ];
    }
}
