<?php

declare(strict_types=1);

use App\Enums\BrandRole;
use App\Enums\CampaignColor;
use App\Filament\Resources\Campaigns\Pages\ManageCampaigns;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Models\Campaign;
use App\Models\Post;

use function Pest\Livewire\livewire;

it('crea una campaña con color y fechas', function (): void {
    [, $brand] = editorMember();

    livewire(ManageCampaigns::class)
        ->callAction('create', ['name' => 'Verano', 'color' => 'green', 'starts_on' => '2027-01-01', 'ends_on' => '2027-02-01'])
        ->assertHasNoActionErrors();

    $campaign = Campaign::query()->sole();
    expect($campaign->brand_id)->toBe($brand->id)
        ->and($campaign->color)->toBe(CampaignColor::Green)
        ->and($campaign->ends_on?->toDateString())->toBe('2027-02-01');
});

it('valida el nombre repetido y que no termine antes de empezar', function (): void {
    [, $brand] = editorMember();
    Campaign::factory()->create(['brand_id' => $brand->id, 'name' => 'Verano']);

    livewire(ManageCampaigns::class)
        ->callAction('create', ['name' => 'Verano', 'color' => 'blue'])
        ->assertHasActionErrors(['name']);
    livewire(ManageCampaigns::class)
        ->callAction('create', ['name' => 'Otoño', 'color' => 'blue', 'starts_on' => '2027-03-01', 'ends_on' => '2027-02-01'])
        ->assertHasActionErrors(['ends_on']);
});

it('la tabla solo muestra campañas de la marca y el cliente no crea', function (): void {
    $foreign = Campaign::factory()->create();
    [, $brand] = editorMember(BrandRole::Client);
    $mine = Campaign::factory()->create(['brand_id' => $brand->id]);

    livewire(ManageCampaigns::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$foreign])
        ->assertActionHidden('create');
});

it('una publicación se asigna a una campaña y borrarla no borra la publicación', function (): void {
    [, $brand] = editorMember();
    $campaign = Campaign::factory()->create(['brand_id' => $brand->id]);

    livewire(CreatePost::class)
        ->fillForm(['type' => 'feed', 'campaign_id' => $campaign->id])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->sole();
    expect($post->campaign?->is($campaign))->toBeTrue()
        ->and($campaign->posts()->count())->toBe(1);

    $campaign->delete();

    expect($post->refresh()->campaign_id)->toBeNull();
});
