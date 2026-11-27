@if ($paginator->hasPages())
  <nav class="paginacao" role="navigation" aria-label="Paginação">
    @if ($paginator->onFirstPage())
      <span class="pag-item desativado" aria-disabled="true">‹ Anterior</span>
    @else
      <a class="pag-item" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Anterior</a>
    @endif

    <span class="pag-info">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>

    @if ($paginator->hasMorePages())
      <a class="pag-item" href="{{ $paginator->nextPageUrl() }}" rel="next">Próxima ›</a>
    @else
      <span class="pag-item desativado" aria-disabled="true">Próxima ›</span>
    @endif
  </nav>
@endif
