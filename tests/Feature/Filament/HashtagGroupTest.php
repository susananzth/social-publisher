<?php

declare(strict_types=1);

use App\Actions\Posts\NormalizeHashtags;
use App\Enums\BrandRole;
use App\Filament\Resources\HashtagGroups\Pages\ManageHashtagGroups;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Models\HashtagGroup;

use function Pest\Livewire\livewire;

it('limpia los hashtags', function (): void {
    expect(resolve(NormalizeHashtags::class)->handle(['#Verano', 'verano', 'mi playa', '##', '', 'ñandú_1', 5]))
        ->toBe(['Verano', 'miplaya', 'ñandú_1']);
});

it('crea un grupo desde el panel', function (): void {
    [, $brand] = editorMember();

    livewire(ManageHashtagGroups::class)
        ->callAction('create', ['name' => 'Verano', 'hashtags' => ['#Sol', 'sol', 'playa']])
        ->assertHasNoActionErrors();

    $group = HashtagGroup::query()->sole();
    expect($group->brand_id)->toBe($brand->id)
        ->and($group->hashtags)->toBe(['Sol', 'playa'])
        ->and($group->asText())->toBe('#Sol #playa');
});

it('no repite el nombre dentro de la marca pero sí entre marcas', function (): void {
    $other = HashtagGroup::factory()->create(['name' => 'Verano']);
    [, $brand] = editorMember();
    HashtagGroup::factory()->create(['brand_id' => $brand->id, 'name' => 'Recetas']);

    livewire(ManageHashtagGroups::class)
        ->callAction('create', ['name' => 'Recetas', 'hashtags' => ['a']])
        ->assertHasActionErrors(['name']);

    livewire(ManageHashtagGroups::class)
        ->callAction('create', ['name' => 'Verano', 'hashtags' => ['a']])
        ->assertHasNoActionErrors();

    expect($other->refresh()->brand_id)->not->toBe($brand->id);
});

it('la tabla solo muestra los grupos de la marca y el cliente no los gestiona', function (): void {
    $foreign = HashtagGroup::factory()->create();
    [, $brand] = editorMember(BrandRole::Client);
    $mine = HashtagGroup::factory()->create(['brand_id' => $brand->id]);

    livewire(ManageHashtagGroups::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$foreign])
        ->assertActionHidden('create');
});

it('el editor agrega el grupo al texto sin perder lo escrito', function (): void {
    [, $brand] = editorMember();
    $group = HashtagGroup::factory()->create(['brand_id' => $brand->id, 'hashtags' => ['sol', 'playa']]);

    livewire(CreatePost::class)
        ->fillForm(['caption' => 'Hola  '])
        ->fillForm(['hashtag_group' => $group->id])
        ->assertFormSet(['caption' => "Hola\n\n#sol #playa", 'hashtag_group' => null]);
});
