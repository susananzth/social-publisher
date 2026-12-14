<?php

declare(strict_types=1);

use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Illuminate\Support\Facades\Storage;

/**
 * Cambia el disco `media` por uno S3 que no sale a la red: responde con `$results`.
 *
 * @param  list<Result|S3Exception>  $results
 * @param  list<CommandInterface>  $commands  Recibe los comandos enviados.
 */
function fakeS3(array $results, array &$commands): void
{
    $mock = new MockHandler;

    foreach ($results as $result) {
        $result instanceof Result ? $mock->append($result) : $mock->appendException($result);
    }

    $disk = Storage::build([
        'driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'us-east-1', 'bucket' => 'social-media',
        'endpoint' => 'http://s3.test', 'use_path_style_endpoint' => true,
        'handler' => static function (CommandInterface $command, $request) use ($mock, &$commands) {
            $commands[] = $command;

            return $mock($command, $request);
        },
    ]);
    Storage::set('media', $disk);
    config(['filesystems.disks.media.bucket' => 'social-media', 'app.url' => 'http://localhost:8030/']);
}

it('crea el bucket con CORS y la regla de limpieza', function (): void {
    $commands = [];
    fakeS3([
        new S3Exception('no existe', Mockery::mock(CommandInterface::class), ['code' => 'NotFound', 'response' => new GuzzleHttp\Psr7\Response(404)]),
        new Result,
        new Result,
        new Result,
    ], $commands);

    $this->artisan('media:prepare-bucket')
        ->expectsOutputToContain('Bucket social-media creado.')
        ->expectsOutputToContain('Bucket social-media listo')
        ->assertSuccessful();

    expect(array_map(static fn (CommandInterface $c): string => $c->getName(), $commands))
        ->toBe(['HeadBucket', 'CreateBucket', 'PutBucketCors', 'PutBucketLifecycleConfiguration'])
        ->and($commands[2]['CORSConfiguration']['CORSRules'][0])
        ->toMatchArray(['AllowedOrigins' => ['http://localhost:8030'], 'AllowedMethods' => ['GET', 'HEAD', 'PUT']])
        ->and($commands[3]['LifecycleConfiguration']['Rules'][0])
        ->toMatchArray(['Filter' => ['Prefix' => 'livewire-tmp/'], 'Expiration' => ['Days' => 1], 'Status' => 'Enabled']);
});

it('si el bucket existe solo actualiza sus reglas', function (): void {
    $commands = [];
    fakeS3([new Result, new Result, new Result], $commands);

    $this->artisan('media:prepare-bucket')
        ->doesntExpectOutputToContain('creado')
        ->assertSuccessful();

    expect($commands)->toHaveCount(3);
});

it('avisa si el bucket no acepta la regla de limpieza', function (): void {
    $commands = [];
    fakeS3([
        new Result,
        new Result,
        new S3Exception('x', Mockery::mock(CommandInterface::class), ['code' => 'NotImplemented', 'message' => 'Lifecycle no soportado']),
    ], $commands);

    $this->artisan('media:prepare-bucket')
        ->expectsOutputToContain('El bucket no aceptó la regla de limpieza: Lifecycle no soportado')
        ->assertFailed();
});

it('falla si el disco de medios no es S3', function (): void {
    Storage::fake('media');

    $this->artisan('media:prepare-bucket')
        ->expectsOutputToContain('El disco media no es un bucket S3.')
        ->assertFailed();
});
