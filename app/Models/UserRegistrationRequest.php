<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserRegistrationRequest extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'user_registration_requests';

    protected $primaryKey = 'registration_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'organization_id',
        'first_name',
        'middle_name',
        'last_name',
        'username',
        'email',
        'password',
        'requested_role_code',
        'requested_department',
        'position_title',
        'status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
        'created_user_id',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'user_id')->withTrashed();
    }

    public function createdUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_user_id', 'user_id')->withTrashed();
    }
}
