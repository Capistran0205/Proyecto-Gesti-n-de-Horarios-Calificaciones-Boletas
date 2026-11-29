@extends('layouts.panel')

@section('titulo', 'Mis grupos y materias')

@section('contenido')
@php
    $etiquetas = ['completo' => 'Completo', 'incompleto' => 'Incompleto', 'sin_captura' => 'Sin captura'];
@endphp
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Docente › Calificaciones</p>
            <h1>Mis grupos y materias</h1>
            <p class="encabezado-subtitulo">{{ $periodo ? "Periodo vigente: {$periodo->rango_corto} · {$docente->nombre_completo}" : 'No hay un periodo escolar registrado.' }}</p>
        </div>
        <x-boton-regresar />
    </div>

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
                    @forelse ($filas as $fila)
                        <tr>
                            <td><strong>{{ $fila['grupo'] }}</strong></td>
                            <td>
                                <strong>{{ $fila['clave'] }}</strong>
                                <small class="cal-subtexto">{{ $fila['materia'] }}</small>
                            </td>
                            <td>{{ $fila['alumnos'] }}</td>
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
                    @empty
                        <tr><td colspan="6" class="vacio">Aún no tienes clases asignadas en el periodo vigente.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="cal-leyenda">
            <strong>Estado del bloque:</strong>
            <span><i class="insignia activo">Completo</i> todos los alumnos tienen calificación</span>
            <span><i class="insignia aviso">Incompleto</i> faltan alumnos por capturar</span>
            <span><i class="insignia neutra">Sin captura</i> ninguna calificación todavía</span>
        </div>
    </div>
</div>
@endsection
