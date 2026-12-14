<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\HashtagGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * Grupo de hashtags guardado por la marca ("Verano", "Recetas"…) para insertar en un texto.
 *
 * @property int $id
 * @property int $brand_id
 * @property string $name
 * @property list<string> $hashtags Sin el "#".
 * @property-read Brand $brand
 */
#[Fillable(['name', 'hashtags'])]
final class HashtagGroup extends Model
{
    /** @use HasFactory<HashtagGroupFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** Las etiquetas listas para pegar en un texto: "#verano #playa". */
    public function asText(): string
    {
        return implode(' ', array_map(static fn (string $tag): string => '#'.$tag, $this->hashtags));
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return ['hashtags' => 'array'];
    }
}
