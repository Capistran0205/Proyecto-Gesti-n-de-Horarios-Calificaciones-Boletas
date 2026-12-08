@extends('layouts.panel')

@section('titulo', 'Ofertas de CA y FL')
@section('titulo-errores', 'No se pudo completar la operación')

@php
    // Une los nombres de día con "y" al final: "Lun y Mié", "Lun, Mar y Jue"
    $unirDias = function (array $nombres): string {
        $ultimo = array_pop($nombres);

        return $nombres === [] ? $ultimo : implode(', ', $nombres) . ' y ' . $ultimo;
    };

    // Resumen de las clases de una oferta para la columna "Día y horario":
    // si todas caen en el mismo bloque -> días y hora ("Lun y Mié" / "19:40–20:30"); si no -> "N h por semana" y los días
    $resumenHorario = function ($oferta, int $horas) use ($unirDias): array {
        $clases = $oferta->clases;

        if ($clases->isEmpty()) {
            return ['Sin horario', ''];
        }

        $nombresDias = config('horario.dias');
        $dias = $clases->pluck('dia_semana')->unique()->sort()->map(fn($d) => mb_substr($nombresDias[$d], 0, 3))->all();

        if ($clases->count() < $horas) {
            return ['Horario incompleto', $clases->count() . ' de ' . $horas . ' h'];
        }

        $bloques = $clases->pluck('bloque')->unique();
        if ($bloques->count() === 1) {
            $bloque = config('horario.bloques')[$bloques->first()];

            return [$unirDias($dias), $bloque['inicio'] . '–' . $bloque['fin']];
        }

        return [$clases->count() . ' h por semana', $unirDias($dias)];
    };
@endphp

