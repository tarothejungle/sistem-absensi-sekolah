<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceCorrection extends Model
{
    public const STATUS_LABELS = [
        'pending' => 'Menunggu',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
        'revoked' => 'Persetujuan dicabut',
        'invalid' => 'Tidak berlaku lagi',
    ];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    protected $casts = ['quota_month' => 'date', 'original' => 'array'];

    public function events(): HasMany
    {
        return $this->hasMany(AttendanceCorrectionEvent::class, 'correction_id')->orderBy('id');
    }
}
