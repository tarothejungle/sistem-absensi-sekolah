@extends('layouts.app')
@php
    $user = auth()->user();
    $isApprover = in_array($user->role, ['super_admin', 'kepala_sekolah'], true);
    $loginTeacherId = $user->teacher?->id;
    $infalStatus = ['pending' => 'belum menjawab', 'disetujui' => 'bersedia', 'ditolak' => 'menolak'];
@endphp
@section('title', $isApprover ? 'Izin' : 'Izin Saya')

@section('content')
<x-page-head :title="$isApprover ? 'Izin' : 'Izin Saya'" :sub="$isApprover ? 'Yang statusnya Menunggu perlu Anda tanggapi.' : 'Izin yang Anda ajukan, juga permintaan untuk menggantikan guru lain.'">
    @unless ($isApprover)
        <a class="btn pri" href="{{ route('leave.create') }}">Ajukan izin</a>
    @endunless
</x-page-head>

@if ($leaves->isEmpty())
    <x-empty icon="envelope-paper" title="Belum ada pengajuan">
        <p>{{ $isApprover ? 'Kalau ada guru atau staf yang mengajukan izin, nanti muncul di sini.' : 'Izin, sakit, cuti, atau tugas luar yang Anda ajukan nanti muncul di sini.' }}</p>
    </x-empty>
@else
    <ul class="reqs">
        @foreach ($leaves as $leave)
            @php
                $isRequester = ! $isApprover && $leave->teacher_id === $loginTeacherId;
                $myInfal = $isApprover ? null : $leave->infalTeachers->firstWhere('id', $loginTeacherId);
                $rejectedInfal = $leave->infalTeachers->contains(fn ($teacher) => $teacher->pivot->status_infal === 'ditolak');
                $pending = $leave->status_pengajuan === 'pending';
                $approved = $leave->status_pengajuan === 'disetujui';
                $type = $leave->is_sementara ? 'Izin sementara' : ucfirst(str_replace('_', ' ', $leave->jenis_pengajuan));
                $answersInfal = $myInfal && $approved && $myInfal->pivot->status_infal === 'pending';
            @endphp
            <li>
                <x-person :name="$leave->teacher->nama_lengkap ?? '-'" :sub="$type" />
                <div class="what">
                    <strong>{{ $leave->tanggalLabel() }}</strong>
                    <p>{{ $leave->alasan }}</p>
                    @foreach ($leave->infalTeachers as $infal)
                        <p class="quiet">Pengganti: {{ $infal->nama_lengkap }}, {{ $infalStatus[$infal->pivot->status_infal] ?? $infal->pivot->status_infal }}{{ $infal->pivot->catatan_infal ? '. "'.$infal->pivot->catatan_infal.'"' : '' }}</p>
                    @endforeach
                    @if ($leave->approver || $leave->catatan_approval)
                        <p class="quiet">
                            {{ $leave->approver ? 'Ditanggapi oleh '.($leave->approver->name ?? $leave->approver->username).($leave->approved_at ? ', '.$leave->approved_at->translatedFormat('d M Y H:i') : '').'.' : '' }}
                            {{ $leave->catatan_approval ? 'Catatan: '.$leave->catatan_approval : '' }}
                        </p>
                    @endif
                    @if ($isApprover && $leave->lampiran)
                        <a href="{{ route('leave.attachment.show', $leave) }}" target="_blank" rel="noopener">Buka lampiran</a>
                    @endif
                    @if ($isApprover && $approved && $rejectedInfal)
                        <p class="quiet">Ada pengganti yang menolak. Tinggal menunggu guru ini memilih orang lain.</p>
                    @elseif ($myInfal && $pending)
                        <p class="quiet">Anda dipilih jadi pengganti. Jawabnya nanti, setelah izin ini disetujui.</p>
                    @endif
                </div>
                <div class="acts">
                    <x-status :value="$leave->status_pengajuan" />
                    @if ($isRequester && $pending)
                        <a class="btn sm" href="{{ route('leave.edit', $leave) }}">Ubah</a>
                        <form action="{{ route('leave.destroy', $leave) }}" method="POST" data-confirm-title="Hapus pengajuan ini?" data-confirm-message="{{ $type }}, {{ $leave->tanggalLabel() }}." data-confirm-submit="Hapus" data-confirm-tone="danger">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn sm del">Hapus</button>
                        </form>
                    @elseif ($isRequester && $approved && $rejectedInfal)
                        <a class="btn sm pri" href="{{ route('leave.edit', $leave) }}">Pilih pengganti lain</a>
                    @elseif (($isApprover && $pending) || $answersInfal)
                        <button type="button" class="btn sm pri" data-open="tanggapi-{{ $leave->id }}">Tanggapi</button>
                    @endif
                </div>
                @if (($isApprover && $pending) || $answersInfal)
                    <dialog id="tanggapi-{{ $leave->id }}" aria-labelledby="tanggapi-{{ $leave->id }}-judul">
                        <h1 id="tanggapi-{{ $leave->id }}-judul">{{ $isApprover ? $type.' '.($leave->teacher->nama_lengkap ?? '') : 'Gantikan '.($leave->teacher->nama_lengkap ?? 'guru ini').'?' }}</h1>
                        <p>{{ $leave->tanggalLabel() }}. {{ $leave->alasan }}</p>
                        <form method="POST" action="{{ route($isApprover ? 'leave.approve' : 'leave.infal.approve', $leave) }}">
                            @csrf
                            @unless ($isApprover)
                                @method('PATCH')
                            @endunless
                            <x-field :name="$isApprover ? 'catatan_approval' : 'catatan_infal'" :id="'catatan-'.$leave->id" :label="$isApprover ? 'Catatan untuk guru (boleh kosong)' : 'Alasan (wajib diisi kalau menolak)'">
                                <textarea id="catatan-{{ $leave->id }}" name="{{ $isApprover ? 'catatan_approval' : 'catatan_infal' }}" rows="2" maxlength="500" @required(! $isApprover)></textarea>
                            </x-field>
                            <div class="acts end">
                                <button type="button" class="btn" data-close autofocus>Batal</button>
                                <button type="submit" class="btn del" formaction="{{ route($isApprover ? 'leave.reject' : 'leave.infal.reject', $leave) }}">Tolak</button>
                                <button type="submit" class="btn pri" formnovalidate>{{ $isApprover ? 'Setujui' : 'Bersedia' }}</button>
                            </div>
                        </form>
                    </dialog>
                @endif
            </li>
        @endforeach
    </ul>
    {{ $leaves->links() }}
@endif
@endsection
