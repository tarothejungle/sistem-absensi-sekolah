<?php

namespace App\Http\Controllers;

use App\Exports\AttendanceReportExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $query = AttendanceReportExport::query($filters);
        $statusCounts = (clone $query)
            ->selectRaw('status_kehadiran, COUNT(*) as aggregate')
            ->groupBy('status_kehadiran')
            ->pluck('aggregate', 'status_kehadiran');
        $attendances = $query
            ->orderBy('tanggal', 'asc')
            ->orderBy('check_in_time', 'asc')
            ->paginate(25)
            ->withQueryString();

        return view('report.index', compact(
            'attendances',
            'statusCounts'
        ));
    }

    public function exportExcel(Request $request)
    {
        $filters = $this->validatedFilters($request);

        return Excel::download(
            new AttendanceReportExport($filters),
            'laporan-absensi.xlsx'
        );
    }

    public function exportPdf(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $streamUrl = route('reports.stream.pdf', $filters);
        $downloadUrl = route('reports.download.pdf', $filters);

        return view('report.preview_pdf', compact('streamUrl', 'downloadUrl'));
    }

    public function streamPdf(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $attendances = AttendanceReportExport::query($filters)
            ->orderBy('tanggal', 'asc')
            ->orderBy('check_in_time', 'asc')
            ->get();

        return Pdf::loadView('report.export_pdf', compact('attendances'))
            ->setPaper('a4', 'landscape')
            ->stream('laporan-absensi.pdf');
    }

    public function downloadPdf(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $attendances = AttendanceReportExport::query($filters)
            ->orderBy('tanggal', 'asc')
            ->orderBy('check_in_time', 'asc')
            ->get();

        $pdf = Pdf::loadView('report.export_pdf', compact('attendances'))
            ->setPaper('a4', 'landscape');

        return $pdf->download('laporan-absensi.pdf');
    }

    private function validatedFilters(Request $request): array
    {
        $validator = validator($request->all(), [
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'status' => 'nullable|in:hadir,terlambat,hadir_tidak_lengkap,izin,sakit,cuti,tugas_luar,alfa',
        ]);
        $validator->after(function ($validator) use ($request): void {
            if (! $request->filled('start_date') || ! $request->filled('end_date') || $validator->errors()->isNotEmpty()) {
                return;
            }
            $start = Carbon::parse($request->input('start_date'));
            $end = Carbon::parse($request->input('end_date'));
            if ($start->diffInDays($end) > 366) {
                $validator->errors()->add('end_date', 'Rekap paling panjang satu tahun. Pilih tanggal yang lebih dekat.');
            }
        });

        return $validator->validate();
    }
}
