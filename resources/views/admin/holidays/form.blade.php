@php
    $key = 'hari-'.($holiday->id ?? 'baru');
    $failed = old('_dialog') === $key;
    $value = fn ($field, $default) => $failed ? old($field) : $default;
@endphp
<dialog id="{{ $key }}" aria-labelledby="{{ $key }}-judul" @if ($failed) data-reopen @endif>
    <h1 id="{{ $key }}-judul">{{ $holiday ? 'Ubah hari libur' : 'Tambah hari libur' }}</h1>
    <form action="{{ $holiday ? route('admin.holidays.update', $holiday) : route('admin.holidays.store') }}" method="POST">
        @csrf
        @if ($holiday)
            @method('PUT')
        @endif
        <input type="hidden" name="_dialog" value="{{ $key }}">
        <x-field name="tanggal" type="date" label="Tanggal" :id="$key.'-tanggal'" :value="$value('tanggal', $holiday?->tanggal->format('Y-m-d'))" required />
        <x-field name="nama_libur" label="Nama libur" :id="$key.'-nama'" :value="$value('nama_libur', $holiday?->nama_libur)" required />
        <x-field name="keterangan" label="Keterangan (boleh kosong)" :id="$key.'-keterangan'">
            <textarea id="{{ $key }}-keterangan" name="keterangan" rows="2">{{ $value('keterangan', $holiday?->keterangan) }}</textarea>
        </x-field>
        <x-active-switch :id="$key.'-status'" :on="$value('status', $holiday->status ?? 'aktif') === 'aktif'" />
        <div class="acts end">
            <button type="button" class="btn" data-close>Batal</button>
            <button type="submit" class="btn pri">Simpan</button>
        </div>
    </form>
</dialog>
