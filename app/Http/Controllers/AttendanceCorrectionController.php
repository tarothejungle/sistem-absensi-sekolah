<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceCorrectionEvent;
use App\Services\AttendanceCorrectionService;
use Illuminate\Http\Request;

class AttendanceCorrectionController extends Controller
{
    public function __construct(private readonly AttendanceCorrectionService $service) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $isAdmin = $user->role === 'super_admin';
        $teacher = $isAdmin ? null : $user->teacher;

        if (! $isAdmin && ! $teacher) {
            return redirect()
                ->route('profile.edit')
                ->with('error', 'Akun ini belum terhubung ke data guru. Hubungi admin sekolah.');
        }

        $this->service->reconcile();

        return view('corrections.index', [
            'isAdmin' => $isAdmin,
            'settings' => $this->service->settings(),
            'quota' => $teacher ? $this->service->quota($teacher->id) : null,
            'eligible' => $teacher ? $this->service->eligibleFor($teacher) : collect(),
            'corrections' => AttendanceCorrection::with('events.actor')
                ->when($teacher, fn ($query) => $query->where('teacher_id', $teacher->id))
                ->orderByRaw("status = 'pending' DESC")
                ->orderByDesc('id')
                ->paginate(20),
            'settingEvents' => $isAdmin
                ? AttendanceCorrectionEvent::with('actor')->whereNull('correction_id')->latest('id')->limit(10)->get()
                : collect(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'attendance_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:2000'],
            'confirmed' => ['accepted'],
        ]);

        $this->service->reconcile();
        $this->service->submit($request->user(), (int) $data['attendance_id'], $data['reason']);

        return back()->with('success', 'Pengajuan terkirim. Tunggu jawaban admin.');
    }

    public function decide(Request $request, AttendanceCorrection $correction)
    {
        $data = $request->validate([
            'action' => ['required', 'in:approved,rejected,revoked,cancelled'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        return back()->with('success', $this->service->decide($request->user(), $correction, $data['action'], $data['reason'] ?? null));
    }

    public function configure(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'quota' => ['required', 'integer', 'min:0', 'max:100'],
        ]);
        $this->service->configure($request->user(), (bool) $data['enabled'], (int) $data['quota']);

        return back()->with('success', 'Aturan koreksi disimpan. Jatah barunya berlaku mulai bulan depan.');
    }

    public function resetQuota(Request $request)
    {
        $count = $this->service->resetQuota($request->user());

        return back()->with('success', $count
            ? 'Jatah bulan ini dikembalikan, '.$count.' koreksi.'
            : 'Belum ada jatah yang terpakai bulan ini.');
    }
}
