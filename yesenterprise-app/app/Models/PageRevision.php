<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['page_id', 'user_id', 'locale', 'design', 'action'])]
class PageRevision extends Model
{
    protected function casts(): array
    {
        return ['design' => 'array'];
    }
}
