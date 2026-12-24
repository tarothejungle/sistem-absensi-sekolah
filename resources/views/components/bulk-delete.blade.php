{{-- Baru muncul setelah ada baris yang dicentang. Kotak centangnya memakai atribut form="bulkDelete". --}}
@props(['action', 'title', 'message'])
<form id="bulkDelete" action="{{ $action }}" method="POST" data-confirm-title="{{ $title }}" data-confirm-message="{{ $message }}" data-confirm-submit="Hapus" data-confirm-tone="danger">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn del" data-bulk-delete-button hidden><i class="bi bi-trash3" aria-hidden="true"></i><span></span></button>
</form>
