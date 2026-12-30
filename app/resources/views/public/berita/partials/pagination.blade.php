@if ($paginator->hasPages())
    <nav class="warta-pagination" role="navigation" aria-label="Navigasi halaman berita">
        <p class="warta-pagination-summary">
            Menampilkan
            <strong>{{ number_format($paginator->firstItem() ?? 0, 0, ',', '.') }}</strong>–<strong>{{ number_format($paginator->lastItem() ?? 0, 0, ',', '.') }}</strong>
            dari
            <strong>{{ number_format($paginator->total(), 0, ',', '.') }}</strong>
            berita
        </p>

        <ul class="warta-pagination-list">
            {{-- Previous Page Link --}}
            @if ($paginator->onFirstPage())
                <li>
                    <span class="warta-page-btn is-disabled" aria-disabled="true" aria-label="Halaman sebelumnya">
                        <i class="fas fa-chevron-left text-xs" aria-hidden="true"></i>
                        <span class="warta-page-nav-label">Sebelumnya</span>
                    </span>
                </li>
            @else
                <li>
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="warta-page-btn" aria-label="Halaman sebelumnya">
                        <i class="fas fa-chevron-left text-xs" aria-hidden="true"></i>
                        <span class="warta-page-nav-label">Sebelumnya</span>
                    </a>
                </li>
            @endif

            {{-- Pagination Elements --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li>
                        <span class="warta-page-ellipsis" aria-hidden="true">{{ $element }}</span>
                    </li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li>
                                <span class="warta-page-btn is-active" aria-current="page" aria-label="Halaman {{ $page }} (saat ini)">{{ $page }}</span>
                            </li>
                        @else
                            <li>
                                <a href="{{ $url }}" class="warta-page-btn" aria-label="Ke halaman {{ $page }}">{{ $page }}</a>
                            </li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Next Page Link --}}
            @if ($paginator->hasMorePages())
                <li>
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="warta-page-btn" aria-label="Halaman berikutnya">
                        <span class="warta-page-nav-label">Berikutnya</span>
                        <i class="fas fa-chevron-right text-xs" aria-hidden="true"></i>
                    </a>
                </li>
            @else
                <li>
                    <span class="warta-page-btn is-disabled" aria-disabled="true" aria-label="Halaman berikutnya">
                        <span class="warta-page-nav-label">Berikutnya</span>
                        <i class="fas fa-chevron-right text-xs" aria-hidden="true"></i>
                    </span>
                </li>
            @endif
        </ul>
    </nav>
@endif
