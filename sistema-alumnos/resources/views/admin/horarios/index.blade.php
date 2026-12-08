@extends('layouts.panel')

@section('titulo', 'Horarios')
@section('titulo-errores', 'No se pudo completar la operación')

@section('contenido')
    {{-- Pantalla principal de horarios: lista de los grupos del periodo con el estado de su horario. Desde aquí se entra a armar o revisar el horario de cada grupo --}}
    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"> <a href="{{ route('panel.administrador') }}">Panel Administrador </a>› Horarios</p>
                <h1>Horarios</h1>
                {{-- Dice qué periodo se está viendo (vigente o escolar) o avisa que todavía no hay periodos registrados --}}
                <p class="encabezado-subtitulo">
                    @if ($periodo)
                        Periodo {{ $periodo->id === $periodoVigente?->id ? 'vigente' : 'escolar' }}:
                        {{ $periodo->rango_corto }}. El horario se arma por grupo; el del docente se genera solo.
                    @else
                        Aún no hay periodos escolares registrados: registra uno para poder armar horarios.
                    @endif
                </p>
            </div>
            <div class="encabezado-acciones">
                <x-boton-regresar />
                {{-- Acceso al horario de cada docente (solo consulta) --}}
                <a href="{{ route('admin.horarios.docentes.index') }}" class="btn btn-borde">Horarios de docentes</a>
            </div>
        </div>

        {{-- Filtros: semestre y estado del horario (completo, incompleto o sin horario); se aplican solos al elegir un valor. Si ya se había elegido un periodo, se conserva --}}
        <form method="GET" action="{{ route('admin.horarios.index') }}" class="filtros" x-data>
            @if (request()->filled('periodo'))
                <input type="hidden" name="periodo" value="{{ $idPeriodo }}">
            @endif
            <div class="grupo medio-ancho">
                <label class="etiqueta" for="semestre">Semestre</label>
                <select class="entrada" id="semestre" name="semestre" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($semestre === 'todos')>Todos</option>
                    @for ($numero = \App\Models\Alumno::SEMESTRE_MINIMO; $numero <= \App\Models\Alumno::SEMESTRE_MAXIMO; $numero++)
                        <option value="{{ $numero }}" @selected($semestre === (string) $numero)>{{ $numero }}</option>
                    @endfor
                </select>
            </div>
            <div class="grupo fijo">
                <label class="etiqueta" for="estado">Estado del horario</label>
                <select class="entrada" id="estado" name="estado" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($estado === 'todos')>Todos</option>
                    <option value="completo" @selected($estado === 'completo')>Completo</option>
                    <option value="incompleto" @selected($estado === 'incompleto')>Incompleto</option>
                    <option value="sin_horario" @selected($estado === 'sin_horario')>Sin horario</option>
                </select>
            </div>
            <a href="{{ route('admin.horarios.index') }}" class="btn btn-borde">Limpiar</a>
        </form>

        {{-- Lista de grupos: una fila por cada grupo --}}
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead>
                    <tr>
                        <th>Grupo</th>
                        <th>Semestre</th>
                        <th>Especialidad</th>
                        <th>Horario</th>
                        <th>Horas</th>
                        <th>Pendiente</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- Se repite una fila por cada grupo del periodo --}}
                    @forelse ($grupos as $grupo)
                        @php
                            // Resumen de horas de este grupo (ya calculado en el controlador)
                            $resumen = $resumenes[$grupo->id];
                            // Sin horario significa que el grupo no tiene ninguna clase
                            $sinHorario = $resumen['clases'] === 0;
                            // Si el periodo ya terminó, el horario solo se puede consultar
                            $editable = $grupo->permiteEditarHorario();
                        @endphp
                        <tr>
                            <td><strong>{{ $grupo->nombre_grupo }}</strong></td>
                            <td>{{ $grupo->semestre }}</td>
                            <td>{{ $grupo->especialidad->descripcion ?? '—' }}</td>
                            <td>
                                {{-- Etiqueta del horario: gris si no tiene clases, verde si está completo, amarilla si le faltan o le sobran horas --}}
                                @if ($sinHorario)
                                    <span class="insignia neutra">Sin horario</span>
                                @elseif ($resumen['completo'])
                                    <span class="insignia activo">Completo</span>
                                @else
                                    <span class="insignia aviso">Incompleto</span>
                                @endif
                            </td>
                            {{-- Horas asignadas / horas que necesita el grupo en total --}}
                            <td>{{ $resumen['clases'] }} / {{ $resumen['requeridas'] }}</td>
                            <td class="tenue-celda">
                                {{-- Qué está pendiente: sin clases, nada, o las horas que faltan y las que sobran --}}
                                @if ($sinHorario)
                                    Sin clases asignadas
                                @elseif ($resumen['completo'])
                                    —
                                @else
                                    {{ collect([
                                        $resumen['faltan'] > 0 ? "Faltan {$resumen['faltan']} h" : null,
                                        $resumen['sobran'] > 0 ? "Sobran {$resumen['sobran']} h" : null,
                                    ])->filter()->implode(' · ') }}
                                @endif
                            </td>
                            <td>
                                {{-- Botón de la fila: "Armar horario" si está vacío, "Ver / editar" si ya tiene clases y se puede modificar, o "Ver" si el periodo ya terminó --}}
                                <a href="{{ route('admin.horarios.edit', $grupo) }}"
                                    class="btn btn-mini {{ $sinHorario && $editable ? 'armar' : 'editar' }}">{{ $sinHorario && $editable ? 'Armar horario' : ($editable ? 'Ver / editar' : 'Ver') }}</a>
                            </td>
                        </tr>
                        {{-- Mensaje cuando no hay grupos que mostrar --}}
                    @empty
                        <tr>
                            <td colspan="7" class="vacio">No se encontraron
                                grupos{{ $periodo ? '' : ': no hay un periodo escolar' }}.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Total de grupos, aclaración de qué es un horario completo y botones para cambiar de página --}}
        <div class="pie-tabla">
            <span>Mostrando {{ $grupos->count() }} de {{ $grupos->total() }} grupos. Un horario está completo cuando cada
                materia tiene exactamente sus horas semanales.</span>
            <x-paginacion :paginador="$grupos" />
        </div>
    </div>
@endsection
