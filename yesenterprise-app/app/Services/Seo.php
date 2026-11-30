<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\SeoSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Seo
{
    public function metadata(?Model $record, string $title, string $description, bool $preview = false): array
    {
        $settings = SeoSetting::firstOrFail();
        $locale = app()->getLocale();
        $seo = $record?->seo[$locale] ?? [];
        $parameters = request()->route()?->parameters() ?? [];
        $route = request()->route()?->getName();
        $canonical = $route && ! $preview ? route($route, $parameters) : url()->current();
        if ($record instanceof Category) {
            $canonical = route('category', ['locale' => $locale, 'category' => $record->slug]);
        }
        if (in_array($route, ['catalogue', 'category'], true) && request()->integer('page') > 1 && count(request()->query()) === 1) {
            $canonical .= '?page='.request()->integer('page');
        }
        if (! empty($seo['canonical_path']) && preg_match('~^/(?:en|gu|hi)(?:/[a-zA-Z0-9/_-]*)?$~D', $seo['canonical_path'])) {
            $canonical = url($seo['canonical_path']);
        }
        $index = config('website.indexable') && $settings->allow_indexing && ! $preview
            && ! ($seo['noindex'] ?? false) && (! request()->query() || (in_array($route, ['catalogue', 'category'], true)
                && array_keys(request()->query()) === ['page']));
        $robots = [$index ? 'index' : 'noindex', ($preview || ($seo['nofollow'] ?? false)) ? 'nofollow' : 'follow'];
        if ($seo['noimageindex'] ?? false) {
            $robots[] = 'noimageindex';
        }
        $robots[] = 'max-image-preview:large';
        $robots[] = 'max-snippet:'.(in_array((string) ($seo['max_snippet'] ?? '-1'), ['-1', '0', '160'], true) ? $seo['max_snippet'] ?? '-1' : '-1');
        if ($record instanceof Category) {
            $title = __('products.category_title', ['name' => $record->text('title')]);
            $description = Str::limit($record->text('description') ?: __('merchandising.descriptions.'.$record->slug), 160, '');
        }
        $title = trim($seo['title'] ?? '') ?: $title;
        if ($record instanceof Product && empty($seo['title']) && mb_strlen($title) < 25) {
            $title .= ' - '.($title === __($record->category) ? __('products.range') : __($record->category));
        }
        if (in_array($route, ['catalogue', 'category'], true) && request()->integer('page') > 1) {
            $title .= ' - '.__('products.page', ['page' => request()->integer('page')]);
        }
        $title .= ' | '.$settings->title_suffix;
        $description = strip_tags(trim($seo['description'] ?? '') ?: $description);
        $imagePath = $seo['social_image'] ?? $settings->social_image;
        $image = $imagePath ? Storage::disk('media')->url($imagePath) : ($record instanceof Product ? $record->imageUrl() : null);
        $faqs = array_values(array_filter($seo['faqs'] ?? [], fn (array $item) => ! empty($item['question']) && ! empty($item['answer'])));
        $schemas = [];
        if ($record instanceof Product) {
            $schema = ['@context' => 'https://schema.org', '@type' => 'Product', '@id' => $canonical.'#product', 'name' => $record->text('title'),
                'description' => $record->text('description'), 'url' => $canonical, 'category' => __($record->category)];
            if ($record->brand) {
                $schema['brand'] = ['@type' => 'Brand', 'name' => $record->brand];
            }
            if ($images = $record->galleryImages()) {
                $schema['image'] = array_column($images, 'url');
            }
            $schema['additionalProperty'] = array_map(fn (array $item) => ['@type' => 'PropertyValue',
                'name' => __($item['label']), 'value' => str_starts_with($item['value'], '@') ? __(substr($item['value'], 1)) : $item['value']], $record->publicSpecifications());
            $schemas[] = $schema;
        } else {
            $type = in_array($seo['schema_type'] ?? '', ['WebPage', 'AboutPage', 'ContactPage', 'FAQPage'], true) ? $seo['schema_type'] : 'WebPage';
            if ($type === 'FAQPage' && ! $faqs) {
                $type = 'WebPage';
            }
            $schema = ['@context' => 'https://schema.org', '@type' => $type, 'name' => $title,
                'description' => $description, 'url' => $canonical, 'inLanguage' => $locale];
            if ($type === 'FAQPage') {
                $schema['mainEntity'] = array_map(fn (array $item) => ['@type' => 'Question', 'name' => $item['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['answer']]], $faqs);
            }
            $schemas[] = $schema;
        }
        if ($record instanceof Product || $record instanceof Page || $record instanceof Category) {
            $breadcrumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => __('home'), 'item' => route('home', ['locale' => $locale])]];
            if ($record instanceof Product) {
                $breadcrumbs[] = ['@type' => 'ListItem', 'position' => 2, 'name' => __($record->category),
                    'item' => route('category', ['locale' => $locale, 'category' => $record->category])];
            }
            if ($canonical !== route('home', ['locale' => $locale])) {
                $breadcrumbs[] = ['@type' => 'ListItem', 'position' => count($breadcrumbs) + 1, 'name' => $record->text('title'), 'item' => $canonical];
            }
            $schemas[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $breadcrumbs];
        }

        return compact('title', 'description', 'canonical', 'robots', 'image', 'schemas', 'faqs', 'settings')
            + ['alternates' => $preview ? [] : $this->alternates($record),
                'socialTitle' => trim($seo['social_title'] ?? '') ?: $title,
                'socialDescription' => trim($seo['social_description'] ?? '') ?: $description,
                'imageAlt' => $seo['image_alt'] ?? $title];
    }

    public function alternates(?Model $record): array
    {
        $route = request()->route()?->getName();
        if (! $route || ! $this->indexable($record, app()->getLocale())) {
            return [];
        }
        $parameters = request()->route()->parameters();
        if ($record instanceof Category) {
            $route = 'category';
            $parameters = ['category' => $record->slug];
        }
        $alternates = [];
        foreach (config('website.locales') as $locale) {
            if (! $this->indexable($record, $locale)) {
                continue;
            }
            $url = route($route, array_merge($parameters, ['locale' => $locale]));
            if (in_array($route, ['catalogue', 'category'], true) && array_keys(request()->query()) === ['page'] && request()->integer('page') > 1) {
                $url .= '?page='.request()->integer('page');
            }
            $alternates[$locale] = $url;
        }
        if (isset($alternates[config('website.default_locale')])) {
            $alternates['x-default'] = $alternates[config('website.default_locale')];
        }

        return $alternates;
    }

    public function indexable(?Model $record, string $locale): bool
    {
        return ! ($record?->seo[$locale]['noindex'] ?? false) && empty($record?->seo[$locale]['canonical_path']);
    }

    public function audit(Model $record): array
    {
        $warnings = [];
        foreach (config('website.locales') as $locale) {
            $seo = $record->seo[$locale] ?? [];
            $title = $seo['title'] ?? $record->translations[$locale]['title'] ?? '';
            $description = $seo['description'] ?? $record->translations[$locale]['seo_description'] ?? '';
            if (mb_strlen($title) < 15 || mb_strlen($title) > 65) {
                $warnings[] = strtoupper($locale).': review the search title length (suggested 15-65 characters).';
            }
            if (mb_strlen($description) < 50 || mb_strlen($description) > 170) {
                $warnings[] = strtoupper($locale).': review the description length (suggested 50-170 characters).';
            }
            if ($seo['noindex'] ?? false) {
                $warnings[] = strtoupper($locale).': excluded from indexing.';
            }
        }

        if ($record instanceof Product) {
            $warnings = [...$warnings, ...app(ProductContent::class)->review($record)];
        }

        return $warnings ?: ['Basic metadata checks passed. This is not a search ranking guarantee.'];
    }
}
