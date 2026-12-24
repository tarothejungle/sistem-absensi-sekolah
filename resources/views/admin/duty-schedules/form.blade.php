@php
    $key = 'piket-'.($duty->id ?? 'baru');
    $failed = old('_dialog') === $key;
    $value = fn ($field, $default) => $failed ? old($field) : $default;
    $teacherIds = array_map('intval', $failed ? old('teacher_ids', []) : ($duty?->teachers->pluck('id')->all() ?? []));
    $sessionIds = array_map('intval', $failed ? old('attendance_session_ids', []) : ($duty?->attendanceSessions->pluck('id')->all() ?? []));
@endphp
<dialog id="{{ $key }}" aria-labelledby="{{ $key }}-judul" @if ($failed) data-reopen @endif>
    <h1 id="{{ $key }}-judul">{{ $duty ? 'Ubah piket' : 'Tambah piket' }}</h1>
    <form action="{{ $duty ? route('admin.duty-schedules.update', $duty) : route('admin.duty-schedules.store') }}" method="POST">
        @csrf
        @if ($duty)
            @method('PUT')
        @endif
        <input type="hidden" name="_dialog" value="{{ $key }}">
        <div class="grid2">
            <x-field name="tanggal" type="date" label="Tanggal" :id="$key.'-tanggal'" :value="$value('tanggal', $duty?->tanggal->format('Y-m-d'))" required />
            <x-field name="nama_piket" label="Nama piket (boleh kosong)" :id="$key.'-nama'" :value="$value('nama_piket', $duty?->nama_piket)" />
        </div>
        <fieldset>
            <legend>Petugas</legend>
            <x-field name="cari_petugas" type="search" label="Cari nama" :id="$key.'-cari'" :data-filter-list="$key.'-petugas'" autocomplete="off" />
            <div class="options" id="{{ $key }}-petugas">
                @foreach ($teachers as $teacher)
                    <label class="chk"><input type="checkbox" name="teacher_ids[]" value="{{ $teacher->id }}" @checked(in_array($teacher->id, $teacherIds, true))> <span>{{ $teacher->nama_lengkap }}</span></label>
                @endforeach
            </div>
            @if ($failed)
                @error('teacher_ids')
                    <p class="err">{{ $message }}</p>
                @enderror
            @endif
        </fieldset>
        <fieldset>
            <legend>Sesi</legend>
            @forelse ($sessions as $session)
                <label class="chk"><input type="checkbox" name="attendance_session_ids[]" value="{{ $session->id }}" @checked(in_array($session->id, $sessionIds, true))> <span>{{ $session->nama_sesi }}, {{ substr($session->jam_masuk, 0, 5) }} - {{ substr($session->jam_pulang, 0, 5) }}</span></label>
            @empty
                <p class="quiet">Belum ada sesi yang aktif. Buat dulu di bagian Sesi dan jam.</p>
            @endforelse
            @if ($failed)
                @error('attendance_session_ids')
                    <p class="err">{{ $message }}</p>
                @enderror
            @endif
        </fieldset>
        <x-field name="keterangan" label="Keterangan (boleh kosong)" :id="$key.'-keterangan'">
            <textarea id="{{ $key }}-keterangan" name="keterangan" rows="2">{{ $value('keterangan', $duty?->keterangan) }}</textarea>
        </x-field>
        <x-active-switch :id="$key.'-status'" :on="$value('status', $duty->status ?? 'aktif') === 'aktif'" />
        <div class="acts end">
            <button type="button" class="btn" data-close>Batal</button>
            <button type="submit" class="btn pri">Simpan</button>
        </div>
    </form>
</dialog>
