<?php

namespace App\Models;

use App\Services\ProductPhotography;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

#[Fillable(['slug', 'category', 'brand', 'translations', 'specifications', 'variants', 'image_path', 'image_notice', 'image_source_url', 'image_fit', 'additional_images', 'source_url', 'published', 'media_approved', 'is_popular', 'popular_order', 'seo', 'related_product_ids'])]
class Product extends Model
{
    protected function casts(): array
    {
        return ['translations' => 'array', 'specifications' => 'array', 'variants' => 'array', 'additional_images' => 'array', 'published' => 'boolean', 'media_approved' => 'boolean', 'is_popular' => 'boolean', 'popular_order' => 'integer', 'seo' => 'array', 'related_product_ids' => 'array'];
    }

    public function catalogueVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    public function variantChoices(): array
    {
        $choices = array_combine($this->variants ?? [], $this->variants ?? []);
        foreach ($this->catalogueVariants as $variant) {
            if ($variant->published) {
                $choices[$variant->sku] = $variant->label();
            }
        }

        return $choices;
    }

    protected static function booted(): void
    {
        static::updating(function (Product $product): void {
            if ($product->isDirty('slug')) {
                foreach (config('website.locales') as $locale) {
                    if (Redirect::where('source', '/'.$locale.'/products/'.$product->slug)->exists()) {
                        throw ValidationException::withMessages(['slug' => 'This URL already redirects. Remove or update its redirect before reusing it.']);
                    }
                }
            }
        });
        static::updated(function (Product $product): void {
            if ($product->wasChanged('slug')) {
                foreach (config('website.locales') as $locale) {
                    Redirect::updateOrCreate(['source' => '/'.$locale.'/products/'.$product->getOriginal('slug')],
                        ['destination' => '/'.$locale.'/products/'.$product->slug, 'status' => 301]);
                }
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('published', true);
    }

    public function text(string $field): string
    {
        return $this->translations[app()->getLocale()][$field] ?? '';
    }

    public function imageUrl(): ?string
    {
        if (! $this->image_path || (config('website.indexable') && ! $this->media_approved)) {
            return null;
        }

        return Storage::disk('media')->url($this->image_path);
    }

    public function brandLogoUrl(): ?string
    {
        $brand = config('website.logo_aliases')[$this->brand] ?? $this->brand;
        $logo = config('website.logos')[$brand] ?? null;

        return $logo ? asset($logo) : null;
    }

    public function imageAlt(): string
    {
        return trim($this->seo[app()->getLocale()]['image_alt'] ?? '')
            ?: match ($this->image_notice) {
                'supplierCategory', 'merchandising.rangeImage' => __('photos.familyAlt', ['brand' => $this->brand, 'category' => __($this->category)]),
                'supplierApplication' => __('photos.applicationAlt', ['brand' => $this->brand, 'category' => __($this->category)]),
                'supplierProduct' => $this->text('title'),
                default => __($this->category),
            };
    }

    public function imageCaption(): ?string
    {
        if (! $this->imageUrl()) {
            return null;
        }
        if (app(ProductPhotography::class)->isManufacturerSwatch($this)) {
            return __('photos.swatch');
        }

        return match ($this->image_notice) {
            'supplierCategory', 'merchandising.rangeImage' => __('photos.family', ['brand' => $this->brand]),
            'supplierApplication' => __('photos.application'),
            default => null,
        };
    }

    public function publicSpecifications(): array
    {
        return array_values(array_filter($this->specifications ?? [], fn (array $spec) => ! in_array($spec['label'], ['site.supplierThickness', 'site.catalogueReference'], true)));
    }

    public function galleryImages(): array
    {
        $images = [];
        if ($url = $this->imageUrl()) {
            $caption = $this->imageCaption();
            $images[$this->image_path] = ['url' => $url, 'alt' => $this->imageAlt().($caption ? ' - '.$caption : '')];
        }
        foreach ($this->additional_images ?? [] as $image) {
            $path = $image['image_path'] ?? null;
            if (! $path || isset($images[$path]) || (config('website.indexable') && ! ($image['media_approved'] ?? false))) {
                continue;
            }
            $images[$path] = [
                'url' => Storage::disk('media')->url($path),
                'alt' => trim($image['captions'][app()->getLocale()] ?? '') ?: __($this->category),
            ];
        }

        return array_values($images);
    }
}
