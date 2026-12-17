<?php

declare(strict_types=1);

namespace App\Actions\Members;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\MemberInvited;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Agrega a una persona a la marca; si no tiene cuenta, la crea y le manda el enlace para elegir su clave. */
final class InviteMember
{
    /**
     * @param  Closure(User, ?string): string  $urlFor  enlace del correo: recibe a la persona y, si la cuenta es nueva, el token de clave
     */
    public function handle(Brand $brand, string $email, BrandRole $role, ?string $name, Closure $urlFor): Membership
    {
        $email = mb_strtolower(mb_trim($email));
        $user = User::query()->where('email', $email)->first();
        $isNew = ! $user instanceof User;

        if ($isNew && ($name === null || mb_trim($name) === '')) {
            throw ValidationException::withMessages(['name' => 'Escribe el nombre: esa persona aún no tiene cuenta.']);
        }

        if (! $isNew && Membership::query()->where('brand_id', $brand->id)->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'Esa persona ya es miembro de la marca.']);
        }

        [$membership, $user] = DB::transaction(function () use ($brand, $email, $role, $name, $user): array {
            $user ??= User::query()->create(['name' => mb_trim((string) $name), 'email' => $email, 'password' => Str::random(40)]);

            return [Membership::query()->create(['brand_id' => $brand->id, 'user_id' => $user->id, 'role' => $role]), $user];
        });

        $url = $urlFor($user, $isNew ? Password::broker()->createToken($user) : null);

        $user->notify(new MemberInvited($brand, $role->label(), $url, $isNew));

        return $membership;
    }
}
