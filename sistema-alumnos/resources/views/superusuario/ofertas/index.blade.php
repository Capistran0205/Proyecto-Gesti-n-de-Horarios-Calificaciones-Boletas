@extends('layouts.panel')

@section('titulo', 'Cupo de ofertas de CA y FL')
@section('titulo-errores', 'No se pudo completar la operación')

@section('contenido')
    {{-- Cupo de las ofertas de currículum ampliado (CA) y formación laboral (FL). El administrador abre cada oferta con 40 lugares; solo el SuperUsuario puede cambiarlo --}}
    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.superusuario') }}"> Panel SuperUsuario </a> › Cupo de ofertas CA/FL
                </p>
                <h1>Cupo de ofertas de CA y FL</h1>
                <p class="encabezado-subtitulo">Consulta los lugares de cada oferta y amplíalos cuando haga falta. El cupo
                    nunca puede ser menor a los alumnos inscritos.</p>
            </div>
            <div class="encabezado-acciones">
                <x-boton-regresar />
            </div>
        </div>

        {{-- Filtros: periodo, tipo (CA o FL) y semestre; se aplican solos al elegir un valor --}}
        <form method="GET" action="{{ route('superusuario.ofertas.index') }}" class="filtros" x-data>
            <div class="grupo crece">
                <label class="etiqueta" for="periodo">Periodo</label>
                <select class="entrada" id="periodo" name="periodo" @change="$el.form.requestSubmit()">
                    @foreach ($periodos as $opcionPeriodo)
                        <option value="{{ $opcionPeriodo->id }}" @selected((int) $idPeriodo === $opcionPeriodo->id)>
                            {{ $opcionPeriodo->nombre }}{{ $opcionPeriodo->id === $periodoVigente?->id ? ' (vigente)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="grupo medio">
                <label class="etiqueta" for="tipo">Tipo</label>
                <select class="entrada" id="tipo" name="tipo" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($tipo === 'todos')>Todos</option>
                    @foreach ($tipos as $valor => $texto)
                        <option value="{{ $valor }}" @selected($tipo === (string) $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grupo medio">
                <label class="etiqueta" for="semestre">Semestre</label>
                <select class="entrada" id="semestre" name="semestre" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($semestre === 'todos')>Todos</option>
                    @for ($numero = \App\Models\Alumno::SEMESTRE_MINIMO; $numero <= \App\Models\Alumno::SEMESTRE_MAXIMO; $numero++)
                        <option value="{{ $numero }}" @selected($semestre === (string) $numero)>{{ $numero }}</option>
                    @endfor
                </select>
            </div>
            <a href="{{ route('superusuario.ofertas.index') }}" class="btn btn-borde">Limpiar</a>
        </form>

        {{-- Una fila por oferta abierta en el periodo --}}
        <div class="tabla-contenedor">
            <table class="tabla tabla-ancha">
                <thead>
                    <tr>
                        <th>Opción</th>
                        <th>Tipo</th>
                        <th>Sem.</th>
                        <th>Docente</th>
                        <th>Inscritos</th>
                        <th>Lugares libres</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ofertas as $oferta)
                        @php
                            $materia = $oferta->materia;
                            $esCa = $materia->tipo === \App\Models\OpcionCaFl::TIPO_CA;
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $materia->opcion->nombre }}</strong><br>
                                <span class="tenue-celda">{{ $materia->clave }} · {{ $materia->nombre }}</span>
                            </td>
                            <td><span
                                    class="insignia {{ $esCa ? 'oferta-ampliado' : 'neutra' }}">{{ $esCa ? 'Ampliado' : 'Laboral' }}</span>
                            </td>
                            <td>{{ $materia->semestre }}</td>
                            <td>{{ $oferta->docente->usuario->nombre_completo }}</td>
                            <td class="sin-salto">{{ $oferta->totalInscritos() }} / {{ $oferta->capacidad_max }}</td>
                            <td>
                                {{-- Sobrecupo: la inscripción automática puede dejar más inscritos que lugares (RN-CAFL-06) --}}
                                @if ($oferta->sobrecupo() > 0)
                                    <span class="insignia oferta-alerta">Sobrecupo +{{ $oferta->sobrecupo() }}</span>
                                @elseif ($oferta->estaLlena())
                                    <span class="insignia lleno">Lleno</span>
                                @else
                                    {{ $oferta->lugaresDisponibles() }}
                                @endif
                            </td>
                            <td>
                                <div class="acciones">
                                    <a href="{{ route('superusuario.ofertas.cupo.edit', $oferta) }}"
                                        class="btn btn-mini editar">Cambiar cupo</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="vacio">No se encontraron ofertas en este periodo.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pie-tabla">
            <span>Mostrando {{ $ofertas->count() }} de {{ $ofertas->total() }} ofertas. Las ofertas las abre el
                administrador con {{ \App\Models\OfertaMateria::CAPACIDAD_INICIAL }} lugares.</span>
            <x-paginacion :paginador="$ofertas" />
        </div>
    </div>
@endsection
