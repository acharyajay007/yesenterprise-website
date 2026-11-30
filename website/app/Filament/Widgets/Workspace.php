<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\GalleryImages\GalleryImageResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Redirects\RedirectResource;
use App\Filament\Resources\SeoSettings\SeoSettingResource;
use App\Filament\Resources\Submissions\SubmissionResource;
use App\Models\Page;
use App\Models\Product;
use App\Models\Submission;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

class Workspace extends Widget
{
    protected string $view = 'filament.widgets.workspace';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    public function shortcuts(): array
    {
        return [
            ['title' => 'Products', 'description' => 'Manage variants, related products, photos and catalogue imports.', 'icon' => 'heroicon-o-cube', 'url' => ProductResource::getUrl()],
            ['title' => 'Pages & banners', 'description' => 'Visual page builder, language drafts, revisions and page SEO.', 'icon' => 'heroicon-o-document-text', 'url' => PageResource::getUrl()],
            ['title' => 'Categories', 'description' => 'Edit multilingual category names and search metadata.', 'icon' => 'heroicon-o-tag', 'url' => CategoryResource::getUrl()],
            ['title' => 'Global SEO', 'description' => 'Search indexing, social defaults and search console verification.', 'icon' => 'heroicon-o-magnifying-glass', 'url' => SeoSettingResource::getUrl()],
            ['title' => 'Redirects', 'description' => 'Preserve old URLs with validated permanent redirects.', 'icon' => 'heroicon-o-arrow-path', 'url' => RedirectResource::getUrl()],
            ['title' => 'Photo gallery', 'description' => 'Curate material photos and awning installations.', 'icon' => 'heroicon-o-photo', 'url' => GalleryImageResource::getUrl()],
            ['title' => 'Enquiries & applications', 'description' => 'Read requests, download resumes and retry emails.', 'icon' => 'heroicon-o-inbox-stack', 'url' => SubmissionResource::getUrl()],
        ];
    }

    public function reviewQueue(): array
    {
        return [
            ['title' => 'Draft products', 'count' => Product::where('published', false)->count(), 'description' => 'Review content before making it public.', 'url' => ProductResource::getUrl(parameters: ['activeTab' => 'drafts'])],
            ['title' => 'Photos awaiting approval', 'count' => Product::whereNotNull('image_path')->where('media_approved', false)->count(), 'description' => 'Confirm publication rights and photo accuracy.', 'url' => ProductResource::getUrl(parameters: ['tableFilters' => ['photography' => ['value' => 'approval']]])],
            ['title' => 'Pending email delivery', 'count' => Submission::where('delivery_status', 'pending')->count(), 'description' => 'Requests are saved. Review delivery and retry.', 'url' => SubmissionResource::getUrl(parameters: ['tableFilters' => ['delivery_status' => ['value' => 'pending']]])],
        ];
    }

    public function recentContent(): Collection
    {
        return Product::latest('updated_at')->limit(4)->get()->map(fn (Product $product): array => [
            'title' => $product->text('title') ?: $product->slug, 'type' => 'Product', 'published' => $product->published,
            'updated_at' => $product->updated_at, 'url' => ProductResource::getUrl('edit', ['record' => $product]),
        ])->concat(Page::latest('updated_at')->limit(4)->get()->map(fn (Page $page): array => [
            'title' => $page->text('title') ?: $page->slug, 'type' => 'Page', 'published' => $page->published,
            'updated_at' => $page->updated_at, 'url' => PageResource::getUrl('edit', ['record' => $page]),
        ]))->sortByDesc('updated_at')->take(5);
    }
}
