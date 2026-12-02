<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestDonor extends Model
{
    use HasFactory;

    protected $fillable = [
        'request_id',
        'donor_id',
        'status',
        'sent_at',
        'opened_at',
        'otw_at',
        'expires_at',
        'arrived_at',
        'wave_number',
        'distance_km',
        'response_deadline',
        'screening_result',
        'screening_version',
        'screened_at',
        'cancelled_by',
        'cancellation_reason',
        'arrival_code',
        'arrival_code_hash',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'opened_at' => 'datetime',
            'otw_at' => 'datetime',
            'expires_at' => 'datetime',
            'arrived_at' => 'datetime',
            'response_deadline' => 'datetime',
            'screened_at' => 'datetime',
            'distance_km' => 'decimal:2',
            'arrival_code' => 'encrypted',
        ];
    }

    public function bloodRequest(): BelongsTo
    {
        return $this->belongsTo(BloodRequest::class, 'request_id');
    }

    public function donor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'donor_id');
    }
}
