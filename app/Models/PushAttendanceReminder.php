<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushAttendanceReminder extends Model
{
    protected $fillable = [
        'user_id',
        'attendance_session_id',
        'reminder_date',
        'reminder_type',
        'reminder_stage',
        'last_attempted_at',
        'attempt_count',
        'status',
        'claimed_at',
        'failed_at',
        'sent_at',
    ];

    protected $casts = [
        'reminder_date' => 'date',
        'last_attempted_at' => 'datetime',
        'attempt_count' => 'integer',
        'claimed_at' => 'datetime',
        'failed_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendanceSession(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class);
    }
}
