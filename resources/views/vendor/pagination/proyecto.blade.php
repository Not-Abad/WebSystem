{{-- Paginación del proyecto: mismo lenguaje visual que las tablas y botones de los módulos. --}}
@if ($paginator->hasPages())
    <p class="paginacion-resumen">
        Mostrando
        <strong>{{ $paginator->firstItem() }}</strong>–<strong>{{ $paginator->lastItem() }}</strong>
        de <strong>{{ $paginator->total() }}</strong> registro(s)
    </p>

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

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="paginacion-enlace paginacion-puntos" aria-disabled="true">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="paginacion-enlace paginacion-activo active" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="paginacion-enlace" href="{{ $url }}" aria-label="Ir a la página {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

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
