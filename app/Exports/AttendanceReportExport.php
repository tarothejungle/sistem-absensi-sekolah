<?php

namespace App\Exports;

use App\Models\Attendance;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromView;

class AttendanceReportExport implements FromView
{
    protected $filters;

    public function __construct($filters = [])
    {
        $this->filters = $filters;
    }

    public function view(): View
    {
        $attendances = self::query($this->filters)
            ->orderBy('tanggal')
            ->orderBy('check_in_time')
            ->get();

        return view('report.export_excel', compact('attendances'));
    }

    public static function query(array $filters): Builder
    {
        return Attendance::with(['teacher.user', 'temporaryLeaveRequest'])
            ->when($filters['start_date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('tanggal', '>=', $date))
            ->when($filters['end_date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('tanggal', '<=', $date))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status_kehadiran', $status));
    }
}
