@props(['action', 'on', 'label', 'disabled' => false])
<form action="{{ $action }}" method="POST" data-no-loading>
    @csrf
    @method('PATCH')
    <button type="submit" class="sw" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $label }}" @disabled($disabled)></button>
</form>
