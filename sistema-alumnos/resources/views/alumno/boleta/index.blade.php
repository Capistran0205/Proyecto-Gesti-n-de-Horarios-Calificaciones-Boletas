@extends('layouts.panel')

@section('titulo', 'Boleta del semestre')

@section('contenido')
    @php
        // Reglas de calificaciones: dan el formato con un decimal y dicen si una nota aprueba.
        use App\Support\Calificacion;

        // La boleta se puede descargar solo si hay datos y no falta ninguna calificación.
        $disponible = $datos && $datos['disponible'];
    @endphp
    {{-- Pantalla "Boleta del semestre": vista previa de la boleta del alumno, o el aviso de qué calificaciones faltan para poder generarla. --}}
    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.alumno') }}">Panel Alumno </a> › Boleta del semestre</p>
                <h1>Boleta del semestre</h1>
                <p class="encabezado-subtitulo">
                    {{ $periodo ? "Periodo vigente: {$periodo->rango_corto}" : 'No hay un periodo escolar registrado.' }}
                </p>
            </div>
            {{-- Botones: ver las calificaciones, descargar el PDF y regresar al menú principal. --}}
            <div class="pagina-acciones">
                <a href="{{ route('alumno.calificaciones.index') }}" class="btn btn-borde">Ver mis calificaciones</a>
                {{-- El botón de descarga solo aparece cuando la boleta está completa. --}}
                @if ($disponible)
                    <a href="{{ route('alumno.boleta.descargar') }}" class="btn btn-primario">Descargar PDF</a>
                @endif
                <x-boton-regresar />
            </div>
        </div>

        {{-- Según el caso se muestra: un aviso (sin periodo, sin grupo o sin materias), la lista de materias pendientes (boleta incompleta) --}}
        {{-- o la vista previa de la boleta (boleta completa). --}}
        @if (!$periodo)
            <div class="nota-vacia">No hay un periodo escolar registrado.</div>
        @elseif (!$grupo)
            <div class="nota-vacia">Aún no tienes grupo asignado.</div>
        @elseif ($datos['filas'] === [])
            <div class="nota-vacia">Tu grupo aún no tiene materias.</div>
        @elseif (!$disponible)
            <div class="hor-tarjeta">
                <div class="aviso advertencia" role="status">
                    <strong>Tu boleta todavía no se puede generar</strong>
                </div>
                {{-- Requisito de CA/FL (RN-CAFL-12): si falta registrar alguna opción, el aviso dice cuál. --}}
                @if ($datos['mensaje_requisitos'])
                    <div class="aviso advertencia" role="alert">{{ $datos['mensaje_requisitos'] }}</div>
                @endif

                @if ($datos['incompletas'] !== [])
                    <p>La boleta está disponible cuando todas tus materias, incluidas tu currículum ampliado y tu formación
                        laboral, tienen los tres bloques capturados. Estas materias aún tienen calificaciones pendientes:
                    </p>

                    {{-- Materias con parciales pendientes y cuáles faltan en cada una. --}}
                    <div class="bol-pendientes">
                        @foreach ($datos['incompletas'] as $materia)
                            @php
                                // Texto que dice qué parciales faltan: "Falta el bloque 2" o "Faltan los bloques 1 y 3".
                                $faltan = $materia['faltan'];
                                $texto =
                                    count($faltan) === 1
                                        ? 'Falta el bloque ' . $faltan[0]
                                        : 'Faltan los bloques ' .
                                            implode(', ', array_slice($faltan, 0, -1)) .
                                            ' y ' .
                                            end($faltan);
                            @endphp
                            <div class="bol-pendiente">
                                <strong class="bol-clave">{{ $materia['clave'] }}</strong>
                                <span class="bol-nombre">{{ $materia['nombre'] }}</span>
                                <span class="insignia aviso">{{ $texto }}</span>
                            </div>
                        @endforeach
                    </div>

                    <p class="ayuda">Consulta tus calificaciones para ver el avance. Cuando tu docente termine la captura,
                        podrás descargar la boleta aquí.</p>
                @endif
            </div>
        @else
            <p class="ayuda">Vista previa de tu boleta. El PDF que descargas tiene el mismo contenido.</p>

            {{-- Boleta completa: una hoja con los datos del alumno, la calificación final de cada materia y el promedio general. El PDF tiene el mismo contenido. --}}
            <article class="bol-papel">
                <p class="bol-sobretitulo">Final de semestre</p>
                <h2 class="bol-titulo">Boleta de calificaciones</h2>
                <hr class="bol-linea">

                {{-- Datos del alumno y del grupo; la especialidad solo aparece si el grupo la tiene. --}}
                <dl class="bol-datos">
                    <div>
                        <dt>Nombre</dt>
                        <dd>{{ $datos['alumno'] }}</dd>
                    </div>
                    <div>
                        <dt>Periodo</dt>
                        <dd>{{ $datos['periodo'] }}</dd>
                    </div>
                    <div>
                        <dt>Semestre</dt>
                        <dd>{{ $datos['semestre'] }}</dd>
                    </div>
                    <div>
                        <dt>Grupo</dt>
                        <dd>{{ $datos['grupo'] }}</dd>
                    </div>
                    @if ($datos['especialidad'])
                        <div>
                            <dt>Especialidad</dt>
                            <dd>{{ $datos['especialidad'] }}</dd>
                        </div>
                    @endif
                </dl>

                <div class="tabla-contenedor">
                    <table class="bol-tabla">
                        <thead>
                            <tr>
                                <th>Materia</th>
                                <th class="bol-nota">Calificación final</th>
                            </tr>
                        </thead>
                        <tbody>
                            {{-- Una fila por cada materia con su calificación final (en rojo si es menor a 6). --}}
                            @foreach ($datos['filas'] as $fila)
                                <tr>
                                    <td>{{ $fila['materia'] }}</td>
                                    <td
                                        class="bol-nota {{ Calificacion::esAprobatoria($fila['final']) ? '' : 'bol-baja' }}">
                                        {{ Calificacion::formato($fila['final']) }}</td>
                                </tr>
                            @endforeach
                            {{-- Promedio general del semestre (promedio de las finales de todas las materias). --}}
                            <tr class="bol-promedio">
                                <td>Promedio general del semestre</td>
                                <td
                                    class="bol-nota bol-promedio-valor {{ Calificacion::esAprobatoria($datos['promedio_general']) ? '' : 'bol-baja' }}">
                                    {{ Calificacion::formato($datos['promedio_general']) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="bol-pie">La calificación final de cada materia es el promedio de los tres bloques. Las
                    calificaciones menores a 6 se muestran en rojo.</p>
            </article>
        @endif
    </div>
@endsection
