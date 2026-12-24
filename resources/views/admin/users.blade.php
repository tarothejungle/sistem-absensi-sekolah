@extends('layouts.app')
@section('title', 'Admin')

@section('content')
<x-page-head title="Admin" sub="Akun yang bisa membuka semua menu pengelolaan.">
    <x-bulk-delete :action="route('admin.users.bulk-delete')" title="Hapus admin yang dicentang?" message="Akunnya dihapus permanen dan tidak bisa dikembalikan." />
    <a class="btn pri" href="{{ route('admin.users.create') }}">Tambah admin</a>
</x-page-head>

@if ($users->isEmpty())
    <x-empty icon="person" title="Belum ada admin" />
@else
    <div class="tw" tabindex="0" role="region" aria-label="Daftar admin">
        <table>
            <thead>
                <tr><th scope="col"><label class="chk"><input type="checkbox" data-check-all aria-label="Centang semua admin"></label></th><th scope="col">Nama</th><th scope="col">Email</th><th scope="col">Aktif</th><th scope="col"><span class="sr">Tindakan</span></th></tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    @php($isSelf = auth()->id() === $user->id)
                    <tr>
                        <td><label class="chk"><input type="checkbox" name="user_ids[]" value="{{ $user->id }}" form="bulkDelete" data-row-check aria-label="Centang {{ $user->name }}" @disabled($isSelf)></label></td>
                        <th scope="row"><x-person :name="$user->name ?? $user->username" :sub="$user->username.($isSelf ? ', akun Anda' : '')" /></th>
                        <td>{{ $user->email ?? '-' }}</td>
                        <td><x-toggle :action="route('admin.users.toggle-status', $user)" :on="$user->status === 'aktif'" :label="'Akun '.$user->name.' aktif'" :disabled="$isSelf" /></td>
                        <td>
                            <span class="acts">
                                <a class="btn sm" href="{{ route('admin.users.edit', $user) }}">Ubah<span class="sr"> {{ $user->name }}</span></a>
                                @unless ($isSelf)
                                    <x-delete :action="route('admin.users.delete', $user)" :title="'Hapus '.$user->name.'?'" message="Akunnya dihapus permanen dan tidak bisa dikembalikan." />
                                @endunless
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
@endif
@endsection
