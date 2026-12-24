@props(['on', 'id' => 'status', 'hint' => null, 'label' => 'Aktif'])
<div class="f">
    <input type="hidden" name="status" value="nonaktif">
    <label class="chk"><input type="checkbox" class="sw" role="switch" id="{{ $id }}" name="status" value="aktif" @checked($on)> {{ $label }}</label>
    @if ($hint)
        <small>{{ $hint }}</small>
    @endif
</div>
