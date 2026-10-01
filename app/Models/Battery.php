<?php

namespace App\Models;

use App\Models\Concerns\HasIsDeleted;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Battery extends Model
{
    use HasFactory, HasUuids, SoftDeletes, HasIsDeleted;

    protected $table = 'batteries';

    protected $primaryKey = 'battery_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'organization_id',
        'battery_code',
        'battery_type',
        'capacity_mah',
        'voltage',
        'status',
    ];

    protected $casts = [
        'capacity_mah' => 'decimal:2',
        'voltage' => 'decimal:2',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(
            Organization::class,
            'organization_id',
            'organization_id'
        );
    }
}