@if ($paginator->hasPages())
    <nav class="pager" aria-label="Halaman">
        <span class="quiet">{{ $paginator->firstItem() }} sampai {{ $paginator->lastItem() }} dari {{ $paginator->total() }}</span>
        <ul>
            @if (! $paginator->onFirstPage())
                <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya"><i class="bi bi-chevron-left" aria-hidden="true"></i></a></li>
            @endif
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="gap">{{ $element }}</li>
                @else
                    @foreach ($element as $page => $url)
                        <li class="num"><a href="{{ $url }}" aria-label="Halaman {{ $page }}" @if ($page === $paginator->currentPage()) aria-current="page" @endif>{{ $page }}</a></li>
                    @endforeach
                @endif
            @endforeach
            @if ($paginator->hasMorePages())
                <li><a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya"><i class="bi bi-chevron-right" aria-hidden="true"></i></a></li>
            @endif
        </ul>
    </nav>
@endif
