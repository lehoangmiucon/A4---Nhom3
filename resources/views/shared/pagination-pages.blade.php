@php
    $paginationCurrentPage = $paginator->currentPage();
    $paginationLastPage = $paginator->lastPage();
    $paginationStartPage = max(2, $paginationCurrentPage - 1);
    $paginationEndPage = min($paginationLastPage - 1, $paginationCurrentPage + 1);
@endphp
@if($paginationLastPage <= 7)
    @foreach($paginator->getUrlRange(1, $paginationLastPage) as $page => $url)
        @if($page === $paginationCurrentPage)
            <span class="current" aria-current="page">{{ $page }}</span>
        @else
            <a href="{{ $url }}" aria-label="Trang {{ $page }}">{{ $page }}</a>
        @endif
    @endforeach
@else
    @if($paginationCurrentPage === 1)
        <span class="current" aria-current="page">1</span>
    @else
        <a href="{{ $paginator->url(1) }}" aria-label="Trang 1">1</a>
    @endif
    @if($paginationStartPage > 2)
        <span class="ellipsis" aria-hidden="true">&hellip;</span>
    @endif
    @foreach($paginator->getUrlRange($paginationStartPage, $paginationEndPage) as $page => $url)
        @if($page === $paginationCurrentPage)
            <span class="current" aria-current="page">{{ $page }}</span>
        @else
            <a href="{{ $url }}" aria-label="Trang {{ $page }}">{{ $page }}</a>
        @endif
    @endforeach
    @if($paginationEndPage < $paginationLastPage - 1)
        <span class="ellipsis" aria-hidden="true">&hellip;</span>
    @endif
    @if($paginationCurrentPage === $paginationLastPage)
        <span class="current" aria-current="page">{{ $paginationLastPage }}</span>
    @else
        <a href="{{ $paginator->url($paginationLastPage) }}" aria-label="Trang {{ $paginationLastPage }}">{{ $paginationLastPage }}</a>
    @endif
@endif
