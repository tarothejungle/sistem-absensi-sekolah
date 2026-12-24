<?php

namespace App\Http\Controllers;

use App\Models\HolidaySetting;
use App\Services\DailyAttendanceStatusService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HolidaySettingController extends Controller
{
    public function index()
    {
        $holidays = HolidaySetting::orderByDesc('tanggal')
            ->paginate(10);

        return view('admin.holidays.index', compact('holidays'));
    }

    public function store(Request $request)
    {
        $data = $this->validatedData($request);

        $this->clearAutomaticStatuses(HolidaySetting::create($data));

        return back()->with('success', 'Hari libur sudah ditambahkan.');
    }

    public function update(Request $request, HolidaySetting $holiday)
    {
        $data = $this->validatedData($request, $holiday);

        $holiday->update($data);
        $this->clearAutomaticStatuses($holiday);

        return back()->with('success', 'Hari libur sudah disimpan.');
    }

    public function destroy(HolidaySetting $holiday)
    {
        $holiday->delete();

        return back()->with('success', 'Hari libur sudah dihapus.');
    }

    public function toggle(HolidaySetting $holiday)
    {
        $holiday->update([
            'status' => $holiday->status === 'aktif' ? 'nonaktif' : 'aktif',
        ]);
        $this->clearAutomaticStatuses($holiday);

        return back()->with('success', $holiday->nama_libur.($holiday->status === 'aktif' ? ' diaktifkan.' : ' dinonaktifkan.'));
    }

    /**
     * Libur yang baru ditetapkan setelah harinya lewat harus menghapus alfa otomatis,
     * karena scheduler hanya meninjau kemarin dan hari ini. Absensi nyata tidak disentuh.
     */
    private function clearAutomaticStatuses(HolidaySetting $holiday): void
    {
        if ($holiday->status === 'aktif' && $holiday->tanggal->toDateString() <= now(config('app.timezone'))->toDateString()) {
            app(DailyAttendanceStatusService::class)->syncForDate($holiday->tanggal->toDateString());
        }
    }

    private function validatedData(Request $request, ?HolidaySetting $holiday = null): array
    {
        $uniqueDateRule = Rule::unique('holiday_settings', 'tanggal');

        if ($holiday) {
            $uniqueDateRule->ignore($holiday->id);
        }

        return $request->validate([
            'tanggal' => [
                'required',
                'date',
                $uniqueDateRule,
            ],
            'nama_libur' => ['required', 'string', 'max:120'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
        ]);
    }
}
