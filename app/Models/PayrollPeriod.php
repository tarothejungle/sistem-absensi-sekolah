<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollPeriod extends Model
{
    protected $fillable = [
        'tahun',
        'bulan',
        'tanggal_mulai',
        'tanggal_selesai',
        'status',
        'generated_by',
        'finalized_by',
        'finalized_at',
    ];

    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'finalized_at' => 'datetime',
    ];

    public static function existsFor(CarbonInterface $date): bool
    {
        return static::where('tahun', $date->year)->where('bulan', $date->month)->exists();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function audits(): HasMany
    {
        return $this->hasMany(PayrollAuditLog::class)->latest();
    }

    public function getNamaPeriodeAttribute(): string
    {
        return Carbon::create($this->tahun, $this->bulan)->translatedFormat('F Y');
    }
}
