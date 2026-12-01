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
