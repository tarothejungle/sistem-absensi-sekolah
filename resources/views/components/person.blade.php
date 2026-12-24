@props(['name', 'sub' => null])
@php($initials = collect(explode(' ', trim((string) $name)))->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode(''))
<span class="who">
    <span class="ava" aria-hidden="true">{{ $initials ?: '-' }}</span>
    <strong>{{ $name ?: '-' }}</strong>
    @if ($sub)
        <small>{{ $sub }}</small>
    @endif
</span>
