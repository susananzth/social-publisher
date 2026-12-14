<?php

declare(strict_types=1);

use App\Enums\BrandRole;
use App\Enums\Edition;
use App\Enums\Network;
use App\Enums\PostStatus;
use App\Enums\PostType;
use App\Enums\SocialAccountStatus;

it('solo permite las transiciones de la máquina de estados', function (PostStatus $from, array $allowed): void {
    foreach (PostStatus::cases() as $to) {
        expect($from->canTransitionTo($to))->toBe(in_array($to, $allowed, true), "{$from->value} → {$to->value}");
    }

    expect($from->allowedTransitions())->toBe($allowed);
})->with([
    'borrador' => [PostStatus::Draft, [PostStatus::InReview, PostStatus::Approved]],
    'en revisión' => [PostStatus::InReview, [PostStatus::Approved, PostStatus::Draft]],
    'aprobada' => [PostStatus::Approved, [PostStatus::Scheduled, PostStatus::Draft]],
    'programada' => [PostStatus::Scheduled, [PostStatus::Publishing, PostStatus::Draft]],
    'publicando' => [PostStatus::Publishing, [PostStatus::Published, PostStatus::Failed, PostStatus::ManualActionRequired, PostStatus::Scheduled]],
    'fallida' => [PostStatus::Failed, [PostStatus::Scheduled, PostStatus::Draft]],
    'manual' => [PostStatus::ManualActionRequired, [PostStatus::Published, PostStatus::Draft]],
    'publicada' => [PostStatus::Published, []],
]);

it('solo el borrador es editable', function (): void {
    $editable = array_filter(PostStatus::cases(), static fn (PostStatus $status): bool => $status->isEditable());

    expect(array_values($editable))->toBe([PostStatus::Draft]);
});

it('publicando y fallida solo los asigna el sistema', function (): void {
    $system = array_filter(PostStatus::cases(), static fn (PostStatus $status): bool => $status->isSystemManaged());

    expect(array_values($system))->toBe([PostStatus::Publishing, PostStatus::Failed]);
});

it('cada caso tiene etiqueta propia', function (array $cases): void {
    $labels = array_map(static fn (BackedEnum $case): string => $case->label(), $cases);

    expect(array_unique($labels))->toHaveCount(count($cases))
        ->and(array_filter($labels, static fn (string $label): bool => $label === ''))->toBeEmpty();
})->with([
    'estados' => [PostStatus::cases()],
    'tipos' => [PostType::cases()],
    'roles' => [BrandRole::cases()],
    'redes' => [Network::cases()],
    'estado de cuenta' => [SocialAccountStatus::cases()],
]);

it('reparte los permisos de cada rol', function (BrandRole $role, bool $manage, bool $edit, bool $approve): void {
    expect($role->canManageBrand())->toBe($manage)
        ->and($role->canEditPosts())->toBe($edit)
        ->and($role->canApprovePosts())->toBe($approve);
})->with([
    'admin' => [BrandRole::Admin, true, true, true],
    'editor' => [BrandRole::Editor, false, true, false],
    'cliente' => [BrandRole::Client, false, false, true],
]);

it('lee la edición de la configuración', function (string $value, Edition $edition, bool $many): void {
    config(['social.edition' => $value]);

    expect(Edition::current())->toBe($edition)
        ->and($edition->allowsManyBrands())->toBe($many);
})->with([
    ['agency', Edition::Agency, true],
    ['personal', Edition::Personal, false],
]);
