{{-- Paginación numerada que se pone debajo de los listados: Anterior, los números de página y Siguiente. Se usa así: <x-paginacion :paginador="$materias" />, donde el paginador es la lista de 15 en 15 que arma el controlador. --}}
@props(['paginador'])

@php
    // Número de la página en la que está la persona
    $actual = $paginador->currentPage();
    // Número de la última página (mínimo 1, aunque no haya resultados)
    $ultima = max($paginador->lastPage(), 1);
    // Números de página que se muestran: la actual y hasta dos hacia cada lado (por ejemplo, 3 4 [5] 6 7)
    $paginas = $paginador->getUrlRange(max(1, $actual - 2), min($ultima, $actual + 2));
@endphp

{{-- Barra de páginas --}}
<nav class="paginacion" aria-label="Paginación">
    {{-- Botón "Anterior": en la primera página se ve apagado y no lleva a ningún lado --}}
    <a href="{{ $paginador->previousPageUrl() ?? '#' }}" class="btn btn-borde {{ $paginador->onFirstPage() ? 'inactivo' : '' }}">Anterior</a>

    {{-- Un botón por cada número de página; el de la página actual se resalta --}}
    @foreach ($paginas as $numero => $url)
        <a href="{{ $url }}" class="btn {{ $numero === $actual ? 'actual' : 'btn-borde' }}" @if ($numero === $actual) aria-current="page" @endif>{{ $numero }}</a>
    @endforeach

    {{-- Botón "Siguiente": en la última página se ve apagado y no lleva a ningún lado --}}
    <a href="{{ $paginador->nextPageUrl() ?? '#' }}" class="btn btn-borde {{ $paginador->hasMorePages() ? '' : 'inactivo' }}">Siguiente</a>
</nav>
