@props(['action', 'title', 'message', 'button' => 'Hapus'])
<form action="{{ $action }}" method="POST" data-confirm-title="{{ $title }}" data-confirm-message="{{ $message }}" data-confirm-submit="{{ $button }}" data-confirm-tone="danger">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn sm del">{{ $button }}</button>
</form>
