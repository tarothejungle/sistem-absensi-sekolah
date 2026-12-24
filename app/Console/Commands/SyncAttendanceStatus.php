<?php

namespace App\Console\Commands;

use App\Services\DailyAttendanceStatusService;
use App\Services\SystemMaintenance;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncAttendanceStatus extends Command
{
    protected $signature = 'attendance:sync-status {--date= : Tanggal target (Y-m-d), default hari ini}';

    protected $description = 'Sinkronkan status kehadiran otomatis (alfa, izin, hadir tidak lengkap) untuk tanggal tertentu';

    public function handle(DailyAttendanceStatusService $service, SystemMaintenance $maintenance): int
    {
        if ($maintenance->current()) {
            $this->info('Sinkronisasi ditunda selama maintenance.');

            return self::SUCCESS;
        }

        $periods = collect();
        $date = $this->option('date');

        if ($date !== null) {
            try {
                $target = Carbon::createFromFormat('Y-m-d', $date, config('app.timezone'))->startOfDay();
            } catch (\Throwable) {
                $this->error('Format tanggal tidak valid. Gunakan Y-m-d.');

                return self::FAILURE;
            }
            $targets = collect([$target]);
        } else {
            $today = now(config('app.timezone'))->startOfDay();
            $targets = collect([$today->copy()->subDay(), $today]);

            // Hari-hari selama maintenance belum pernah disinkronkan, termasuk sehari sebelumnya untuk sesi yang lewat tengah malam.
            $periods = DB::table('maintenance_periods')->whereNotNull('ended_at')->whereNull('reconciled_at')->get();
            $targets = $periods
                ->flatMap(fn (object $period) => iterator_to_array(CarbonPeriod::create(
                    Carbon::parse($period->started_at, config('app.timezone'))->startOfDay()->subDay(),
                    Carbon::parse($period->ended_at, config('app.timezone'))->startOfDay(),
                )))
                ->concat($targets)
                ->unique(fn (Carbon $date) => $date->toDateString())
                ->values();
        }

        $reviewed = 0;
        foreach ($targets as $target) {
            $reviewed += $service->syncForDate($target->toDateString())->count();
        }

        DB::table('maintenance_periods')->whereIn('id', $periods->pluck('id'))->update(['reconciled_at' => now()]);

        $labels = $targets->map->toDateString()->join(', ');
        $this->info("Sinkronisasi status kehadiran {$labels} selesai. {$reviewed} baris absensi ditinjau.");

        return self::SUCCESS;
    }
}
