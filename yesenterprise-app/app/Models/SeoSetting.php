<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title_suffix', 'social_image', 'google_verification', 'bing_verification', 'allow_indexing'])]
class SeoSetting extends Model
{
    protected function casts(): array
    {
        return ['allow_indexing' => 'boolean'];
    }
}
