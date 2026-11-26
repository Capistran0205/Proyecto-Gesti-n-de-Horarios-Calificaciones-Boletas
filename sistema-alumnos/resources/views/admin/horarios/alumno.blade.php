@extends('layouts.panel')

@section('titulo', 'Horario del grupo ' . $grupo->nombre_grupo . ' · vista del alumno')

@php
    $filas = \App\Models\DetalleHorarioGrupo::filasDeLaCuadricula();
    $dias = config('horario.dias');
    $sinHorario = $resumen['clases'] === 0;
@endphp

@section('contenido')
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Administrador › <a href="{{ route('admin.horarios.index') }}">Horarios</a> › <a href="{{ route('admin.horarios.edit', $grupo) }}">{{ $grupo->nombre_grupo }}</a> › Vista del alumno</p>
            <h1>Horario del grupo {{ $grupo->nombre_grupo }} · vista del alumno</h1>
            <p class="encabezado-subtitulo">Así lo ven los alumnos del grupo en su panel. Solo consulta: para cambiarlo, edita la cuadrícula del grupo.</p>
        </div>
        <a href="{{ route('admin.horarios.edit', $grupo) }}" class="btn btn-borde">Volver al horario del grupo</a>
    </div>

    <dl class="hor-resumen hor-bloque-resumen">
        <div><dt>Grupo</dt><dd>{{ $grupo->nombre_grupo }}</dd></div>
        <div><dt>Semestre</dt><dd>{{ $grupo->semestre }}</dd></div>
        @if ($grupo->especialidad)
            <div><dt>Especialidad</dt><dd>{{ $grupo->especialidad->descripcion }}</dd></div>
        @endif
        <div><dt>Periodo</dt><dd>{{ $grupo->periodo->rango_corto }}</dd></div>
        <div><dt>Alumnos inscritos</dt><dd>{{ $grupo->alumnos_count }} / {{ $grupo->capacidad_max }}</dd></div>
        <div>
            <dt>Estado del horario</dt>
            <dd>
                @if ($sinHorario)
                    <span class="insignia neutra">Sin horario</span>
                @elseif ($resumen['completo'])
                    <span class="insignia activo">Completo · {{ $resumen['clases'] }} / {{ $resumen['requeridas'] }} h</span>
                @else
                    <span class="insignia aviso">Incompleto · {{ $resumen['clases'] }} / {{ $resumen['requeridas'] }} h</span>
                @endif
            </dd>
        </div>
    </dl>

    <div class="hor-contenedor">
        <table class="hor-tabla">
            <thead>
                <tr>
                    <th class="hor-col-hora">Hora</th>
                    @foreach ($dias as $nombreDia)
                        <th>{{ $nombreDia }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($filas as $fila)
                    @if ($fila['tipo'] === 'descanso')
                        <tr class="hor-descanso">
                            <td class="hor-hora">{{ $fila['inicio'] }} – {{ $fila['fin'] }}</td>
                            <td colspan="{{ count($dias) }}">Descanso</td>
                        </tr>
                    @else
                        <tr>
                            <td class="hor-hora"><strong>Bloque {{ $fila['numero'] }}</strong>{{ $fila['inicio'] }} – {{ $fila['fin'] }}</td>
                            @foreach (array_keys($dias) as $dia)
                                @php $clase = $cuadricula[$dia][$fila['numero']] ?? null; @endphp
                                <td>
                                    @if ($clase)
                                        <div class="hor-celda estatica color-{{ $clase['id_materia'] % 6 }}">
                                            <strong>{{ $clase['materia_clave'] }}</strong>
                                            <span class="secundario" title="{{ $clase['docente_nombre'] }}">{{ $clase['docente_nombre'] }}</span>
                                            <span class="secundario" title="{{ $clase['salon_edificio'] }} · {{ $clase['salon_descripcion'] }}">{{ $clase['salon_edificio'] }} · {{ $clase['salon_descripcion'] }}</span>
                                        </div>
                                    @else
                                        <div class="hor-celda estatica vacia">—</div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="hor-tarjeta hor-lista-materias">
        <h2>Materias del grupo</h2>
        <p class="ayuda" style="margin-top: 0">En cada celda aparece la clave; aquí está su nombre completo.</p>
        @foreach ($resumen['materias'] as $materia)
            <div class="hor-fila-materia solo-dos">
                <strong>{{ $materia['clave'] }}</strong>
                <span>{{ $materia['nombre'] }}</span>
                <span class="horas">{{ $materia['requeridas'] }} h a la semana</span>
            </div>
        @endforeach
        @if (count($resumen['materias']) === 0)
            <p class="ayuda">Este grupo aún no tiene materias que le correspondan.</p>
        @endif
    </div>
</div>
@endsection
