@extends('layouts.panel')

@section('titulo', 'Horarios')
@section('titulo-errores', 'No se pudo completar la operación')

@section('contenido')
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Administrador › Horarios</p>
            <h1>Horarios</h1>
            <p class="encabezado-subtitulo">
                @if ($periodo)
                    Periodo {{ $periodo->id === $periodoVigente?->id ? 'vigente' : 'escolar' }}: {{ $periodo->rango_corto }}. El horario se arma por grupo; el del docente se genera solo.
                @else
                    Aún no hay periodos escolares registrados: registra uno para poder armar horarios.
                @endif
            </p>
        </div>
        <div class="encabezado-acciones">
            <x-boton-regresar />
            <a href="{{ route('admin.horarios.docentes.index') }}" class="btn btn-borde">Horarios de docentes</a>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.horarios.index') }}" class="filtros">
        @if (request()->filled('periodo'))
            <input type="hidden" name="periodo" value="{{ $idPeriodo }}">
        @endif
        <div class="grupo medio-ancho">
            <label class="etiqueta" for="semestre">Semestre</label>
            <select class="entrada" id="semestre" name="semestre">
                <option value="todos" @selected($semestre === 'todos')>Todos</option>
                @for ($numero = \App\Models\Alumno::SEMESTRE_MINIMO; $numero <= \App\Models\Alumno::SEMESTRE_MAXIMO; $numero++)
                    <option value="{{ $numero }}" @selected($semestre === (string) $numero)>{{ $numero }}</option>
                @endfor
            </select>
        </div>
        <div class="grupo fijo">
            <label class="etiqueta" for="estado">Estado del horario</label>
            <select class="entrada" id="estado" name="estado">
                <option value="todos" @selected($estado === 'todos')>Todos</option>
                <option value="completo" @selected($estado === 'completo')>Completo</option>
                <option value="incompleto" @selected($estado === 'incompleto')>Incompleto</option>
                <option value="sin_horario" @selected($estado === 'sin_horario')>Sin horario</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primario">Buscar</button>
        <a href="{{ route('admin.horarios.index') }}" class="btn btn-borde">Limpiar</a>
    </form>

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
                @forelse ($grupos as $grupo)
                    @php
                        $resumen = $resumenes[$grupo->id];
                        $sinHorario = $resumen['clases'] === 0;
                        $editable = $grupo->permiteEditarHorario();
                    @endphp
                    <tr>
                        <td><strong>{{ $grupo->nombre_grupo }}</strong></td>
                        <td>{{ $grupo->semestre }}</td>
                        <td>{{ $grupo->especialidad->descripcion ?? '—' }}</td>
                        <td>
                            @if ($sinHorario)
                                <span class="insignia neutra">Sin horario</span>
                            @elseif ($resumen['completo'])
                                <span class="insignia activo">Completo</span>
                            @else
                                <span class="insignia aviso">Incompleto</span>
                            @endif
                        </td>
                        <td>{{ $resumen['clases'] }} / {{ $resumen['requeridas'] }}</td>
                        <td class="tenue-celda">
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
                            <a href="{{ route('admin.horarios.edit', $grupo) }}"
                               class="btn btn-mini {{ $sinHorario && $editable ? 'armar' : 'editar' }}">{{ $sinHorario && $editable ? 'Armar horario' : ($editable ? 'Ver / editar' : 'Ver') }}</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="vacio">No se encontraron grupos{{ $periodo ? '' : ': no hay un periodo escolar' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="pie-tabla">
        <span>Mostrando {{ $grupos->count() }} de {{ $grupos->total() }} grupos. Un horario está completo cuando cada materia tiene exactamente sus horas semanales.</span>
        <x-paginacion :paginador="$grupos" />
    </div>
</div>
@endsection
