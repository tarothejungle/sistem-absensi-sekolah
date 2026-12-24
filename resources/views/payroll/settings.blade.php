@extends('layouts.app')
@section('title', 'Gaji pokok')

@section('content')
<x-page-head title="Gaji pokok" sub="Dipakai setiap kali gaji dihitung. Potongan karena alfa masuk kas sekolah." />

@if ($errors->any())
    <div class="note bad" role="alert">
        <div>
            <strong>Belum tersimpan</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

@if ($teachers->isEmpty())
    <x-empty icon="people" title="Belum ada guru"><p>Guru yang sudah punya akun nanti muncul di sini.</p></x-empty>
@else
    <form action="{{ route('payroll.settings.bulk-update') }}" method="POST">
        @csrf
        <div class="tw" tabindex="0" role="region" aria-label="Gaji pokok per guru">
            <table>
                <thead>
                    <tr><th scope="col">Guru</th><th scope="col">Gaji pokok (Rp)</th><th scope="col">Potongan sekali tidak hadir (Rp)</th><th scope="col">Keterangan</th></tr>
                </thead>
                <tbody>
                    @foreach ($teachers as $teacher)
                        @php
                            $salary = $teacher->salary;
                            $key = 'salaries.'.$teacher->id.'.';
                            $basic = old($key.'gaji_pokok', (float) ($salary->gaji_pokok ?? 0));
                            $name = $teacher->nama_lengkap;
                        @endphp
                        <tr>
                            <th scope="row"><x-person :name="$name" :sub="$teacher->jabatan" /></th>
                            <td><input type="number" inputmode="numeric" name="salaries[{{ $teacher->id }}][gaji_pokok]" value="{{ $basic }}" min="0" required aria-label="Gaji pokok {{ $name }}" @error($key.'gaji_pokok') aria-invalid="true" @enderror></td>
                            <td><input type="number" inputmode="decimal" name="salaries[{{ $teacher->id }}][potongan_per_absen]" value="{{ old($key.'potongan_per_absen', (float) ($salary->potongan_per_absen ?? ($basic >= 1000000 ? 30000 : 20000))) }}" min="0" step="0.01" required aria-label="Potongan sekali tidak hadir {{ $name }}" @error($key.'potongan_per_absen') aria-invalid="true" @enderror></td>
                            <td><input type="text" name="salaries[{{ $teacher->id }}][keterangan]" value="{{ old($key.'keterangan', $salary->keterangan) }}" aria-label="Keterangan gaji {{ $name }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="acts end"><button type="submit" class="btn pri">Simpan halaman ini</button></div>
    </form>
    {{ $teachers->links() }}
@endif
@endsection
