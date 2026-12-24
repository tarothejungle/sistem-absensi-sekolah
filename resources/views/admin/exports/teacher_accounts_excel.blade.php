<table>
    <thead>
        <tr>
            <th>Username</th>
            <th>Nama</th>
            <th>Peran</th>
            <th>Email</th>
            <th>Jabatan</th>
            <th>Mata Pelajaran</th>
            <th>Sesi Absensi</th>
            <th>Kata Sandi</th>
        </tr>
    </thead>
    <tbody>
        @foreach($teachers as $teacher)
            <tr>
                <td>{{ \App\Support\ExcelCell::escape($teacher->user->username ?? '-') }}</td>
                <td>{{ \App\Support\ExcelCell::escape($teacher->nama_lengkap ?? '-') }}</td>
                <td>{{ \App\Support\ExcelCell::escape(\App\Models\Teacher::dataGuruRoleLabel($teacher->user->role ?? null)) }}</td>
                <td>{{ \App\Support\ExcelCell::escape($teacher->user->email ?? '-') }}</td>
                <td>{{ \App\Support\ExcelCell::escape($teacher->jabatan ?? '-') }}</td>
                <td>{{ \App\Support\ExcelCell::escape($teacher->mata_pelajaran ?? '-') }}</td>
                <td>
                    @if($teacher->attendanceSessions && $teacher->attendanceSessions->count() > 0)
                        @foreach($teacher->attendanceSessions as $session)
                            {{ \App\Support\ExcelCell::escape($session->nama_sesi) }}
                            ({{ substr($session->jam_masuk, 0, 5) }} - {{ substr($session->jam_pulang, 0, 5) }})
                            @if(!$loop->last), @endif
                        @endforeach
                    @else
                        Belum diatur
                    @endif
                </td>
                <td>Tidak ditampilkan. Kalau lupa, buat yang baru lewat Lupa kata sandi di halaman masuk.</td>
            </tr>
        @endforeach
    </tbody>
</table>
