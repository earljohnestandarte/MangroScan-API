<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SpeciesGrowthModel extends Model
{
    use HasUuids;

    protected $table = 'species_growth_models';

    protected $primaryKey = 'growth_model_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'species_id',
        'model_name',
        'formula_type',
        'formula_expression',
        'min_height_meters',
        'max_height_meters',
        'source_reference',
        'confidence_notes',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'min_height_meters' => 'decimal:2',
            'max_height_meters' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function species(): BelongsTo
    {
        return $this->belongsTo(MangroveSpecies::class, 'species_id', 'species_id');
    }

    public function ageEstimations(): HasMany
    {
        return $this->hasMany(AgeEstimation::class, 'growth_model_id', 'growth_model_id');
    }
}
