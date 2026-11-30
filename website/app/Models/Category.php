<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'translations', 'seo'])]
class Category extends Model
{
    protected function casts(): array
    {
        return ['translations' => 'array', 'seo' => 'array'];
    }

    public function text(string $field): string
    {
        return $this->translations[app()->getLocale()][$field] ?? '';
    }
}
