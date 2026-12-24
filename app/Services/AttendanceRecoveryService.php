<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceSession;
use App\Models\PayrollPeriod;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use ZipArchive;

class AttendanceRecoveryService
{
    public const HEADERS = ['ID pegawai', 'Nama', 'Tanggal', 'ID sesi', 'Nama sesi', 'Jam masuk', 'Jam pulang'];

    public const MAX_DAYS = 31;

    private const SHEET = 'Pemulihan';

    private const MAX_ROWS = 2000;

    /** Centang tiap baris dikirim lewat formulir, dan PHP membuang isian di atas max_input_vars (bawaan 1000). */
    private const MAX_FILLED_ROWS = 900;

    private const MAX_UNZIPPED_BYTES = 16 * 1024 * 1024;

    public function __construct(
        private readonly WorkScheduleResolver $scheduleResolver,
        private readonly AttendanceWindowService $windowService,
        private readonly DailyAttendanceStatusService $dailyStatus,
        private readonly TemporaryLeaveAttendancePolicy $temporaryLeavePolicy,
    ) {}

    /** Satu baris per guru dan sesi yang ditugaskan; tanggal dan jam diisi admin. */
    public function template(): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle(self::SHEET);
        $sheet->fromArray(self::HEADERS);
        $row = 1;

        $teachers = Teacher::with(['schedules.attendanceSession', 'attendanceSessions'])
            ->whereHas('user', fn ($query) => $query->where('status', 'aktif')->whereIn('role', User::ATTENDANCE_ROLES))
            ->orderBy('nama_lengkap')
            ->get();
        foreach ($teachers as $teacher) {
            $sessions = $teacher->schedules->isEmpty()
                ? $teacher->attendanceSessions
                : $teacher->schedules->where('status', 'aktif')->pluck('attendanceSession')->filter()->unique('id');

            foreach ($sessions->where('status', 'aktif')->sortBy('jam_masuk') as $session) {
                $row++;
                foreach ([$teacher->id, $teacher->nama_lengkap, '', $session->id, $session->nama_sesi, '', ''] as $column => $value) {
                    // Teks eksplisit: nama yang diawali "=" tidak boleh menjadi rumus.
                    $sheet->setCellValueExplicit([$column + 1, $row], (string) $value, DataType::TYPE_STRING);
                }
            }
        }

