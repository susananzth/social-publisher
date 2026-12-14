<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->unsignedSmallInteger('attempts')->default(0)->after('last_error');
            // Hasta cuándo esperar antes de reintentar; vacío = sin espera.
            $table->timestampTz('next_attempt_at')->nullable()->after('attempts');
        });

        Schema::create('post_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('outcome');
            $table->text('message')->nullable();
            $table->boolean('retryable')->default(false);
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at');

            $table->unique(['post_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_attempts');
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropColumn(['attempts', 'next_attempt_at']);
        });
    }
};
