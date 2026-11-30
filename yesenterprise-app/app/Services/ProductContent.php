<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

class ProductContent
{
    private ?array $evidence = null;

    private ?array $baselines = null;

    public function evidence(Product $product): ?array
    {
        $this->evidence ??= json_decode(file_get_contents(database_path('seeders/data/product-evidence.json')), true, flags: JSON_THROW_ON_ERROR);

        return $this->evidence['products'][$product->slug] ?? null;
    }

    private function baseline(Product $product): ?array
    {
        if ($this->baselines === null) {
            $original = json_decode(file_get_contents(database_path('seeders/data/catalogue.json')), true, flags: JSON_THROW_ON_ERROR);
            $supplier = json_decode(file_get_contents(database_path('seeders/data/supplier-products.json')), true, flags: JSON_THROW_ON_ERROR);
            $this->baselines = [];
            foreach ($original['products'] as $row) {
                $this->baselines[$row['id']] = $row + ['original' => true];
            }
            foreach ($supplier['products'] as $row) {
                $this->baselines[$row['slug']] ??= $row + ['original' => false];
            }
        }

        return $this->baselines[$product->slug] ?? null;
    }

    public function changes(Product $product): array
    {
        $baseline = $this->baseline($product);
        $evidence = $this->evidence($product);
        if (! $baseline || ! $evidence || $product->category !== $baseline['category']
            || ($product->brand ?? '') !== ($baseline['brand'] ?? '')
            || $product->source_url !== ($baseline['original'] ? $baseline['source'] : $baseline['source_url'])) {
            return [];
        }

        $specifications = $product->specifications ?? [];
        $originalSpecs = $baseline['original']
            ? array_map(fn (array $spec) => ['label' => $spec[0], 'value' => $spec[1]], $baseline['specs'])
            : $baseline['specifications'];
        if ($specifications === $originalSpecs && $evidence['scope'] !== 'supplierConflict') {
            $labels = Lang::get('products.labels', [], 'en');
            foreach ($evidence['facts'] as $fact) {
                $label = $labels[$fact['label']];
                if (! in_array($label, array_column($specifications, 'label'), true)) {
                    $specifications[] = ['label' => $label, 'value' => $fact['value']];
                }
            }
        }
        $variants = $product->variants ?? [];
        if ($variants === array_values(array_filter($baseline['variants'], fn (string $variant) => ! str_starts_with($variant, '@')))
            && $evidence['scope'] === 'listing') {
            foreach ($evidence['facts'] as $fact) {
                if ($fact['label'] === 'finish') {
                    $variants = array_values(array_unique([...$variants, ...($product->slug === 'sunstar-lamination'
                        ? ['G8 Gloss', 'M8 Matt'] : explode(' / ', $fact['value']))]));
                }
            }
        }

        $translations = $product->translations;
        $copy = clone $product;
        $copy->specifications = $specifications;
        foreach (config('website.locales') as $locale) {
            $oldDescription = Lang::get($baseline['original']
                ? (in_array($baseline['desc'], ['vinylDesc', 'boardDesc', 'tarpDesc', 'awnDesc'], true)
                    ? 'merchandising.descriptions.'.$product->category : $baseline['desc'])
                : 'merchandising.descriptions.'.$product->category, [], $locale);
            $oldTitle = $baseline['original'] ? ($baseline['name'] ?: Lang::get($product->category, [], $locale)) : $baseline['title'];
            $oldMeta = $baseline['original'] ? $oldDescription : $oldTitle.'. '.$oldDescription;
            $title = $translations[$locale]['title'] ?? $oldTitle;
            if ($title === $oldTitle) {
                $title = trim(preg_replace('/\s*\x{FFFD}\s*/u', ' - ', $title));
                if (in_array($product->slug, ['signtek-led-power-supply', 'signtek-led-power-supply-2'], true)) {
                    foreach ($evidence['facts'] as $fact) {
                        if ($fact['label'] === 'enclosure') {
                            $title .= ' - '.Lang::get('products.enclosures.'.$fact['value'], [], $locale);
                        }
                    }
                }
                $translations[$locale]['title'] = $title;
            }
            $facts = array_map(fn (array $spec) => Lang::get($spec['label'], [], $locale).': '
                .(str_starts_with($spec['value'], '@') ? Lang::get(substr($spec['value'], 1), [], $locale) : $spec['value']), $copy->publicSpecifications());
            $scope = match ($evidence['scope']) {
                'globalCatalogue' => 'global', 'regional' => 'regional', 'indexed' => 'indexed', 'supplierConflict' => 'conflict',
                default => null,
            };
            $details = ($facts ? $title."\n".implode('; ', $facts).'.'."\n\n" : '')
                .(Lang::has('products.models.'.$product->slug, $locale, false) ? Lang::get('products.models.'.$product->slug, [], $locale)."\n\n" : '')
                .($scope ? Lang::get('products.'.$scope, [], $locale)."\n\n" : '')
                .Lang::get('products.unknown', [], $locale);
            if (in_array('products.ink_systems', array_column($specifications, 'label'), true)) {
                $details .= "\n\n".Lang::get('products.compatibility', [], $locale);
            }
            $generated = [
                'description' => Lang::get('products.overview', ['name' => $title, 'category' => Lang::get($product->category, [], $locale)], $locale)
                    .' '.$oldDescription,
                'seo_description' => Str::limit(Lang::get('products.meta', ['name' => Str::limit($title, 90, '')], $locale), 170, ''),
                'details' => $details,
                'selection_guide' => Lang::get('products.guides.'.$product->category, [], $locale),
                'ordering_notes' => Lang::get('products.availability', [], $locale),
            ];
            foreach ($generated as $field => $value) {
                $current = $translations[$locale][$field] ?? '';
                if (trim($current) === '' || ($field === 'description' && $current === $oldDescription)
                    || ($field === 'seo_description' && $current === $oldMeta)) {
                    $translations[$locale][$field] = $value;
                }
            }
        }

        return array_filter(['translations' => $translations, 'specifications' => $specifications, 'variants' => $variants],
            fn (array $value, string $key) => $value !== $product->getAttribute($key), ARRAY_FILTER_USE_BOTH);
    }