        $sheet->getStyle('A1:G'.$row)->getNumberFormat()->setFormatCode('@');
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);
        foreach (['C', 'F', 'G'] as $column) {
            $sheet->getStyle($column.'1:'.$column.$row)->getFill()->setFillType('solid')->getStartColor()->setRGB('FFF3C4');
        }
        foreach (range('A', 'G') as $column) {
            $sheet->getColumnDimension($column)->setWidth(in_array($column, ['B', 'E'], true) ? 30 : 14);
        }
        $sheet->freezePane('A2');

        $guide = $book->createSheet()->setTitle('Petunjuk');
        $guide->fromArray(array_map(fn (string $line) => [$line], [
            'Isi kolom kuning saja: tanggal, jam masuk, dan jam pulang.',
            'Tanggal ditulis 2026-12-24. Jam ditulis 07:05, format 24 jam. Jam pulang boleh kosong.',
            'Satu baris untuk satu orang, satu tanggal, dan satu sesi. Untuk tanggal lain, salin barisnya.',
            'Baris yang tanggal dan jamnya kosong dilewati.',
            'Jangan ubah ID, nama, atau nama sesi. Jangan pakai rumus.',
            'Kalau ada yang piket di luar jadwalnya, tambahkan barisnya sendiri dengan ID sesi yang sama.',
        ]));
        $guide->getColumnDimension('A')->setWidth(110);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /** Membaca berkas dan menyimpan hasil pemeriksaan tiap baris. Belum ada absen yang diubah. */
    public function preview(User $actor, string $path, string $filename, string $start, string $end, string $reason): int
    {
        $rows = [];
        $seen = [];
        foreach ($this->read($path) as $line => $cells) {
            $result = in_array(null, $cells, true)
                ? ['state' => 'invalid', 'message' => 'Rumus Excel tidak bisa dipakai.']
                : $this->inspect($cells, $start, $end);

            $key = $cells[0].'|'.$cells[2].'|'.$cells[3];
            if (isset($seen[$key])) {
                $result = ['state' => 'invalid', 'message' => 'Orang, tanggal, dan sesi ini tertulis lebih dari sekali.'];
                $rows[$seen[$key]] = $result + $rows[$seen[$key]];
            }
            $seen[$key] = count($rows);
            $rows[] = $result + ['line' => $line, 'cells' => $cells];
        }

        if ($rows === []) {
            $this->fail('Belum ada baris yang diisi di berkas itu.', 'file');
        }

        // Pratinjau lama milik admin yang sama tidak dipakai lagi.
        DB::table('attendance_recovery_batches')->where('actor_id', $actor->id)->where('status', 'preview')->delete();

        return DB::table('attendance_recovery_batches')->insertGetId([
            'actor_id' => $actor->id,
            'filename' => mb_substr(basename($filename), 0, 255),
            'start_date' => $start,
            'end_date' => $end,
            'reason' => $reason,
            'rows' => json_encode($rows, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param array<int, int> $selected nomor urut baris pada pratinjau */
    public function commit(User $actor, int $batchId, array $selected): int
    {
        return DB::transaction(function () use ($actor, $batchId, $selected): int {
            $batch = DB::table('attendance_recovery_batches')->lockForUpdate()->find($batchId);
            abort_unless($batch && $batch->actor_id === $actor->id, 404);
            if ($batch->status !== 'preview') {
                $this->fail('Berkas ini sudah disimpan sebelumnya.');
            }

            $rows = array_intersect_key(json_decode($batch->rows, true), array_flip($selected));
            if (count($rows) !== count(array_unique($selected)) || collect($rows)->contains(fn (array $row) => $row['state'] !== 'valid')) {
                $this->fail('Ada baris yang tidak bisa disimpan. Unggah ulang berkasnya.');
            }

            Teacher::whereIn('id', array_column(array_column($rows, 'payload'), 'teacher_id'))->orderBy('id')->lockForUpdate()->get();

            foreach ($rows as $row) {
                // Diperiksa ulang karena jadwal, izin, atau absen bisa berubah sejak pratinjau dibuat.
                $fresh = $this->inspect($row['cells'], $batch->start_date, $batch->end_date);
                if ($fresh['state'] !== 'valid' || $fresh['payload'] != $row['payload']) {
                    $this->fail('Baris '.$row['line'].' sudah berubah sejak diperiksa. Unggah ulang berkasnya.');
                }

                $this->store($batchId, $actor, $fresh['payload']);
            }

            DB::table('attendance_recovery_batches')->where('id', $batchId)->update(['status' => 'committed', 'updated_at' => now()]);

            return count($rows);
        }, 3);
    }

    public function cancel(User $actor, int $batchId, string $reason): void
    {
        DB::transaction(function () use ($actor, $batchId, $reason): void {
            $batch = DB::table('attendance_recovery_batches')->lockForUpdate()->find($batchId);
            abort_unless($batch, 404);
            if ($batch->status !== 'committed') {
                $this->fail('Pemulihan ini sudah dibatalkan.');
            }

            foreach (DB::table('attendance_recovery_changes')->where('batch_id', $batchId)->orderBy('attendance_id')->get() as $change) {
                $attendance = Attendance::lockForUpdate()->find($change->attendance_id);
                $after = json_decode($change->after, true);

                if (! $attendance || $attendance->getAttributes() != $after) {
                    $this->fail('Belum bisa dibatalkan karena ada absennya yang sudah diubah atau dihapus.');
                }
                if (PayrollPeriod::existsFor($attendance->tanggal)) {
                    $this->fail('Belum bisa dibatalkan karena gaji '.$attendance->tanggal->translatedFormat('F Y').' sudah dihitung.');
                }

                $change->before
                    ? DB::table('attendances')->where('id', $attendance->id)->update(json_decode($change->before, true))
                    : $attendance->delete();
            }

            DB::table('attendance_recovery_batches')->where('id', $batchId)->update([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancel_reason' => $reason,
                'cancelled_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }

    /** @return array{state: 'valid'|'invalid'|'identik', message: string, payload?: array} */
    private function inspect(array $cells, string $start, string $end): array
    {
        try {
            return $this->inspectOrFail($cells, $start, $end);
        } catch (ValidationException $exception) {
            return ['state' => 'invalid', 'message' => $exception->getMessage()];
        }
    }

    private function inspectOrFail(array $cells, string $start, string $end): array
    {
        [$teacherId, $name, $date, $sessionId, $sessionName, $in, $out] = $cells;

        if (! Carbon::hasFormat($date, 'Y-m-d')) {
            $this->fail('Tanggal harus ditulis seperti 2026-12-24.');
        }
        if ($date < $start || $date > $end) {
            $this->fail('Tanggalnya di luar rentang yang Anda pilih.');
        }
        foreach (array_filter([$in, $out], fn (string $time) => $time !== '') as $time) {
            if (! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
                $this->fail('Jam harus ditulis seperti 07:05.');
            }
        }
        if ($in === '') {
            $this->fail('Jam masuk belum diisi.');
        }

        $teacher = ctype_digit($teacherId) ? Teacher::with('user')->find($teacherId) : null;
        if (! $teacher?->user?->hasAttendanceAccess() || $teacher->user->status !== 'aktif') {
            $this->fail('ID pegawai tidak ditemukan atau akunnya nonaktif.');
        }
        if ($name !== $teacher->nama_lengkap) {
            $this->fail('Nama dan ID pegawai tidak cocok.');
        }

        /** @var AttendanceSession|null $session */
        $session = $this->scheduleResolver->sessionsForDate($teacher, $date)->firstWhere('id', (int) $sessionId);
        if (! $session || $sessionName !== $session->nama_sesi) {
            $this->fail('Orang ini tidak punya jadwal sesi itu di tanggal tersebut.');
        }
        if ($this->dailyStatus->approvedFullDayLeaveForTeacherDate($teacher, $date)) {
            $this->fail('Ada izin yang disetujui di tanggal ini.');
        }

        $window = $this->windowService->resolve($session, $date);
        $grace = $this->temporaryLeavePolicy->resolve($teacher, $session, $date, Carbon::parse("$date $in", config('app.timezone')));
        $checkIn = $this->timeWithin($date, $in, $window['check_in_mulai'], $grace['effective_deadline'] ?? $window['check_in_selesai']);
        if (! $checkIn) {
            $this->fail('Jam masuk di luar jam absen masuk sesi ini.');
        }
        $checkOut = $out === '' ? null : $this->timeWithin($date, $out, $window['check_out_mulai'], $window['check_out_selesai']);
        if ($out !== '' && (! $checkOut || $checkOut->lt($checkIn))) {
            $this->fail('Jam pulang di luar jam absen pulang sesi ini.');
        }
        if (($checkOut ?? $checkIn)->isFuture()) {
            $this->fail('Jamnya belum lewat.');
        }

        [$status, $lateMinutes] = $this->windowService->lateness($session, $checkIn, $date, (bool) ($grace['is_grace_active'] ?? false));
        if (! $checkOut && now()->gt($window['check_out_selesai'])) {
            $status = 'hadir_tidak_lengkap';
        }
        $payload = [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'work_schedule_id' => $this->scheduleResolver->scheduleForSession($teacher, $session, $date)?->id,
            'temporary_leave_request_id' => $grace['leave']->id ?? null,
            'tanggal' => $date,
            'check_in_time' => $checkIn->toDateTimeString(),
            'check_out_time' => $checkOut?->toDateTimeString(),
            'status_kehadiran' => $status,
            'keterlambatan_menit' => $lateMinutes,
        ];

        $existing = $this->attendanceFor($payload);
        if (! $existing) {
            return ['state' => 'valid', 'message' => 'Akan ditambahkan.', 'payload' => $payload];
        }
        if ($existing->check_in_time?->toDateTimeString() === $payload['check_in_time']
            && $existing->check_out_time?->toDateTimeString() === $payload['check_out_time']) {
            return ['state' => 'identik', 'message' => 'Sudah tercatat, dilewati.'];
        }
        if (AttendanceCorrection::where('attendance_id', $existing->id)->where('status', 'pending')->exists()) {
            $this->fail('Ada koreksi alfa yang belum ditanggapi untuk absen ini.');
        }
        if ($existing->device_info !== 'system-auto-status' || $existing->status_kehadiran !== 'alfa' || $existing->check_in_time) {
            $this->fail('Sudah ada catatan '.mb_strtolower($existing->statusLabel()).' di sesi ini.');
        }

        return ['state' => 'valid', 'message' => 'Alfa diganti.', 'payload' => $payload];
    }

    private function store(int $batchId, User $actor, array $payload): void
    {
        $attendance = $this->attendanceFor($payload, lock: true) ?? new Attendance;
        $before = $attendance->exists ? $attendance->getAttributes() : null;
        $attendance->fill($payload + [
            'verification_method' => 'manual',
            'device_info' => Attendance::RECOVERY_SOURCE.$batchId,
        ])->save();

        DB::table('attendance_recovery_changes')->insert([
            'batch_id' => $batchId,
            'attendance_id' => $attendance->id,
            'before' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
            'after' => json_encode($attendance->fresh()->getAttributes(), JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        DB::table('maintenance_reviews')
            ->where('teacher_id', $payload['teacher_id'])
            ->where('date', $payload['tanggal'])
            ->where('session_id', $payload['attendance_session_id'])
            ->whereNull('resolved_at')
            ->update(['resolved_by' => $actor->id, 'resolved_at' => now(), 'resolution' => 'Absennya diisi lewat Pemulihan.']);
    }

    private function attendanceFor(array $payload, bool $lock = false): ?Attendance
    {
        return Attendance::where('teacher_id', $payload['teacher_id'])
            ->where('attendance_session_id', $payload['attendance_session_id'])
            ->where('tanggal', $payload['tanggal'])
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    /** Jam pada sesi yang melewati tengah malam bisa jatuh sehari sebelum atau sesudah tanggal absennya. */
    private function timeWithin(string $date, string $time, Carbon $start, Carbon $end): ?Carbon
    {
        foreach ([0, 1, -1] as $offset) {
            $candidate = Carbon::parse("$date $time", config('app.timezone'))->addDays($offset);
            if ($candidate->betweenIncluded($start, $end)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @return array<int, array<int, string|null>> nomor baris => 7 sel; null berarti rumus */
    private function read(string $path): array
    {
        $this->guardArchive($path);

        $reader = new XlsxReader;
        $reader->setLoadSheetsOnly([self::SHEET]);
        $book = null;

        try {
            $info = collect($reader->listWorksheetInfo($path))->firstWhere('worksheetName', self::SHEET);
            if (! $info || $info['totalRows'] > self::MAX_ROWS + 1 || $info['totalColumns'] > count(self::HEADERS)) {
                $this->fail('Berkasnya tidak sesuai templat, atau isinya lebih dari '.self::MAX_ROWS.' baris.', 'file');
            }

            $book = $reader->load($path);
            $sheet = $book->getSheetByName(self::SHEET);
            $rows = [];
            for ($line = 1; $line <= $sheet->getHighestDataRow(); $line++) {
                $cells = [];
                for ($column = 1; $column <= count(self::HEADERS); $column++) {
                    $cell = $sheet->getCell([$column, $line]);
                    $cells[] = $cell->getDataType() === DataType::TYPE_FORMULA ? null : trim((string) $cell->getValue());
                }
                $rows[$line] = $cells;
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            $this->fail('Berkasnya tidak bisa dibaca. Pakai templat yang diunduh dari halaman ini.', 'file');
        } finally {
            $book?->disconnectWorksheets();
        }

        if (($rows[1] ?? null) !== self::HEADERS) {
            $this->fail('Judul kolomnya tidak sesuai templat.', 'file');
        }
        unset($rows[1]);

        $filled = array_filter($rows, fn (array $cells) => $cells[2] !== '' || $cells[5] !== '' || $cells[6] !== '');
        if (count($filled) > self::MAX_FILLED_ROWS) {
            $this->fail('Paling banyak '.self::MAX_FILLED_ROWS.' baris terisi untuk satu berkas. Bagi jadi dua berkas.', 'file');
        }

        return $filled;
    }

    /** Berkas kecil bisa mengembang sangat besar saat dibuka, jadi ukuran isinya dicek dulu. */
    private function guardArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->fail('Berkasnya tidak bisa dibaca. Pakai templat yang diunduh dari halaman ini.', 'file');
        }
        $size = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $size += $zip->statIndex($index)['size'];
        }
        $zip->close();

        if ($size > self::MAX_UNZIPPED_BYTES) {
            $this->fail('Isi berkasnya terlalu besar.', 'file');
        }
    }

    private function fail(string $message, string $field = 'recovery'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
