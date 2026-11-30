<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Filament\Schemas\LocalizedFields;
use App\Filament\Schemas\SeoFields;
use App\Models\Category;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('slug')->required()->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->maxLength(150)->unique(ignoreRecord: true)
                ->disabled(fn (?Category $record) => $record !== null)->dehydrated(fn (?Category $record) => $record === null),
            ...LocalizedFields::sections(['title', 'description']),
            ...SeoFields::sections(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('slug')->searchable(), TextColumn::make('updated_at')->dateTime()])
            ->recordActions([EditAction::make()->slideOver()]);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