    public function review(Product $product): array
    {
        $warnings = [];
        $evidence = $this->evidence($product);
        if (! $evidence) {
            $warnings[] = 'No research record: verify this product against a current manufacturer document.';
        } elseif (in_array($evidence['scope'], ['indexed', 'globalCatalogue', 'regional', 'supplierConflict'], true)) {
            $warnings[] = match ($evidence['scope']) {
                'indexed' => 'Technical page inaccessible: exact 3M specifications and options need verification.',
                'globalCatalogue' => 'Global catalogue code: confirm the current datasheet and Indian supply.',
                'regional' => 'European listing: confirm Indian specifications and supply.',
                'supplierConflict' => 'Conflicting supplier information: obtain a corrected technical sheet.',
            };
        }
        $labels = array_column($product->publicSpecifications(), 'label');
        foreach (['width' => 'Width / dimensions', 'products.colour' => 'Colour', 'products.finish' => 'Finish'] as $label => $name) {
            if (! in_array($label, $labels, true)) {
                $warnings[] = $name.': verify and record the exact model options.';
            }
        }
        foreach (config('website.locales') as $locale) {
            if (empty($product->translations[$locale]['selection_guide']) || empty($product->translations[$locale]['details'])) {
                $warnings[] = strtoupper($locale).': detailed product content is incomplete.';
            }
        }
        if ($product->category === 'lighting') {
            $warnings[] = 'Check voltage, power, dimensions and IP rating; a product name does not verify electrical ratings.';
        }

        return $warnings;
    }

    public function categoryChanges(Category $category): array
    {
        if (! in_array($category->slug, config('website.categories'), true)) {
            return [];
        }
        $translations = $category->translations;
        foreach (config('website.locales') as $locale) {
            if (trim($translations[$locale]['description'] ?? '') === '') {
                $translations[$locale]['description'] = Lang::get('merchandising.descriptions.'.$category->slug, [], $locale)
                    .' '.Lang::get('products.guides.'.$category->slug, [], $locale);
            }
        }

        return $translations === $category->translations ? [] : ['translations' => $translations];
    }
}
