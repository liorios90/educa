<?php

namespace App\Models;

use App\Enums\BaseInforme;
use Database\Factories\InformeDisenoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['establecimiento_id', 'user_id', 'nombre', 'base', 'bloques', 'activo'])]
class InformeDiseno extends Model
{
    /** @use HasFactory<InformeDisenoFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'activo' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base' => BaseInforme::class,
            'bloques' => 'array',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Establecimiento, $this>
     */
    public function establecimiento(): BelongsTo
    {
        return $this->belongsTo(Establecimiento::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
