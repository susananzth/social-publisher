<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;

it('responde el chequeo de vida de Laravel', function (): void {
    $this->get('/up')->assertOk();
});

it('expone el endpoint de salud sin detalles', function (): void {
    $response = $this->get('/health');

    // 200 o 503 según los chequeos guardados; nunca 404 ni 500.
    expect($response->status())->toBeIn([200, 503]);
});

it('asigna un request id a cada respuesta', function (): void {
    $id = $this->get('/up')->headers->get(AssignRequestId::HEADER);

    expect($id)->toBeString()->toMatch('/^[0-9a-f\-]{36}$/');
});

it('respeta un request id entrante válido', function (): void {
    $this->get('/up', [AssignRequestId::HEADER => 'abc12345-trace'])
        ->assertHeader(AssignRequestId::HEADER, 'abc12345-trace');
});

it('descarta un request id entrante inválido', function (): void {
    $id = $this->get('/up', [AssignRequestId::HEADER => "<script>\n"])->headers->get(AssignRequestId::HEADER);

    expect($id)->not->toBe("<script>\n")->toMatch('/^[0-9a-f\-]{36}$/');
});

it('acepta request ids de 8 a 64 caracteres y rechaza los demás', function (string $incoming, bool $kept): void {
    $id = $this->get('/up', [AssignRequestId::HEADER => $incoming])->headers->get(AssignRequestId::HEADER);

    expect($id === $incoming)->toBe($kept);
})->with([
    '7 caracteres' => ['abcdefg', false],
    '8 caracteres' => ['abcdefgh', true],
    '64 caracteres' => [str_repeat('a', 64), true],
    '65 caracteres' => [str_repeat('a', 65), false],
]);

it('deja el request id en el contexto de los logs', function (): void {
    Route::get('/_test/context', fn (): mixed => Context::get('request_id'))->middleware('web');

    $response = $this->get('/_test/context', [AssignRequestId::HEADER => 'trace-12345']);

    expect($response->getContent())->toBe('trace-12345');
});
