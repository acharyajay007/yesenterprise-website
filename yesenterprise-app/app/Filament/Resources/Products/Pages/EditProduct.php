<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\Seo;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    public function getTitle(): string
    {
        return 'Edit '.$this->getRecord()->text('title');
    }

    public function getSubheading(): ?string
    {
        return ($this->getRecord()->published ? 'Published' : 'Draft').' / '.$this->getRecord()->text('title').' — Save changes before previewing.';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getSaveFormAction()->formId('form'),
            Action::make('preview')->label('View product')->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (): string => route('product', ['locale' => 'en', 'product' => $this->getRecord()]))->openUrlInNewTab()
                ->visible(fn (): bool => $this->getRecord()->published),
            Action::make('seoCheck')->label('SEO review')->color('gray')
                ->action(fn () => Notification::make()->title('SEO review')->body(implode("\n", app(Seo::class)->audit($this->getRecord())))->warning()->persistent()->send()),
            DeleteAction::make(),
        ];
    }
}
