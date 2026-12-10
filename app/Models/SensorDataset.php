<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SensorDataset extends Model
{
    use HasUuids, SoftDeletes;

    protected $primaryKey = 'sensor_dataset_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'file_size_bytes' => 'integer',
            'progress_percent' => 'integer',
            'recorded_start_at' => 'datetime',
            'recorded_end_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function flight(): BelongsTo
    {
        return $this->belongsTo(FlightSession::class, 'flight_session_id', 'flight_session_id');
    }

    public function sensor(): BelongsTo
    {
        return $this->belongsTo(DroneSensor::class, 'sensor_id', 'sensor_id');
    }

    public function activeProcessingJob(): BelongsTo
    {
        return $this->belongsTo(ProcessingJob::class, 'active_processing_job_id', 'processing_job_id');
    }

    public function isE57(): bool
    {
        return strcasecmp((string) $this->file_format, 'E57') === 0
            || str_ends_with(strtolower((string) $this->file_name), '.e57');
    }
}
