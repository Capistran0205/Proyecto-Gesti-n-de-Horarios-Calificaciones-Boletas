{{--
    Cuadrícula semanal de solo lectura (docente, alumno y las dos vistas del administrador).
    - cuadricula: [dia][bloque] => fila de vw_horario_docente (modo 'docente') o de vw_horario_alumno (modo 'alumno')
    - modo 'docente': cada celda lleva clave, grupo y aula; la hora sin clase dice "Descarga"
    - modo 'alumno': cada celda lleva clave, nombre del docente y aula; la hora sin clase queda en "—"
    - noDisponible: [dia][bloque] => true fuera de la disponibilidad del docente; solo la usa el administrador (celda rayada)
--}}
@props(['cuadricula', 'modo' => 'docente', 'noDisponible' => null])

@php
    $filas = \App\Models\DetalleHorarioGrupo::filasDeLaCuadricula();
    $dias = config('horario.dias');
@endphp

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
                                    <div class="hor-celda estatica color-{{ $clase['id_materia'] % 6 }}" title="{{ $clase['materia_nombre'] }}">
                                        <strong>{{ $clase['materia_clave'] }}</strong>
                                        @if ($modo === 'alumno')
                                            <span class="secundario" title="{{ $clase['docente_nombre'] }}">{{ $clase['docente_nombre'] }}</span>
                                        @else
                                            <span class="secundario">Grupo {{ $clase['grupo_nombre'] }}</span>
                                        @endif
                                        <span class="secundario" title="{{ $clase['salon_edificio'] }} · {{ $clase['salon_descripcion'] }}">{{ $clase['salon_edificio'] }} · {{ $clase['salon_descripcion'] }}</span>
                                    </div>
                                @elseif ($modo === 'alumno')
                                    <div class="hor-celda estatica vacia">—</div>
                                @elseif ($noDisponible[$dia][$fila['numero']] ?? false)
                                    <div class="hor-celda estatica fuera" title="Fuera de su disponibilidad"></div>
                                @else
                                    <div class="hor-celda estatica descarga">Descarga</div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
</div>
