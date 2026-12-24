<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherSalary extends Model
{
    protected $fillable = [
        'teacher_id',
        'gaji_pokok',
        'potongan_per_absen',
        'keterangan',
    ];

    protected $casts = [
        'gaji_pokok' => 'decimal:2',
        'potongan_per_absen' => 'decimal:2',
    ];

    public static function ensureFor(Teacher $teacher): self
    {
        return self::firstOrCreate(
            ['teacher_id' => $teacher->id],
            [
                'gaji_pokok' => 0,
                'potongan_per_absen' => 20000,
                'keterangan' => 'Diisi otomatis, bisa diubah bendahara.',
            ],
        );
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
