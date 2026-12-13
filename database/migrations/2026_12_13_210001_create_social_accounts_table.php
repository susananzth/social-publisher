<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('network');
            // ID de la página o cuenta en la red.
            $table->string('external_id');
            $table->string('name');
            $table->string('username')->nullable();
            // Cifrado con el cast `encrypted` del modelo.
            $table->text('access_token')->nullable();
            $table->timestampTz('token_expires_at')->nullable();
            $table->string('status');
            $table->timestampsTz();

            $table->unique(['brand_id', 'network', 'external_id']);
            $table->index('token_expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
