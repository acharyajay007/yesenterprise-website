<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sku', 'name', 'translations', 'attributes', 'image_path', 'media_approved', 'published', 'sort_order'])]
class ProductVariant extends Model
{
    protected function casts(): array
    {
        return ['translations' => 'array', 'attributes' => 'array', 'published' => 'boolean', 'media_approved' => 'boolean', 'sort_order' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function label(): string
    {
        return trim($this->translations[app()->getLocale()]['title'] ?? '') ?: $this->name;
    }
}
