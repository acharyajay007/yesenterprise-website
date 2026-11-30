<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

#[Fillable(['source', 'destination', 'status'])]
class Redirect extends Model
{
    protected static function booted(): void
    {
        static::saving(function (Redirect $redirect): void {
            foreach (['source', 'destination'] as $field) {
                if (! preg_match('~^/(?:en|gu|hi)(?:/[a-zA-Z0-9/_-]*)?$~D', $redirect->$field)
                    || str_contains($redirect->$field, '//')) {
                    throw ValidationException::withMessages([$field => 'Use a local language-prefixed path without query parameters.']);
                }
            }
            if (! in_array((int) $redirect->status, [301, 302], true)) {
                throw ValidationException::withMessages(['status' => 'Choose 301 or 302.']);
            }
            $next = $redirect->destination;
            $seen = [$redirect->source];
            for ($i = 0; $i < 50; $i++) {
                if (in_array($next, $seen, true)) {
                    throw ValidationException::withMessages(['destination' => 'Redirect loops are not allowed.']);
                }
                $seen[] = $next;
                $next = static::where('source', $next)->where('id', '!=', $redirect->id ?? 0)->value('destination');
                if (! $next) {
                    return;
                }
            }
            throw ValidationException::withMessages(['destination' => 'Redirect chain is too long.']);
        });
    }
}
