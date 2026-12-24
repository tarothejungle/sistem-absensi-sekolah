<?php

namespace App\Http\Controllers;

use App\Exports\InfalReportExport;
use App\Support\InfalReportRow;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class InfalReportController extends Controller
{
    private array $reportRoles = ['bendahara', 'super_admin', 'kepala_sekolah'];

    public function index(Request $request)
    {
        $this->authorizeReportAccess();
        $this->validateDateFilters($request);

        $perPage = $this->resolvePerPage($request);

        $items = $this->filteredInfalQuery($request)
            ->orderBy('lr.tanggal_mulai', 'asc')
            ->paginate($perPage)
            ->withQueryString();

        $items->through($this->decorateRow(...));

        return view('infal_report.index', compact('items'));
    }

    public function pdf(Request $request)
    {
        $this->authorizeReportAccess();
        $this->validateDateFilters($request);

        $items = $this->filteredInfalQuery($request)
            ->orderBy('lr.tanggal_mulai', 'asc')
            ->get()
            ->map($this->decorateRow(...));

        $pdf = Pdf::loadView('infal_report.pdf', [
            'items' => $items,
            'tanggal_mulai' => $request->tanggal_mulai,
            'tanggal_selesai' => $request->tanggal_selesai,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('rekap-guru-infal.pdf');
    }

    public function excel(Request $request)
    {
        $this->authorizeReportAccess();
        $this->validateDateFilters($request);

        return Excel::download(
            new InfalReportExport($request->tanggal_mulai, $request->tanggal_selesai),
            'rekap-guru-infal.xlsx'
        );
    }

    private function filteredInfalQuery(Request $request)
    {
        return InfalReportExport::query($request->tanggal_mulai, $request->tanggal_selesai);
    }

    private function decorateRow(object $row): object
    {
        $row->tanggal_label = InfalReportRow::formatTanggalLabel($row);

        return $row;
    }

    private function authorizeReportAccess(): void
    {
        if (! auth()->check() || ! in_array(auth()->user()->role, $this->reportRoles, true)) {
            abort(403, 'Rekap ini bukan untuk akun Anda.');
        }
    }

    private function validateDateFilters(Request $request): void
    {
        $validator = validator($request->all(), [
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
        ]);
        $validator->after(function ($validator) use ($request): void {
            if (! $request->filled('tanggal_mulai') || ! $request->filled('tanggal_selesai') || $validator->errors()->isNotEmpty()) {
                return;
            }
            if (Carbon::parse($request->tanggal_mulai)->diffInDays(Carbon::parse($request->tanggal_selesai)) > 366) {
                $validator->errors()->add('tanggal_selesai', 'Rekap paling panjang satu tahun. Pilih tanggal yang lebih dekat.');
            }
        });
        $validator->validate();
    }
}
