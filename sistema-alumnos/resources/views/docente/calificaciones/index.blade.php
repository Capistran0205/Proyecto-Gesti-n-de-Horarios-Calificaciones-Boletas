@extends('layouts.panel')

@section('titulo', 'Mis grupos y materias')

@section('contenido')
    @php
        // Texto que se muestra para cada estado de un bloque.
        $etiquetas = ['completo' => 'Completo', 'incompleto' => 'Incompleto', 'sin_captura' => 'Sin captura'];
    @endphp
    {{-- Pantalla "Mis grupos y materias" del docente: lista cada grupo y materia que da en el periodo en curso (y sus grupos de opción de CA/FL) y, por cada bloque, --}}
    {{-- cuántos alumnos ya tienen calificación. Un bloque sin criterios no se puede capturar: la celda lleva a definirlos. --}}
    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.docente') }}">Panel Docente </a> › Calificaciones</p>
                <h1>Mis grupos y materias</h1>
                <p class="encabezado-subtitulo">
                    {{ $periodo ? "Periodo vigente: {$periodo->rango_corto} · {$docente->nombre_completo}" : 'No hay un periodo escolar registrado.' }}
                </p>
            </div>
            <x-boton-regresar />
        </div>

        @include('docente.calificaciones._pestanas', ['activa' => 'captura'])

        <div class="hor-tarjeta">
            <h2>Capturar calificaciones</h2>
            <p class="ayuda" style="margin-top: 0">Para calificar una materia, define antes los criterios de sus tres
                bloques. Cada bloque muestra cuántos alumnos ya tienen calificación; el candado indica que sus criterios ya
                no se pueden cambiar.</p>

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
                                    @php
                                        $celda = $bloque['celda'];
                                        $nombreFila = "{$fila['clave']} en {$fila['grupo']}";
                                        // A dónde lleva la celda: a definir criterios si no los hay o faltan otros bloques; si no, a la captura (de grupo o de oferta)
                                        $primerFaltante = $fila['faltantes'][0] ?? $numero;
                                        $destino = match ($celda) {
                                            'sin_criterios' => route('docente.calificaciones.criterios.edit', [
                                                $fila['id_materia'],
                                                $numero,
                                            ]),
                                            'no_disponible' => route('docente.calificaciones.criterios.edit', [
                                                $fila['id_materia'],
                                                $primerFaltante,
                                            ]),
                                            default => $fila['id_oferta']
                                                ? route('docente.calificaciones.oferta.edit', [
                                                    $fila['id_oferta'],
                                                    $numero,
                                                ])
                                                : route('docente.calificaciones.edit', [
                                                    $fila['id_grupo'],
                                                    $fila['id_materia'],
                                                    $numero,
                                                ]),
                                        };
                                        $texto = match ($celda) {
                                            'sin_criterios' => 'Definir criterios',
                                            'no_disponible' => 'No disponible',
                                            default => $etiquetas[$celda],
                                        };
                                    @endphp
                                    <td>
                                        <a href="{{ $destino }}" class="cal-chip {{ $celda }}"
                                            aria-label="Bloque {{ $numero }} de {{ $nombreFila }}: {{ $texto }}{{ $bloque['bloqueado'] ? ', criterios bloqueados' : '' }}">
                                            @if ($celda === 'sin_criterios')
                                                <strong>Sin criterios</strong>
                                                <span>Definir criterios</span>
                                            @elseif ($celda === 'no_disponible')
                                                <strong>No disponible</strong>
                                                <span>Faltan criterios</span>
                                            @else
                                                <strong>{{ $bloque['capturadas'] }} / {{ $bloque['total'] }}@if ($bloque['bloqueado'])
                                                        <span aria-hidden="true">🔒</span>
                                                    @endif
                                                </strong>
                                                <span>{{ $texto }}</span>
                                            @endif
                                        </a>
                                    </td>
                                @endforeach
                            </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="vacio">Aún no tienes clases asignadas en el periodo vigente.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="cal-leyenda">
                    <strong>Estado del bloque:</strong>
                    <span><i class="insignia activo">Completo</i> todos los alumnos tienen calificación</span>
                    <span><i class="insignia aviso">Incompleto</i> faltan alumnos por capturar</span>
                    <span><i class="insignia neutra">Sin captura</i> ninguna calificación todavía</span>
                    <span><i class="insignia neutra">Sin criterios</i> hay que definir los criterios del bloque</span>
                    <span><i class="insignia neutra">No disponible</i> faltan los criterios de otro bloque</span>
                </div>
            </div>
        </div>
    @endsection
