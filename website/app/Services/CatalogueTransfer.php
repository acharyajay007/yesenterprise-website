<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

class CatalogueTransfer
{
    public const FIELDS = ['slug', 'category', 'brand', 'translations', 'specifications', 'variants', 'published', 'is_popular', 'popular_order'];

    public function export(): array
    {
        return ['format' => 'yesenterprise-catalogue-v1', 'products' => Product::with('catalogueVariants')->orderBy('id')->get()->map(function (Product $product) {
            return $product->only(self::FIELDS) + ['catalogue_variants' => $product->catalogueVariants->map(fn ($variant) => $variant->only(['sku', 'name', 'translations', 'attributes', 'published', 'sort_order']))->all()];
        })->all()];
    }

    public function import(string $json): int
    {
        try {
            $payload = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['file' => 'The catalogue must be valid JSON.']);
        }
        $rules = [
            'format' => ['required', Rule::in(['yesenterprise-catalogue-v1'])],
            'products' => ['required', 'array', 'min:1', 'max:2000'],
            'products.*' => ['required', 'array:'.implode(',', [...self::FIELDS, 'catalogue_variants'])],
            'products.*.slug' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'distinct'],
            'products.*.category' => ['required', Rule::exists('categories', 'slug')],
            'products.*.brand' => ['nullable', 'string', 'max:150'],
            'products.*.translations' => ['required', 'array:en,gu,hi'],
            'products.*.specifications' => ['nullable', 'array', 'max:100'],
            'products.*.specifications.*.label' => ['required', 'string', 'max:150'],
            'products.*.specifications.*.value' => ['required', 'string', 'max:250'],
            'products.*.variants' => ['nullable', 'array', 'max:100'],
            'products.*.variants.*' => ['required', 'string', 'max:150'],
            'products.*.published' => ['required', 'boolean'],
            'products.*.is_popular' => ['required', 'boolean'],
            'products.*.popular_order' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'products.*.catalogue_variants' => ['nullable', 'array', 'max:100'],
            'products.*.catalogue_variants.*' => ['array:sku,name,translations,attributes,published,sort_order'],
            'products.*.catalogue_variants.*.sku' => ['required', 'string', 'max:100', 'distinct'],
            'products.*.catalogue_variants.*.name' => ['required', 'string', 'max:150'],
            'products.*.catalogue_variants.*.published' => ['required', 'boolean'],
            'products.*.catalogue_variants.*.sort_order' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'products.*.catalogue_variants.*.translations' => ['nullable', 'array:en,gu,hi'],
            'products.*.catalogue_variants.*.attributes' => ['nullable', 'array', 'max:100'],
            'products.*.catalogue_variants.*.attributes.*.label' => ['required', 'string', 'max:150'],
            'products.*.catalogue_variants.*.attributes.*.value' => ['required', 'string', 'max:250'],
        ];
        foreach (config('website.locales') as $locale) {
            $rules['products.*.translations.'.$locale] = ['required', 'array:title,description,details,selection_guide,ordering_notes,seo_description,source_note'];
            foreach (['title' => 150, 'description' => 2000, 'seo_description' => 2000] as $field => $max) {
                $rules['products.*.translations.'.$locale.'.'.$field] = ['required', 'string', 'max:'.$max];
            }
            $rules['products.*.translations.'.$locale.'.source_note'] = ['nullable', 'string', 'max:2000'];
            foreach (['details', 'selection_guide', 'ordering_notes'] as $field) {
                $rules['products.*.translations.'.$locale.'.'.$field] = ['nullable', 'string', 'max:6000'];
            }
            $rules['products.*.catalogue_variants.*.translations.'.$locale.'.title'] = ['nullable', 'string', 'max:150'];
        }
        $data = Validator::make($payload, $rules)->validate();

        return DB::transaction(function () use ($data): int {
            foreach ($data['products'] as $row) {
                $variants = $row['catalogue_variants'] ?? [];
                unset($row['catalogue_variants']);
                $product = Product::updateOrCreate(['slug' => $row['slug']], $row);
                foreach ($variants as $variant) {
                    $existing = ProductVariant::where('sku', $variant['sku'])->first();
                    if ($existing && $existing->product_id !== $product->id) {
                        throw ValidationException::withMessages(['file' => 'SKU '.$variant['sku'].' belongs to a different product. Nothing was imported.']);
                    }
                    $product->catalogueVariants()->updateOrCreate(['sku' => $variant['sku']], $variant);
                }
            }

            return count($data['products']);
        });
    }
}