@section('contenido')
    {{-- Ofertas de currículum ampliado (CA) y formación laboral (FL) de un periodo. Desde aquí se abre cada oferta y se arma su horario --}}
    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"> <a href="{{ route('panel.administrador') }}">Panel Administrador </a>› Currículum ampliado
                    y formación laboral › Ofertas</p>
                <h1>Ofertas de currículum ampliado y formación laboral</h1>
                <p class="encabezado-subtitulo">Abre cada opción en el periodo vigente: define su docente, su cupo y su
                    horario. Los alumnos que ya tienen la opción se inscriben solos.</p>
            </div>
            <div class="encabezado-acciones">
                <x-boton-regresar />
            </div>
        </div>

        {{-- Filtros: periodo, tipo (CA o FL) y semestre; se aplican solos al elegir un valor. "Abrir oferta" solo aparece en el periodo vigente cuando quedan opciones sin oferta --}}
        <form method="GET" action="{{ route('admin.ofertas.index') }}" class="filtros" x-data>
            <div class="grupo fijo">
                <label class="etiqueta" for="periodo">Periodo</label>
                <select class="entrada" id="periodo" name="periodo" @change="$el.form.requestSubmit()">
                    @foreach ($periodos as $opcionPeriodo)
                        <option value="{{ $opcionPeriodo->id }}" @selected($opcionPeriodo->id === $idPeriodo)>
                            {{ $opcionPeriodo->rango_corto }}{{ $opcionPeriodo->id === $periodoVigente?->id ? ' (vigente)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="grupo fijo">
                <label class="etiqueta" for="tipo">Tipo</label>
                <select class="entrada" id="tipo" name="tipo" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($tipo === 'todos')>Todos</option>
                    @foreach ($tipos as $valor => $texto)
                        <option value="{{ $valor }}" @selected($tipo === (string) $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grupo medio-ancho">
                <label class="etiqueta" for="semestre">Semestre</label>
                <select class="entrada" id="semestre" name="semestre" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($semestre === 'todos')>Todos</option>
                    @for ($numero = \App\Models\Alumno::SEMESTRE_MINIMO; $numero <= \App\Models\Alumno::SEMESTRE_MAXIMO; $numero++)
                        <option value="{{ $numero }}" @selected($semestre === (string) $numero)>{{ $numero }}</option>
                    @endfor
                </select>
            </div>
            <a href="{{ route('admin.ofertas.index') }}" class="btn btn-borde">Limpiar</a>
            {{-- @if ($puedeAbrir)
                <a href="{{ route('admin.ofertas.create') }}" class="btn btn-primario" style="margin-left: auto">Abrir
                    oferta</a>
            @endif --}}
        </form>

        {{-- Avisos del periodo (no bloquean nada): opciones sin oferta, sobrecupo, lugares que no alcanzan y grupos dentro del bloque reservado --}}
        @if (count($avisos) > 0)
            <div class="aviso advertencia aviso-con-icono aviso-ancho">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
                    <path d="M12 9v4" />
                    <path d="M12 17h.01" />
                </svg>
                <div>
                    <strong>Revisa antes de que empiece el periodo.</strong>
                    <ul>
                        @foreach ($avisos as $aviso)
                            <li>{{ $aviso }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <div class="aviso informativo aviso-ancho">Un alumno de 1.º elige entre las ofertas abiertas de 1.º semestre. Si una
            opción no tiene oferta, no aparece para elegir.</div>

        {{-- Una fila por oferta; las materias que todavía no tienen oferta salen con "Sin oferta" y el botón para abrirla --}}
        <div class="tabla-contenedor">
            <table class="tabla tabla-ancha">
                <thead>
                    <tr>
                        <th>Opción</th>
                        <th>Tipo</th>
                        <th>Docente</th>
                        <th>Día y horario</th>
                        <th>Inscritos</th>
                        <th>Estado</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($filas as $fila)
                        @php
                            $materia = $fila['materia'];
                            $oferta = $fila['oferta'];
                            $esCa = $materia->tipo === \App\Models\OpcionCaFl::TIPO_CA;

                            if ($oferta) {
                                [$lineaUno, $lineaDos] = $resumenHorario($oferta, $materia->horas_semana);
                                $horarioCompleto = $oferta->clases->count() >= $materia->horas_semana;
                                // Falta horario tiene prioridad sobre "Sin lugares": primero hay que armar el horario
                                [$estadoTexto, $estadoClase] = match (true) {
                                    !$horarioCompleto => ['Falta horario', 'oferta-alerta'],
                                    $oferta->estaLlena() => ['Sin lugares', 'baja'],
                                    default => ['Abierta', 'activo'],
                                };
                            }
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $materia->nombre }}</strong><br>
                                <span class="tenue-celda">{{ $materia->clave }} · {{ $materia->semestre }}.º
                                    semestre</span>
                            </td>
                            <td><span
                                    class="insignia {{ $esCa ? 'oferta-ampliado' : 'neutra' }}">{{ $esCa ? 'Ampliado' : 'Laboral' }}</span>
                            </td>
                            @if ($oferta)
                                <td>{{ $oferta->docente->usuario->nombre_completo }}</td>
                                <td>{{ $lineaUno }}@if ($lineaDos !== '')
                                        <br><span class="tenue-celda">{{ $lineaDos }}</span>
                                    @endif
                                </td>
                                <td class="sin-salto">{{ $oferta->totalInscritos() }} de {{ $oferta->capacidad_max }}</td>
                                <td><span class="insignia {{ $estadoClase }}">{{ $estadoTexto }}</span></td>
                                <td>
                                    <a href="{{ route('admin.ofertas.horario', $oferta) }}"
                                        class="btn btn-mini editar">{{ $oferta->permiteEditarHorario() ? 'Editar horario' : 'Ver horario' }}</a>
                                </td>
                            @else
                                <td class="tenue-celda">Sin docente</td>
                                <td class="tenue-celda">Sin horario</td>
                                <td class="sin-salto">0 de {{ \App\Models\OfertaMateria::CAPACIDAD_INICIAL }}</td>
                                <td><span class="insignia oferta-alerta">Sin oferta</span></td>
                                <td>
                                    <a href="{{ route('admin.ofertas.create', ['materia' => $materia->id]) }}"
                                        class="btn btn-mini armar">Abrir oferta</a>
                                </td>
                            @endif
                        </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="vacio">No se encontraron
                                    ofertas{{ $periodo ? '' : ': no hay un periodo escolar' }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="pie-tabla">
                <span>Mostrando {{ $filas->count() }} de {{ $filas->total() }} opciones. El cupo es de
                    {{ \App\Models\OfertaMateria::CAPACIDAD_INICIAL }} lugares; solo el superusuario puede cambiarlo.</span>
                <x-paginacion :paginador="$filas" />
            </div>
        </div>
    @endsection
