<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizationRequest extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'organization_requests';

    protected $primaryKey = 'request_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $attributes = [
        'status' => 'pending',
    ];

    protected $fillable = [
        'organization_name',
        'organization_type',
        'contact_name',
        'contact_email',
        'contact_phone',
        'address',
        'justification',
        'status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
        'created_organization_id',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'user_id');
    }

    public function createdOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'created_organization_id', 'organization_id');
    }
}
