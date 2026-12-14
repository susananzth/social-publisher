<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // Ruta en el disco `media` (bucket). Cambia si el archivo se convierte.
            $table->string('path');
            $table->string('thumbnail_path')->nullable();
            $table->string('original_name');
            $table->string('status');
            // Lo que sigue se completa al procesar el archivo (ffprobe).
            $table->string('kind')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->decimal('frame_rate', 6, 2)->nullable();
            $table->text('error')->nullable();
            $table->timestampsTz();

            $table->index(['brand_id', 'created_at']);
        });

        // Archivos de cada publicación, en orden (un carrusel tiene varios).
        Schema::create('post_media', function (Blueprint $table): void {
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            // Un archivo en uso no se puede borrar de la biblioteca. NO ACTION (y no RESTRICT) a
            // propósito: se revisa al final de la sentencia, así borrar la marca entera funciona.
            $table->foreignId('media_asset_id')->constrained();
            $table->unsignedSmallInteger('position');

            $table->primary(['post_id', 'media_asset_id']);
            $table->index('media_asset_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_media');
        Schema::dropIfExists('media_assets');
    }
};
