<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_assets', function (Blueprint $table): void {
            // Cuándo se borró el original por la retención; quedan la miniatura y el registro.
            $table->timestampTz('original_pruned_at')->nullable()->after('error');
            // Cuándo se avisó que un archivo sin usar va a caducar (se avisa una sola vez).
            $table->timestampTz('expiry_notified_at')->nullable()->after('original_pruned_at');
        });

        Schema::table('brands', function (Blueprint $table): void {
            // Cuota de medios de la marca, en MB; vacío = la general de config/media.php.
            $table->unsignedInteger('media_quota_mb')->nullable()->after('timezone');
        });
    }

    public function down(): void
    {
        Schema::table('brands', function (Blueprint $table): void {
            $table->dropColumn('media_quota_mb');
        });
        Schema::table('media_assets', function (Blueprint $table): void {
            $table->dropColumn(['original_pruned_at', 'expiry_notified_at']);
        });
    }
};
