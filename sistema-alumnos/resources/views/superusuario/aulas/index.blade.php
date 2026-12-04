@extends('layouts.panel')

@section('titulo', 'Aulas')
{{-- Título de la ventana emergente que aparece al modificar un aula (el aviso de éxito lo manda el controlador) --}}
@section('titulo-exito', 'Aula actualizada')

@section('contenido')
    @php
        // Hay algún filtro activo (texto buscado o tipo elegido)
        $hayFiltros = $buscar !== '' || $tipo !== 'todos';
    @endphp
    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.superusuario') }}">Panel SuperUsuario</a> › Aulas</p>
                <h1>Aulas</h1>
                <p class="encabezado-subtitulo">Las aulas que registres aquí son las que el administrador elige al armar los
                    horarios.</p>
            </div>
            <div class="encabezado-acciones">
                {{-- Botón "Regresar": lleva al menú principal del SuperUsuario --}}
                <x-boton-regresar />
                <a href="{{ route('superusuario.aulas.create') }}" class="btn btn-primario">+ Registrar aula</a>
            </div>
        </div>

        {{-- Recordatorio: las aulas no tienen baja ni se eliminan --}}
        <div class="aviso informativo">Las aulas no se eliminan ni se dan de baja. Las aulas especiales (laboratorios,
            talleres, cómputo) se registran aquí mismo, con el tipo "Especial".</div>

        {{-- Con aulas registradas (o con algún filtro puesto) se muestran el buscador y el filtro. Sin ninguna aula registrada solo se invita a registrar la primera --}}
        @if ($aulas->total() > 0 || $hayFiltros)
            {{-- Filtros por GET: se aplican solos al escribir o al elegir un tipo, y quedan en la URL (la paginación los conserva) --}}
            <form method="GET" action="{{ route('superusuario.aulas.index') }}" class="filtros filtros-aulas" x-data>
                <div class="grupo crece">
                    <label class="etiqueta" for="buscar">Buscar por edificio o descripción</label>
                    <input class="entrada" type="search" id="buscar" name="buscar" value="{{ $buscar }}"
                        autocomplete="off" placeholder="Por ejemplo, Laboratorio o Edificio B"
                        @if ($buscar !== '') autofocus onfocus="this.setSelectionRange(this.value.length, this.value.length)" @endif
                        @input.debounce.500ms="$el.form.requestSubmit()">
                </div>
                <div class="grupo fijo">
                    <label class="etiqueta" for="tipo">Tipo de aula</label>
                    <select class="entrada" id="tipo" name="tipo" @change="$el.form.requestSubmit()">
                        <option value="todos" @selected($tipo === 'todos')>Todas</option>
                        @foreach ($tipos as $valor => $texto)
                            <option value="{{ $valor }}" @selected($tipo === (string) $valor)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- Sin JavaScript, Enter en el buscador también envía el formulario; este botón queda oculto --}}
                <noscript><button type="submit" class="btn btn-primario">Buscar</button></noscript>
            </form>
        @endif

        @if ($aulas->total() === 0 && $hayFiltros)
            {{-- Hay aulas, pero ninguna coincide con lo buscado --}}
            <div class="aula-vacio">
                <h2>No hay aulas con esa búsqueda</h2>
                <p>Revisa el texto o cambia el tipo de aula. También puedes quitar los filtros para ver todas.</p>
                <a href="{{ route('superusuario.aulas.index') }}" class="btn btn-borde">Quitar filtros</a>
            </div>
        @elseif ($aulas->total() === 0)
            {{-- Todavía no hay ninguna aula registrada --}}
            <div class="aula-vacio">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 22V4a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v18" />
                    <path d="M16 9h2a1 1 0 0 1 1 1v12" />
                    <path d="M3 22h18" />
                    <line x1="9" y1="7" x2="13" y2="7" />
                    <line x1="9" y1="11" x2="13" y2="11" />
                    <line x1="9" y1="15" x2="13" y2="15" />
                </svg>
                <h2>Aún no hay aulas registradas</h2>
                <p>Registra las aulas del plantel para que el administrador pueda asignarlas a los horarios de los grupos.
                </p>
                <a href="{{ route('superusuario.aulas.create') }}" class="btn btn-primario">Registrar la primera aula</a>
            </div>
        @else
            {{-- Tabla de aulas, ordenadas por edificio y descripción --}}
            <div class="tabla-contenedor">
                <table class="tabla tabla-aulas">
                    <thead>
                        <tr>
                            <th>Edificio</th>
                            <th>Descripción</th>
                            <th>Tipo</th>
                            <th>Uso en horarios</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($aulas as $aula)
                            <tr>
                                <td class="sin-salto"><strong>{{ $aula->edificio }}</strong></td>
                                <td>{{ $aula->descripcion }}</td>
                                <td class="sin-salto"><span
                                        class="insignia {{ $aula->tipo === \App\Models\Salon::TIPO_ESPECIAL ? 'especial' : 'neutra' }}">{{ $aula->tipo_corto }}</span>
                                </td>
                                <td class="sin-salto">
                                    @if ($aula->clases_count === 0)
                                        <span class="tenue">Sin clases</span>
                                    @else
                                        {{ $aula->clases_count }} {{ $aula->clases_count === 1 ? 'clase' : 'clases' }}
                                    @endif
                                </td>
                                <td class="sin-salto">
                                    <div class="acciones">
                                        <a href="{{ route('superusuario.aulas.edit', $aula) }}"
                                            class="btn btn-mini editar">Editar</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Resumen del listado y, si hay más de una página, Anterior / Siguiente --}}
            <div class="pie-tabla">
                <span>Mostrando {{ $aulas->firstItem() }}–{{ $aulas->lastItem() }} de {{ $aulas->total() }}
                    {{ $aulas->total() === 1 ? 'aula' : 'aulas' }}.</span>
                @if ($aulas->hasPages())
                    <nav class="paginacion" aria-label="Paginación">
                        <a href="{{ $aulas->previousPageUrl() ?? '#' }}"
                            class="btn btn-borde {{ $aulas->onFirstPage() ? 'inactivo' : '' }}">Anterior</a>
                        <span>Página {{ $aulas->currentPage() }} de {{ $aulas->lastPage() }}</span>
                        <a href="{{ $aulas->nextPageUrl() ?? '#' }}"
                            class="btn btn-borde {{ $aulas->hasMorePages() ? '' : 'inactivo' }}">Siguiente</a>
                    </nav>
                @endif
            </div>
        @endif
    </div>
@endsection
