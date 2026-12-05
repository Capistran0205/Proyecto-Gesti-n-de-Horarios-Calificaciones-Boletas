{{--
    Cuadrícula semanal de solo lectura: una tabla con los días en columnas y los bloques de clase en filas (los descansos son filas fijas).
    La usan las pantallas de horario del docente, del alumno y las dos vistas del administrador.
    Datos que recibe:
    - cuadricula: las clases ya acomodadas por día y bloque (vienen de la vista de la base de datos del docente o del alumno)
    - modo "docente": cada celda lleva la clave de la materia, el grupo y el aula; la hora sin clase dice "Descarga"
    - modo "alumno": cada celda lleva la clave de la materia, el nombre del docente y el aula; la hora sin clase queda en "—"
    - noDisponible: marca las horas fuera de la disponibilidad del docente (celda rayada); solo la usa el administrador
--}}
@props(['cuadricula', 'modo' => 'docente', 'noDisponible' => null])

@php
    // Filas de la tabla (bloques de clase y descansos, en orden) y nombres de los días: salen de la configuración de horarios
    $filas = \App\Models\DetalleHorarioGrupo::filasDeLaCuadricula();
    $dias = config('horario.dias');
@endphp

{{-- Tabla del horario: encabezado con los días y una fila por cada bloque de clase o descanso --}}
<div class="hor-contenedor">
    <table class="hor-tabla">
        <thead>
            <tr>
                <th class="hor-col-hora">Hora</th>
                {{-- Una columna por cada día de la semana --}}
                @foreach ($dias as $nombreDia)
                    <th>{{ $nombreDia }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            {{-- Se recorre cada fila de la tabla: un bloque de clase o un descanso --}}
            @foreach ($filas as $fila)
                {{-- Descanso: una sola celda que ocupa todos los días, con su hora. En los descansos no se asignan clases --}}
                @if ($fila['tipo'] === 'descanso')
                    <tr class="hor-descanso">
                        <td class="hor-hora">{{ $fila['inicio'] }} – {{ $fila['fin'] }}</td>
                        <td colspan="{{ count($dias) }}">Descanso</td>
                    </tr>
                @else
                    <tr>
                        {{-- Bloque de clase: primero su número y su hora, y luego una celda por cada día --}}
                        <td class="hor-hora"><strong>Bloque {{ $fila['numero'] }}</strong>{{ $fila['inicio'] }} – {{ $fila['fin'] }}</td>
                        @foreach (array_keys($dias) as $dia)
                            {{-- Clase que toca en este día y bloque (queda vacía si no hay ninguna) --}}
                            @php $clase = $cuadricula[$dia][$fila['numero']] ?? null; @endphp
                            <td>
                                {{-- Con clase: el color depende de la materia (para distinguirlas); se muestra la clave, el docente o el grupo según el modo, y el aula. Al pasar el cursor se ve el nombre completo --}}
                                @if ($clase)
                                    {{-- Las clases de una opción de currículum ampliado o formación laboral (Plan 13) traen id_oferta: se marcan con "CA/FL" y borde punteado --}}
                                    @php $esOpcion = ! empty($clase['id_oferta']); @endphp
                                    <div class="hor-celda estatica color-{{ $clase['id_materia'] % 6 }} {{ $esOpcion ? 'con-opcion' : '' }}" title="{{ $clase['materia_nombre'] }}{{ $esOpcion ? ' (currículum ampliado / formación laboral)' : '' }}">
                                        @if ($esOpcion)
                                            <span class="etiqueta-opcion">CA/FL</span>
                                        @endif
                                        <strong>{{ $clase['materia_clave'] }}</strong>
                                        {{-- Modo alumno: se ve el nombre del docente; modo docente: se ve el grupo --}}
                                        @if ($modo === 'alumno')
                                            <span class="secundario" title="{{ $clase['docente_nombre'] }}">{{ $clase['docente_nombre'] }}</span>
                                        @else
                                        {{-- Sin clase, modo docente y dentro de su disponibilidad: hora libre, que se muestra como "Descarga" --}}
                                            <span class="secundario">Grupo {{ $clase['grupo_nombre'] }}</span>
                                        @endif
                                        <span class="secundario" title="{{ $clase['salon_edificio'] }} · {{ $clase['salon_descripcion'] }}">{{ $clase['salon_edificio'] }} · {{ $clase['salon_descripcion'] }}</span>
                                    </div>
                                @elseif ($modo === 'alumno')
                                {{-- Sin clase, modo alumno: se muestra un guion --}}
                                    <div class="hor-celda estatica vacia">—</div>
                                @elseif ($noDisponible[$dia][$fila['numero']] ?? false)
                                {{-- Sin clase y fuera de la disponibilidad del docente: celda rayada (solo la ve el administrador) --}}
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
