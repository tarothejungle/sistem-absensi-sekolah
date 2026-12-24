@props(['title', 'sub' => null, 'back' => null])
<div class="head">
    <div>
        @if ($back)
            <a class="back" href="{{ $back }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali</a>
        @endif
        <h1>{{ $title }}</h1>
        @if ($sub)
            <p>{{ $sub }}</p>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="acts">{{ $slot }}</div>
    @endif
</div>
