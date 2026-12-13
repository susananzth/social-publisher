<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tenancy;

use DateTimeZone;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/** Campos comunes del registro y el perfil de la marca. */
final class BrandFields
{
    public const string DEFAULT_TIMEZONE = 'America/Lima';

    /**
     * @return list<TextInput|Select>
     */
    public static function make(): array
    {
        $zones = DateTimeZone::listIdentifiers();

        return [
            TextInput::make('name')
                ->label('Nombre de la marca')
                ->required()
                ->maxLength(120),
            Select::make('timezone')
                ->label('Zona horaria')
                ->helperText('Las fechas del calendario y la programación se muestran en esta zona.')
                ->options(array_combine($zones, $zones))
                ->default(self::DEFAULT_TIMEZONE)
                ->searchable()
                ->required()
                ->in($zones),
        ];
    }
}
