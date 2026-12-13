<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            // Un borrador puede no tener cuenta todavía; si se borra la cuenta, vuelve a quedar sin ella.
            $table->foreignId('social_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->text('caption')->nullable();
            $table->string('status');
            $table->timestampTz('scheduled_at')->nullable();
            // Clave única por publicación: un reintento nunca publica dos veces.
            $table->uuid('idempotency_key')->unique();
            $table->timestampTz('published_at')->nullable();
            $table->string('external_id')->nullable();
            $table->string('external_url')->nullable();
            $table->text('last_error')->nullable();
            $table->timestampsTz();

            // El programador busca las programadas que ya vencieron.
            $table->index(['status', 'scheduled_at']);
            $table->index(['brand_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
