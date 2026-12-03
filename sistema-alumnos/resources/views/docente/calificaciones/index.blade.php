@extends('layouts.panel')

@section('titulo', 'Mis grupos y materias')

@section('contenido')
@php
    // Texto que se muestra para cada estado de un parcial.
    $etiquetas = ['completo' => 'Completo', 'incompleto' => 'Incompleto', 'sin_captura' => 'Sin captura'];
@endphp
{{-- Pantalla "Mis grupos y materias" del docente: lista cada grupo y materia que da en el periodo en curso y, por cada parcial, --}}
{{-- cuántos alumnos ya tienen calificación. Desde aquí se entra a capturar o editar un parcial. --}}
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Docente › Calificaciones</p>
            <h1>Mis grupos y materias</h1>
            <p class="encabezado-subtitulo">{{ $periodo ? "Periodo vigente: {$periodo->rango_corto} · {$docente->nombre_completo}" : 'No hay un periodo escolar registrado.' }}</p>
        </div>
        {{-- Botón para regresar al menú principal del docente. --}}
        <x-boton-regresar />
    </div>

    {{-- Tarjeta con la tabla de grupos y materias y su leyenda. --}}
    <div class="hor-tarjeta">
        <h2>Capturar calificaciones</h2>
        <p class="ayuda" style="margin-top: 0">Cada bloque muestra cuántos alumnos ya tienen calificación. Elige un bloque para capturarlo o editarlo.</p>

        <div class="tabla-contenedor cal-contenedor">
            <table class="tabla cal-tabla-grupos">
                <thead>
                    <tr>
                        <th>Grupo</th>
                        <th>Materia</th>
                        <th>Alumnos</th>
                        <th>Bloque 1</th>
                        <th>Bloque 2</th>
                        <th>Bloque 3</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- Una fila por cada grupo y materia que el docente da en el periodo. --}}
                    @forelse ($filas as $fila)
                        <tr>
                            <td><strong>{{ $fila['grupo'] }}</strong></td>
                            <td>
                                <strong>{{ $fila['clave'] }}</strong>
                                <small class="cal-subtexto">{{ $fila['materia'] }}</small>
                            </td>
                            <td>{{ $fila['alumnos'] }}</td>
                            {{-- Una celda por cada parcial: es un enlace a su captura y muestra cuántos alumnos ya tienen calificación (por ejemplo, 12 / 40) --}}
                            {{-- y su estado. El color cambia según el estado. --}}
                            @foreach ($fila['bloques'] as $numero => $bloque)
                                <td>
                                    <a href="{{ route('docente.calificaciones.edit', [$fila['id_grupo'], $fila['id_materia'], $numero]) }}"
                                       class="cal-chip {{ $bloque['estado'] }}"
                                       aria-label="Bloque {{ $numero }} de {{ $fila['clave'] }} en {{ $fila['grupo'] }}: {{ $etiquetas[$bloque['estado']] }}">
                                        <strong>{{ $bloque['capturadas'] }} / {{ $bloque['total'] }}</strong>
                                        <span>{{ $etiquetas[$bloque['estado']] }}</span>
                                    </a>
                                </td>
                            @endforeach
                        </tr>
                    {{-- Si el docente no tiene clases en el periodo, se muestra este aviso. --}}
                    @empty
                        <tr><td colspan="6" class="vacio">Aún no tienes clases asignadas en el periodo vigente.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Leyenda: qué significa cada estado del parcial. --}}
        <div class="cal-leyenda">
            <strong>Estado del bloque:</strong>
            <span><i class="insignia activo">Completo</i> todos los alumnos tienen calificación</span>
            <span><i class="insignia aviso">Incompleto</i> faltan alumnos por capturar</span>
            <span><i class="insignia neutra">Sin captura</i> ninguna calificación todavía</span>
        </div>
    </div>
</div>
@endsection
