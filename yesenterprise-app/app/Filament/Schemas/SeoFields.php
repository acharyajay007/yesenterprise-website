<?php

namespace App\Filament\Schemas;

use App\Models\SeoSetting;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

class SeoFields
{
    public static function sections(): array
    {
        return array_map(fn (string $locale) => Section::make('SEO / '.strtoupper($locale))->collapsed()
            ->description('Leave metadata empty to use existing translated content. Search engines may rewrite titles/snippets; lengths are guidance, not ranking guarantees.')
            ->schema([
                TextInput::make('seo.'.$locale.'.title')->label('Search title')->maxLength(150)->helperText('Aim for a concise, unique title. The site suffix is added automatically.'),
                Textarea::make('seo.'.$locale.'.description')->label('Meta description')->maxLength(500)->rows(2),
                Placeholder::make('search_preview_'.$locale)->label('Search snippet preview')->content(fn (Get $get): string => ($get('seo.'.$locale.'.title') ?: $get('translations.'.$locale.'.title')).' | '.SeoSetting::firstOrFail()->title_suffix
                    ."\n".($get('seo.'.$locale.'.description') ?: $get('translations.'.$locale.'.seo_description'))),
                TextInput::make('seo.'.$locale.'.canonical_path')->label('Canonical override')->regex('~^/(?:en|gu|hi)(?:/[a-zA-Z0-9/_-]*)?$~D')->maxLength(500)->helperText('Optional local language-prefixed path; leave empty for the current URL.'),
                Toggle::make('seo.'.$locale.'.noindex')->label('Exclude from search results')->default(false),
                Toggle::make('seo.'.$locale.'.nofollow')->label('Ask crawlers not to follow links')->default(false),
                Toggle::make('seo.'.$locale.'.noimageindex')->label('Exclude images from image search')->default(false),
                Select::make('seo.'.$locale.'.max_snippet')->label('Maximum search snippet')->options(['-1' => 'No limit', '0' => 'No snippet', '160' => '160 characters'])->default('-1'),
                TextInput::make('seo.'.$locale.'.social_title')->label('Social sharing title')->maxLength(150),
                Textarea::make('seo.'.$locale.'.social_description')->label('Social sharing description')->maxLength(500),
                FileUpload::make('seo.'.$locale.'.social_image')->label('Social sharing image')->disk('media')->directory('uploads/seo')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)->helperText('Upload only images you have publication rights to.'),
                TextInput::make('seo.'.$locale.'.image_alt')->label('Primary image alt text')->maxLength(250),
                Select::make('seo.'.$locale.'.schema_type')->label('Page structured data')->options(['WebPage' => 'Web page', 'AboutPage' => 'About page', 'ContactPage' => 'Contact page', 'FAQPage' => 'FAQ page'])->default('WebPage'),
                Repeater::make('seo.'.$locale.'.faqs')->label('Visible FAQ content and structured data')->defaultItems(0)->maxItems(30)->schema([
                    TextInput::make('question')->required()->maxLength(300),
                    Textarea::make('answer')->required()->maxLength(2000),
                ])->helperText('These answers are displayed publicly as well as in schema. Do not add unverified claims.'),
            ])->columnSpanFull(), config('website.locales'));
    }
}
