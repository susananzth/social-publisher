<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tenancy;

use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Schema;

/** Datos de la marca. Solo para quien la administra (BrandPolicy::update()). */
final class EditBrandProfile extends EditTenantProfile
{
    public static function getLabel(): string
    {
        return 'Datos de la marca';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(BrandFields::make());
    }
}
