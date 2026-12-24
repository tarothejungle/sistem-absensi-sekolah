<?php

namespace App\Http\Controllers;

use App\Services\SystemMaintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaintenanceController extends Controller
{
    public function __construct(private readonly SystemMaintenance $maintenance) {}

    public function index()
    {
        return view('admin.maintenance.index', [
            'current' => $this->maintenance->current(),
            'reviews' => DB::table('maintenance_reviews as reviews')
                ->join('teachers', 'teachers.id', '=', 'reviews.teacher_id')
                ->leftJoin('attendance_sessions as sessions', 'sessions.id', '=', 'reviews.session_id')
                ->whereNull('resolved_at')
                ->select('reviews.*', 'teachers.nama_lengkap', 'sessions.nama_sesi')
                ->orderBy('date')
                ->orderBy('teachers.nama_lengkap')
                ->paginate(20),
            'history' => DB::table('maintenance_periods as periods')
                ->leftJoin('users as starters', 'starters.id', '=', 'periods.started_by')
                ->whereNotNull('ended_at')
                ->select('periods.*', 'starters.name as starter')
                ->orderByDesc('periods.id')
                ->limit(10)
                ->get(),
        ]);
    }

    public function start(Request $request)
    {
        $wasActive = $this->maintenance->current() !== null;
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'estimated_end' => ['nullable', 'date', 'after:now'],
        ]);
        $this->maintenance->start($request->user(), $data['reason'], $data['estimated_end'] ?? null);

        return back()->with('success', $wasActive
            ? 'Pesan maintenance sudah disimpan.'
            : 'Maintenance dimulai. Sekarang hanya super admin yang bisa memakai aplikasi.');
    }

    public function end(Request $request)
    {
        $this->maintenance->end($request->user());

        return back()->with('success', 'Maintenance selesai. Aplikasi sudah bisa dipakai lagi.');
    }

    public function resolve(Request $request, int $review)
    {
        $data = $request->validate(['resolution' => ['required', 'string', 'max:2000']]);
        $query = DB::table('maintenance_reviews')->where('id', $review);
        abort_unless($query->exists(), 404);
        $query->whereNull('resolved_at')->update($data + ['resolved_by' => $request->user()->id, 'resolved_at' => now()]);

        return back()->with('success', 'Hasil pengecekan sudah dicatat.');
    }
}
