<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSession;
use App\Services\AttendanceWindowService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AttendanceSessionController extends Controller
{
    public function index()
    {
        $sessions = AttendanceSession::orderBy('jam_masuk')->get();

        return view('admin.attendance-sessions.index', compact('sessions'));
    }

    public function create()
    {
        $session = null;

        return view('admin.attendance-sessions.form', compact('session'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        $timeErrors = $this->validateTimeConsistency($data);

        if (! empty($timeErrors)) {
            return back()
                ->withInput()
                ->withErrors(['time_consistency' => implode(' ', $timeErrors)]);
        }

        AttendanceSession::create($data);

        return redirect()
            ->route('admin.attendance-sessions.index')
            ->with('success', 'Sesi sudah ditambahkan.');
    }

    public function edit(AttendanceSession $session)
    {
        return view('admin.attendance-sessions.form', compact('session'));
    }

    public function update(Request $request, AttendanceSession $session)
    {
        $data = $request->validate($this->rules());

        $timeErrors = $this->validateTimeConsistency($data);

        if (! empty($timeErrors)) {
            return back()
                ->withInput()
                ->withErrors(['time_consistency' => implode(' ', $timeErrors)]);
        }

        $session->update($data);

        return redirect()
            ->route('admin.attendance-sessions.index')
            ->with('success', 'Sesi sudah disimpan.');
    }

    public function bulkDestroy(Request $request)
    {
        $data = $request->validate([
            'session_ids' => 'required|array|min:1',
            'session_ids.*' => 'exists:attendance_sessions,id',
        ]);

        if (AttendanceSession::whereIn('id', $data['session_ids'])->inUse()->exists()) {
            return back()->with('error', 'Tidak ada yang dihapus, karena sebagian sesinya masih dipakai di jadwal guru, piket, atau riwayat absen. Nonaktifkan saja sesinya.');
        }

        AttendanceSession::whereIn('id', $data['session_ids'])->delete();

        return back()->with('success', 'Sesi yang dicentang sudah dihapus.');
    }

    public function destroy(AttendanceSession $session)
    {
        if (AttendanceSession::whereKey($session->id)->inUse()->exists()) {
            return back()->with('error', 'Sesi ini masih dipakai di jadwal guru, piket, atau riwayat absen, jadi tidak bisa dihapus. Nonaktifkan saja sesinya.');
        }

        $session->delete();

        return back()->with('success', 'Sesi sudah dihapus.');
    }

    public function toggle(AttendanceSession $session)
    {
        $session->update([
            'status' => $session->status === 'aktif' ? 'nonaktif' : 'aktif',
        ]);

        return back()->with('success', $session->nama_sesi.($session->status === 'aktif' ? ' diaktifkan.' : ' dinonaktifkan.'));
    }

    private function rules(): array
    {
        return [
            'nama_sesi' => 'required|string|max:100',
            'jam_masuk' => 'required|date_format:H:i',
            'jam_pulang' => 'required|date_format:H:i',
            'toleransi_terlambat' => 'required|integer|min:0',
            'batas_check_in_mulai' => 'required|date_format:H:i',
            'batas_check_in_selesai' => 'required|date_format:H:i',
            'batas_check_out_mulai' => 'required|date_format:H:i',
            'batas_check_out_selesai' => 'required|date_format:H:i',
            'status' => 'required|in:aktif,nonaktif',
        ];
    }

    private function validateTimeConsistency(array $data): array
    {
        $errors = [];
        $session = new AttendanceSession($data);
        $window = app(AttendanceWindowService::class)->resolve($session, Carbon::parse('2026-01-05', config('app.timezone')));
        $toleransi = (int) $data['toleransi_terlambat'];

        if ($window['batas_tepat_waktu']->gt($window['check_in_selesai'])) {
            $errors[] = 'Absen masuk ditutup pukul '.substr($data['batas_check_in_selesai'], 0, 5).', padahal dengan toleransi '.$toleransi.' menit guru masih tepat waktu sampai '.$window['batas_tepat_waktu']->format('H:i').'. Mundurkan jam tutupnya atau kurangi toleransinya.';
        }

        if ($window['check_in_mulai']->equalTo($window['check_in_selesai'])) {
            $errors[] = 'Jam buka dan tutup absen masuk tidak boleh sama.';
        } elseif ($window['check_in_mulai']->diffInMinutes($window['check_in_selesai']) > 720) {
            $errors[] = 'Absen masuk paling lama dibuka 12 jam.';
        }

        if ($window['check_out_mulai']->equalTo($window['check_out_selesai'])) {
            $errors[] = 'Jam buka dan tutup absen pulang tidak boleh sama.';
        } elseif ($window['check_out_mulai']->diffInMinutes($window['check_out_selesai']) > 720) {
            $errors[] = 'Absen pulang paling lama dibuka 12 jam.';
        }

        return $errors;
    }
}
