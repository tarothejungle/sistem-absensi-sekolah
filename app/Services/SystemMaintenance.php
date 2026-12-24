<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class SystemMaintenance
{
    /** Maintenance yang sedang berjalan, atau null. */
    public function current(): ?object
    {
        return DB::table('maintenance_periods')->whereNull('ended_at')->first();
    }

    public function start(User $actor, string $reason, ?string $estimatedEnd): void
    {
        $data = ['reason' => $reason, 'estimated_end' => $estimatedEnd];

        if ($current = $this->current()) {
            DB::table('maintenance_periods')->where('id', $current->id)->update($data);

            return;
        }

        DB::table('maintenance_periods')->insert($data + ['started_by' => $actor->id, 'started_at' => now()]);
    }

    public function end(User $actor): void
    {
        DB::table('maintenance_periods')->whereNull('ended_at')->update(['ended_by' => $actor->id, 'ended_at' => now()]);
    }

    /**
     * Batas absen yang jatuh saat maintenance tidak boleh otomatis jadi alfa atau tidak absen pulang,
     * karena orangnya memang tidak bisa membuka aplikasi. Dicatat supaya admin memeriksanya.
     */
    public function needsReview(int $teacherId, string $date, ?int $sessionId, string $kind, CarbonInterface $cutoff): bool
    {
        $affected = DB::table('maintenance_periods')
            ->where('started_at', '<=', $cutoff)
            ->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>=', $cutoff))
            ->exists();

        if ($affected) {
            DB::table('maintenance_reviews')->insertOrIgnore([
                'teacher_id' => $teacherId,
                'date' => $date,
                'session_id' => $sessionId ?? 0,
                'kind' => $kind,
                'cutoff' => $cutoff,
            ]);
        }

        return $affected;
    }
}
