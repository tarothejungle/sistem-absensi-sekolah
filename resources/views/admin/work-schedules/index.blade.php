@extends('layouts.app')
@section('title', 'Jadwal kerja')

@section('content')
@php
    $days = ['senin' => 'Senin', 'selasa' => 'Selasa', 'rabu' => 'Rabu', 'kamis' => 'Kamis', 'jumat' => 'Jumat', 'sabtu' => 'Sabtu', 'minggu' => 'Minggu'];
    $selected = $selectedTeacher?->schedules
        ?->where('status', 'aktif')
        ->groupBy('hari')
        ->map(fn ($rows) => $rows->pluck('attendance_session_id')->map(fn ($id) => (int) $id)->all()) ?? collect();
    $groups = $teachers->groupBy(fn ($teacher) => $teacher->schedules->where('status', 'aktif')->whereNotNull('attendance_session_id')->isEmpty() ? 'Belum diatur' : 'Sudah diatur')->sortKeys();
@endphp
<x-page-head title="Jadwal kerja" sub="Centang hari dan sesi saat guru harus absen. Jamnya diatur di menu Pengaturan, bagian Sesi dan jam.">
    @if ($selectedTeacher && $sessions->isNotEmpty())
        <button type="button" class="btn" data-open="banyak">Atur banyak guru</button>
    @endif
</x-page-head>

@if (! $selectedTeacher)
    <x-empty icon="people" title="Belum ada guru aktif"><p>Tambahkan dulu di bagian Data guru.</p></x-empty>
@else
    <form method="GET" action="{{ route('admin.work-schedules.index') }}" class="filters">
        <x-field name="teacher_id" label="Guru atau staf">
            <select id="teacher_id" name="teacher_id" required>
                @foreach ($groups as $group => $members)
                    <optgroup label="{{ $group }}">
                        @foreach ($members as $teacher)
                            <option value="{{ $teacher->id }}" @selected($selectedTeacher->id === $teacher->id)>{{ $teacher->nama_lengkap }}, {{ \App\Models\Teacher::dataGuruRoleLabel($teacher->user?->role) }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </x-field>
        <button type="submit" class="btn">Buka jadwal</button>
    </form>

    @if ($sessions->isEmpty())
        <x-empty icon="clock" title="Belum ada sesi aktif"><p>Buat dulu di menu Pengaturan, bagian Sesi dan jam.</p></x-empty>
    @else
        <form method="POST" action="{{ route('admin.work-schedules.update', $selectedTeacher) }}" class="panel">
            @csrf
            @method('PUT')
            <h2>{{ $selectedTeacher->nama_lengkap }}</h2>
            <div class="tw keep" tabindex="0" role="region" aria-label="Jadwal {{ $selectedTeacher->nama_lengkap }}">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Hari</th>
                            @foreach ($sessions as $session)
                                <th scope="col">{{ $session->nama_sesi }}<br>{{ substr($session->jam_masuk, 0, 5) }} - {{ substr($session->jam_pulang, 0, 5) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($days as $day => $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                @foreach ($sessions as $session)
                                    <td><label class="chk"><input type="checkbox" name="assignments[{{ $day }}][]" value="{{ $session->id }}" aria-label="{{ $label }}, {{ $session->nama_sesi }}" @checked(in_array($session->id, old("assignments.$day", $selected->get($day, []))))></label></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="acts end"><button type="submit" class="btn pri">Simpan jadwal</button></div>
        </form>

        <dialog id="banyak" aria-labelledby="banyak-judul" @if (old('_dialog') === 'banyak') data-reopen @endif>
            <h1 id="banyak-judul">Atur banyak guru</h1>
            <p class="quiet">Hanya sesi dan hari yang dipilih yang berubah. Jadwal lainnya tetap.</p>
            <form method="POST" action="{{ route('admin.work-schedules.bulk') }}">
                @csrf
                <input type="hidden" name="_dialog" value="banyak">
                <x-field name="attendance_session_id" label="Sesi">
                    <select id="attendance_session_id" name="attendance_session_id" required>
                        @foreach ($sessions as $session)
                            <option value="{{ $session->id }}" @selected((int) old('attendance_session_id') === $session->id)>{{ $session->nama_sesi }}, {{ substr($session->jam_masuk, 0, 5) }} - {{ substr($session->jam_pulang, 0, 5) }}</option>
                        @endforeach
                    </select>
                </x-field>
                <fieldset>
                    <legend>Hari</legend>
                    <div class="days">
                        @foreach ($days as $day => $label)
                            <label class="chk"><input type="checkbox" name="days[]" value="{{ $day }}" @checked(in_array($day, old('days', []), true))> {{ $label }}</label>
                        @endforeach
                    </div>
                    @error('days')
                        <p class="err">{{ $message }}</p>
                    @enderror
                </fieldset>
                <fieldset>
                    <legend>Guru dan staf</legend>
                    <x-field name="cari_guru" type="search" label="Cari nama" data-filter-list="banyakList" autocomplete="off" />
                    <div class="options" id="banyakList">
                        @foreach ($teachers as $teacher)
                            <label class="chk"><input type="checkbox" name="teacher_ids[]" value="{{ $teacher->id }}" @checked(in_array((string) $teacher->id, old('teacher_ids', []), true))> <span>{{ $teacher->nama_lengkap }}</span></label>
                        @endforeach
                    </div>
                    @error('teacher_ids')
                        <p class="err">{{ $message }}</p>
                    @enderror
                </fieldset>
                <div class="acts end">
                    <button type="button" class="btn" data-close>Batal</button>
                    <button type="submit" class="btn del" name="action" value="remove">Keluarkan</button>
                    <button type="submit" class="btn pri" name="action" value="add">Tambahkan</button>
                </div>
            </form>
        </dialog>
    @endif
@endif
@endsection
