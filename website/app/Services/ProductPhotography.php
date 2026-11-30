<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\Storage;

class ProductPhotography
{
    private array $photos;

    private array $homepagePhotos;

    public function __construct()
    {
        $this->photos = json_decode(file_get_contents(database_path('seeders/data/product-photo-refresh.json')), true, flags: JSON_THROW_ON_ERROR)['products'];
        $this->homepagePhotos = json_decode(file_get_contents(database_path('seeders/data/homepage-product-photos.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function changes(Product $product): array
    {
        $photo = $this->photos[$product->slug] ?? null;
        if (! $photo || $product->media_approved || $product->brand !== $photo['brand'] || $product->category !== $photo['category']
            || $product->only(array_keys($photo['previous'])) !== $photo['previous']) {
            return [];
        }

        return [...$photo['replacement'], 'media_approved' => false];
    }

    public function isManufacturerSwatch(Product $product): bool
    {
        $photo = $this->photos[$product->slug] ?? null;

        return $photo && $photo['evidence']['association'] === 'official-labelled-model-swatch'
            && $product->only(array_keys($photo['replacement'])) === $photo['replacement'];
    }

    public function approvedChanges(Product $product): array
    {
        $photo = $this->photos[$product->slug] ?? null;
        if (! $photo || $product->brand !== $photo['brand'] || $product->category !== $photo['category']) {
            return [];
        }
        $current = $product->only(array_keys($photo['previous']));
        if ($current !== $photo['previous'] && $current !== $photo['replacement']) {
            return [];
        }
        if ($current === $photo['replacement'] && $product->media_approved) {
            return [];
        }

        return [...$photo['replacement'], 'media_approved' => true];
    }

    public function homepagePhoto(Product $product): ?array
    {
        $photo = $this->homepagePhotos[$product->slug] ?? null;
        if (! $photo || ! in_array($product->only(array_keys($photo['baseline'])), [$photo['baseline'], ...($photo['baseline_alternatives'] ?? [])], true)
            || (config('website.indexable') && ! $photo['media_approved'])) {
            return null;
        }

        return [
            'url' => Storage::disk('media')->url($photo['image_path']),
            'fit' => $photo['image_fit'],
            'alt' => __($photo['alt_key'], ['brand' => $product->brand, 'category' => __($product->category)]),
            'caption' => $photo['source_url'] ? __('photos.family', ['brand' => $product->brand]) : null,
        ];
    }
}
