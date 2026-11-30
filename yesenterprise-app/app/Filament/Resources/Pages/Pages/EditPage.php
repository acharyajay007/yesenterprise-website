<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Services\Seo;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditPage extends EditRecord
{
    protected static string $resource = PageResource::class;

    public function getSubheading(): ?string
    {
        return ($this->getRecord()->published ? 'Published' : 'Draft').' / '.$this->getRecord()->text('title').' — Visual designs are published separately for each language.';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getSaveFormAction()->formId('form'),
            Action::make('design')->label('Visual builder')->icon('heroicon-o-paint-brush')
                ->url(fn (): string => route('editor.edit', ['page' => $this->getRecord()->id, 'locale' => 'en'])),
            Action::make('preview')->label('View page')->color('gray')->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (): string => $this->getRecord()->publicUrl('en'))->openUrlInNewTab(),
            Action::make('seoCheck')->label('SEO review')->color('gray')
                ->action(fn () => Notification::make()->title('SEO review')->body(implode("\n", app(Seo::class)->audit($this->getRecord())))->warning()->persistent()->send()),
        ];
    }
}
