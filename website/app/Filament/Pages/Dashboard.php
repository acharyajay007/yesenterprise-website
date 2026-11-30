<?php

namespace App\Filament\Pages;

class Dashboard extends \Filament\Pages\Dashboard
{
    protected static ?string $title = 'Overview';

    public function getSubheading(): ?string
    {
        return 'Your catalogue, website content and customer requests at a glance.';
    }
}
