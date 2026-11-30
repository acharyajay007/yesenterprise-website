<?php

namespace App\Filament\Resources\SeoSettings\Pages;

use App\Filament\Resources\SeoSettings\SeoSettingResource;
use App\Models\SeoSetting;
use Filament\Resources\Pages\EditRecord;

class ManageSeoSettings extends EditRecord
{
    protected static string $resource = SeoSettingResource::class;

    public function mount(int|string|null $record = null): void
    {
        parent::mount($record ?? SeoSetting::sole()->getKey());
    }

    public function getTitle(): string
    {
        return 'Search & SEO settings';
    }

    public function getSubheading(): ?string
    {
        return 'Set site-wide search and sharing defaults. Product, category and page editors have their own localized SEO controls.';
    }

    protected function getHeaderActions(): array
    {
        return [$this->getSaveFormAction()->formId('form')];
    }
}
