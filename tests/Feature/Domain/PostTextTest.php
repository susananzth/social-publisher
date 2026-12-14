<?php

declare(strict_types=1);

use App\Actions\Posts\TransitionPost;
use App\Actions\Posts\ValidatePostText;
use App\Enums\Network;
use App\Enums\PostStatus;
use App\Enums\PostType;
use App\Exceptions\InvalidPostTransition;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Publishing\TextRequirements;
use App\Services\Publishing\TextRule;

it('cuenta los hashtags sin confundir direcciones ni palabras con #', function (): void {
    expect(TextRule::countHashtags('Hola #sol #Playa_1 y a#b, 3#4 # solo #ñandú'))->toBe(3)
        ->and(TextRule::countHashtags(null))->toBe(0);
});

it('cada red tiene sus límites y las historias no llevan texto', function (): void {
    $requirements = new TextRequirements;

    expect($requirements->for(Network::Instagram, PostType::Feed))
        ->maxCharacters->toBe(2200)
        ->maxHashtags->toBe(30)
        ->and($requirements->for(Network::Facebook, PostType::Reel))
        ->maxCharacters->toBe(63206)
        ->maxHashtags->toBeNull()
        ->and($requirements->for(Network::Instagram, PostType::Story)->allowed)->toBeFalse();
});

it('la regla describe los problemas del texto', function (): void {
    $rule = new TextRule(maxCharacters: 10, maxHashtags: 1);

    expect($rule->issues('corto #a', 'X'))->toBe([])
        ->and($rule->issues(str_repeat('a', 11).' #a #b', 'X'))->toHaveCount(2)
        ->and((new TextRule(allowed: false))->issues('  ', 'X'))->toBe([])
        ->and((new TextRule(allowed: false))->issues('hola', 'X'))->toHaveCount(1)
        ->and((new TextRule)->issues(str_repeat('a', 100000), 'X'))->toBe([]);
});

it('sin cuenta no hay nada que validar', function (): void {
    expect(resolve(ValidatePostText::class)->handle(Post::factory()->make()))->toBe([]);
});

it('no programa un texto que la red no acepta', function (): void {
    $account = SocialAccount::factory()->create(['network' => Network::Instagram]);
    $post = Post::factory()->forAccount($account)->inStatus(PostStatus::Approved)->create([
        'caption' => str_repeat('a', 2201),
        'scheduled_at' => now()->addDay(),
    ]);

    expect(fn () => resolve(TransitionPost::class)->handle($post, PostStatus::Scheduled))
        ->toThrow(InvalidPostTransition::class, 'Instagram (publicación) admite hasta 2.200 caracteres');
    expect($post->refresh()->status)->toBe(PostStatus::Approved);
});
