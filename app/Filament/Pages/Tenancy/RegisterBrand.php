<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tenancy;

use App\Actions\Brands\CreateBrand;
use App\Models\User;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Alta de una marca. Quién puede crearla lo decide BrandPolicy::create(). */
final class RegisterBrand extends RegisterTenant
{
    public static function getLabel(): string
    {
        return 'Crear marca';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(BrandFields::make());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(array $data): Model
    {
        /** @var User $user */
        $user = Auth::user();

        return resolve(CreateBrand::class)->handle(
            $user,
            is_string($data['name']) ? $data['name'] : '',
            is_string($data['timezone']) ? $data['timezone'] : BrandFields::DEFAULT_TIMEZONE,
        );
    }
}
