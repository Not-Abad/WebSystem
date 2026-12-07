{{-- Paginación simple del proyecto: solo anterior y siguiente. --}}
@if ($paginator->hasPages())
    <nav class="paginacion-nav" role="navigation" aria-label="Paginación">
        @if ($paginator->onFirstPage())
            <span class="paginacion-enlace paginacion-deshabilitado" aria-disabled="true">
                <i class="fas fa-chevron-left"></i> Anterior
            </span>
        @else
            <a class="paginacion-enlace" href="{{ $paginator->previousPageUrl() }}" rel="prev">
                <i class="fas fa-chevron-left"></i> Anterior
            </a>
        @endif

        @if ($paginator->hasMorePages())
            <a class="paginacion-enlace" href="{{ $paginator->nextPageUrl() }}" rel="next">
                Siguiente <i class="fas fa-chevron-right"></i>
            </a>
        @else
            <span class="paginacion-enlace paginacion-deshabilitado" aria-disabled="true">
                Siguiente <i class="fas fa-chevron-right"></i>
            </span>
        @endif
    </nav>
@endif
