<?php

namespace App\Filament\Resources\Redirects;

use App\Filament\Resources\Redirects\Pages\ManageRedirects;
use App\Models\Redirect;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RedirectResource extends Resource
{
    protected static ?string $model = Redirect::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Search & SEO';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('source')->required()->maxLength(500)->unique(ignoreRecord: true)->helperText('Example: /en/products/old-name. Local paths only.'),
            TextInput::make('destination')->required()->maxLength(500)->helperText('Example: /en/products/new-name. Do not create loops or point to missing pages.'),
            Select::make('status')->options([301 => '301 Permanent', 302 => '302 Temporary'])->default(301)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('source')->searchable(), TextColumn::make('destination')->searchable(), TextColumn::make('status')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRedirects::route('/')];
    }
}
