<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'translations', 'hero_image', 'hero_source_url', 'hero_banners', 'media_approved', 'seo', 'published', 'show_in_navigation', 'designs'])]
class Page extends Model
{
    protected function casts(): array
    {
        return ['translations' => 'array', 'hero_banners' => 'array', 'media_approved' => 'boolean', 'seo' => 'array', 'published' => 'boolean', 'show_in_navigation' => 'boolean', 'designs' => 'array'];
    }

    public function text(string $field): string
    {
        return $this->translations[app()->getLocale()][$field] ?? '';
    }

    public function publicUrl(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $builtIn = ['home', 'about', 'contact', 'awning', 'careers', 'privacy', 'catalogue', 'gallery'];

        return in_array($this->slug, $builtIn, true)
            ? route($this->slug, ['locale' => $locale])
            : route('content.page', ['locale' => $locale, 'page' => $this->slug]);
    }

    public function publishedDesign(): ?array
    {
        return $this->designs[app()->getLocale()]['published'] ?? null;
    }

    public function imageAlt(string $fallback): string
    {
        return trim($this->seo[app()->getLocale()]['image_alt'] ?? '') ?: $fallback;
    }
}
