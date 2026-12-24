<?php

namespace App\Http\Controllers;

use App\Models\PayrollPeriod;
use App\Services\AttendanceRecoveryService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AttendanceRecoveryController extends Controller
{
    public function __construct(private readonly AttendanceRecoveryService $service) {}

    public function index()
    {
        return view('admin.recovery.index', [
            'batches' => DB::table('attendance_recovery_batches as batches')
                ->leftJoin('users as actors', 'actors.id', '=', 'batches.actor_id')
                ->leftJoin('users as cancellers', 'cancellers.id', '=', 'batches.cancelled_by')
                ->where('batches.status', '!=', 'preview')
                ->select('batches.id', 'filename', 'start_date', 'end_date', 'reason', 'batches.status', 'batches.updated_at', 'cancel_reason', 'actors.name as actor', 'cancellers.name as canceller')
                ->selectSub(DB::table('attendance_recovery_changes')->selectRaw('count(*)')->whereColumn('batch_id', 'batches.id'), 'total')
                ->orderByDesc('batches.id')
                ->paginate(10),
        ]);
    }

    public function template()
    {
        $book = $this->service->template();

        return response()->streamDownload(function () use ($book): void {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, 'templat-pemulihan-absensi.xlsx', ['Cache-Control' => 'private, no-store']);
    }

    public function preview(Request $request)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:2048'],
            'start_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:today',
                function (string $attribute, string $value, \Closure $fail) use ($request): void {
                    $start = $request->input('start_date');
                    if (Carbon::hasFormat($start, 'Y-m-d') && Carbon::hasFormat($value, 'Y-m-d')
                        && Carbon::parse($start)->diffInDays($value) >= AttendanceRecoveryService::MAX_DAYS) {
                        $fail('Paling lama '.AttendanceRecoveryService::MAX_DAYS.' hari untuk satu berkas.');
                    }
                }],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $batchId = $this->service->preview(
            $request->user(),
            $data['file']->getRealPath(),
            $data['file']->getClientOriginalName(),
            $data['start_date'],
            $data['end_date'],
            $data['reason'],
        );

        return redirect()->route('admin.recovery.show', $batchId);
    }

    public function show(Request $request, int $batch)
    {
        $batch = DB::table('attendance_recovery_batches')->where('status', 'preview')->where('actor_id', $request->user()->id)->find($batch);
        abort_unless($batch, 404);

        return view('admin.recovery.show', [
            'batch' => $batch,
            // Yang bermasalah ditaruh di atas supaya langsung kelihatan; kuncinya tetap nomor urut baris.
            'rows' => collect(json_decode($batch->rows, true))->sortBy(fn (array $row) => ['invalid' => 0, 'valid' => 1, 'identik' => 2][$row['state']]),
        ]);
    }

    public function commit(Request $request, int $batch)
    {
        $data = $request->validate([
            'selected' => ['required', 'array'],
            'selected.*' => ['integer', 'min:0'],
            'verified' => ['accepted'],
        ], ['selected.required' => 'Pilih dulu baris yang mau disimpan.']);

        $count = $this->service->commit($request->user(), $batch, array_map('intval', $data['selected']));
        $dates = DB::table('attendance_recovery_batches')->find($batch);
        $hasPayroll = PayrollPeriod::existsFor(Carbon::parse($dates->start_date)) || PayrollPeriod::existsFor(Carbon::parse($dates->end_date));

        return redirect()->route('admin.recovery.index')->with('success', $count.' absen sudah disimpan.'
            .($hasPayroll ? ' Gaji bulan itu sudah dihitung, jadi hitung ulang di menu Gaji.' : ''));
    }

    public function cancel(Request $request, int $batch)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']]);
        $this->service->cancel($request->user(), $batch, $data['reason']);

        return back()->with('success', 'Pemulihan dibatalkan. Absennya kembali seperti semula.');
    }
}
