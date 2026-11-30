@extends('layouts.panel')

@section('titulo', 'Boleta del semestre')

@section('contenido')
@php
    use App\Support\Calificacion;

    $disponible = $datos && $datos['disponible'];
@endphp
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Alumno › Boleta del semestre</p>
            <h1>Boleta del semestre</h1>
            <p class="encabezado-subtitulo">{{ $periodo ? "Periodo vigente: {$periodo->rango_corto}" : 'No hay un periodo escolar registrado.' }}</p>
        </div>
        <div class="pagina-acciones">
            <a href="{{ route('alumno.calificaciones.index') }}" class="btn btn-borde">Ver mis calificaciones</a>
            @if ($disponible)
                <a href="{{ route('alumno.boleta.descargar') }}" class="btn btn-primario">Descargar PDF</a>
            @endif
            <x-boton-regresar />
        </div>
    </div>

    @if (! $periodo)
        <div class="nota-vacia">No hay un periodo escolar registrado.</div>
    @elseif (! $grupo)
        <div class="nota-vacia">Aún no tienes grupo asignado.</div>
    @elseif ($datos['filas'] === [])
        <div class="nota-vacia">Tu grupo aún no tiene materias.</div>
    @elseif (! $disponible)
        <div class="hor-tarjeta">
            <div class="aviso advertencia" role="status">
                <strong>Tu boleta todavía no se puede generar</strong>
            </div>
            <p>La boleta está disponible cuando todas las materias de tu grupo tienen los tres bloques capturados. Estas materias aún tienen calificaciones pendientes:</p>

            <div class="bol-pendientes">
                @foreach ($datos['incompletas'] as $materia)
                    @php
                        $faltan = $materia['faltan'];
                        $texto = count($faltan) === 1
                            ? 'Falta el bloque ' . $faltan[0]
                            : 'Faltan los bloques ' . implode(', ', array_slice($faltan, 0, -1)) . ' y ' . end($faltan);
                    @endphp
                    <div class="bol-pendiente">
                        <strong class="bol-clave">{{ $materia['clave'] }}</strong>
                        <span class="bol-nombre">{{ $materia['nombre'] }}</span>
                        <span class="insignia aviso">{{ $texto }}</span>
                    </div>
                @endforeach
            </div>

            <p class="ayuda">Consulta tus calificaciones para ver el avance. Cuando tu docente termine la captura, podrás descargar la boleta aquí.</p>
        </div>
    @else
        <p class="ayuda">Vista previa de tu boleta. El PDF que descargas tiene el mismo contenido.</p>

        <article class="bol-papel">
            <p class="bol-sobretitulo">Final de semestre</p>
            <h2 class="bol-titulo">Boleta de calificaciones</h2>
            <hr class="bol-linea">

            <dl class="bol-datos">
                <div><dt>Nombre</dt><dd>{{ $datos['alumno'] }}</dd></div>
                <div><dt>Periodo</dt><dd>{{ $datos['periodo'] }}</dd></div>
                <div><dt>Semestre</dt><dd>{{ $datos['semestre'] }}</dd></div>
                <div><dt>Grupo</dt><dd>{{ $datos['grupo'] }}</dd></div>
                @if ($datos['especialidad'])
                    <div><dt>Especialidad</dt><dd>{{ $datos['especialidad'] }}</dd></div>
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
                        @foreach ($datos['filas'] as $fila)
                            <tr>
                                <td>{{ $fila['materia'] }}</td>
                                <td class="bol-nota {{ Calificacion::esAprobatoria($fila['final']) ? '' : 'bol-baja' }}">{{ Calificacion::formato($fila['final']) }}</td>
                            </tr>
                        @endforeach
                        <tr class="bol-promedio">
                            <td>Promedio general del semestre</td>
                            <td class="bol-nota bol-promedio-valor {{ Calificacion::esAprobatoria($datos['promedio_general']) ? '' : 'bol-baja' }}">{{ Calificacion::formato($datos['promedio_general']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p class="bol-pie">La calificación final de cada materia es el promedio de los tres bloques. Las calificaciones menores a 6 se muestran en rojo.</p>
        </article>
    @endif
</div>
@endsection
