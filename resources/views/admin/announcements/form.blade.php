@php
    $key = 'umum-'.($announcement->id ?? 'baru');
    $failed = old('_dialog') === $key;
    $value = fn ($field, $default) => $failed ? old($field) : $default;
@endphp
<dialog id="{{ $key }}" aria-labelledby="{{ $key }}-judul" @if ($failed) data-reopen @endif>
    <h1 id="{{ $key }}-judul">{{ $announcement ? 'Ubah pengumuman' : 'Tambah pengumuman' }}</h1>
    <form action="{{ $announcement ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}" method="POST">
        @csrf
        @if ($announcement)
            @method('PUT')
        @endif
        <input type="hidden" name="_dialog" value="{{ $key }}">
        <x-field name="title" label="Judul" :id="$key.'-title'" :value="$value('title', $announcement?->title)" maxlength="180" required />
        <x-field name="body" label="Isi" :id="$key.'-body'" :hint="$announcement ? 'Kalau judul, isi, tautan, atau penerimanya diubah, semua orang harus membacanya lagi.' : null">
            <textarea id="{{ $key }}-body" name="body" rows="5" maxlength="10000" required>{{ $value('body', $announcement?->body) }}</textarea>
        </x-field>
        <div class="grid2">
            <x-field name="link_url" type="url" label="Tautan (boleh kosong)" :id="$key.'-link'" :value="$value('link_url', $announcement?->link_url)" placeholder="https://" maxlength="2048" />
            <x-field name="link_label" label="Tulisan di tautannya" :id="$key.'-label'" :value="$value('link_label', $announcement?->link_label)" placeholder="Buka tautan" maxlength="120" />
            <x-field name="starts_at" type="datetime-local" label="Mulai tayang (boleh kosong)" :id="$key.'-mulai'" :value="$value('starts_at', $announcement?->starts_at?->format('Y-m-d\TH:i'))" />
            <x-field name="ends_at" type="datetime-local" label="Berhenti tayang (boleh kosong)" :id="$key.'-selesai'" :value="$value('ends_at', $announcement?->ends_at?->format('Y-m-d\TH:i'))" />
        </div>
        <fieldset>
            <legend>Untuk siapa</legend>
            @foreach ($roleLabels as $role => $label)
                <label class="chk"><input type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role, $value('roles', $announcement?->roles) ?? [], true))> {{ $label }}</label>
            @endforeach
            <small class="quiet">Kosongkan semua kalau untuk semua orang.</small>
        </fieldset>
        <x-active-switch :id="$key.'-status'" :on="$value('status', $announcement->status ?? 'aktif') === 'aktif'" label="Tayangkan" />
        <div class="acts end">
            <button type="button" class="btn" data-close>Batal</button>
            <button type="submit" class="btn pri">Simpan</button>
        </div>
    </form>
</dialog>
