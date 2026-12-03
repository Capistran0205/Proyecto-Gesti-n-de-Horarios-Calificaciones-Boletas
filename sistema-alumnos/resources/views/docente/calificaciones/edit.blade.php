@extends('layouts.panel')

@section('titulo', 'Captura de calificaciones')
{{-- Los errores de cada calificación se muestran en su fila de la tabla; la ventana emergente genérica queda solo para los demás avisos (por ejemplo, un fallo al guardar). --}}
@section('errores-en-linea', '1')

@section('contenido')
@php
    // Se preparan los datos de la pantalla: el nombre del grupo, lo que está guardado, lo que se muestra en cada campo y los errores de cada alumno
    // (la llave de las tres listas es el número del alumno).
    $nombreGrupo = $grupo->nombre_grupo;
    $inicial = [];
    $valores = [];
    $erroresPorId = [];

    foreach ($alumnos as $alumno) {
        $inicial[$alumno['id']] = $alumno['valor'];
        // Si hubo un error al guardar, se conserva lo que el docente había escrito; si no, se muestra la calificación guardada.
        $valores[$alumno['id']] = (string) old("calificaciones.{$alumno['id']}", $alumno['valor']);

        // Si ese alumno tiene un error, se guarda su aviso para mostrarlo en su fila.
        if ($errors->has("calificaciones.{$alumno['id']}")) {
            $erroresPorId[$alumno['id']] = $errors->first("calificaciones.{$alumno['id']}");
        }
    }

    // Cuántas filas tienen error y los errores generales (los que no son de una fila, por ejemplo, un alumno que no es del grupo).
    $filasConError = count($erroresPorId);
    $erroresGenerales = $errors->get('calificaciones');
@endphp

{{-- Lógica de la captura: revisa lo escrito al instante, lleva los contadores y avisa si hay cambios sin guardar. --}}
@include('docente.calificaciones._scripts')

{{-- Pantalla de captura de un parcial: arriba el grupo y la materia, luego las pestañas de los tres parciales y la tabla donde se escriben las calificaciones. --}}
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">
                Panel Docente › <a href="{{ route('docente.calificaciones.index') }}">Calificaciones</a> › {{ $nombreGrupo }} · {{ $materia->nombre }}
            </p>
            <h1>Captura de calificaciones</h1>
            <p class="encabezado-subtitulo">Captura el resultado final de cada alumno en el bloque; el sistema no calcula evidencias ni examen.</p>
        </div>
        {{-- Botón para volver a la lista de grupos y materias. --}}
        <x-boton-regresar :ruta="route('docente.calificaciones.index')" texto="Volver a mis grupos" />
    </div>

    {{-- Resumen: grupo, materia, número de alumnos inscritos y periodo. --}}
    <dl class="hor-resumen hor-bloque-resumen">
        <div><dt>Grupo</dt><dd>{{ $nombreGrupo }}</dd></div>
        <div><dt>Materia</dt><dd>{{ $materia->clave }} · {{ $materia->nombre }}</dd></div>
        <div><dt>Alumnos inscritos</dt><dd>{{ count($alumnos) }}</dd></div>
        <div><dt>Periodo</dt><dd>{{ $periodo->rango_corto }}</dd></div>
    </dl>

    <div class="hor-tarjeta">
        {{-- Pestañas de los tres parciales: cada una muestra cuántos alumnos ya tienen calificación en ese parcial, y la del parcial abierto se ve resaltada. --}}
        {{-- Si hay cambios sin guardar, el navegador avisa antes de cambiar de pestaña. --}}
        <nav class="cal-pestanas" aria-label="Bloques">
            @foreach ($bloques as $numero => $avance)
                <a href="{{ route('docente.calificaciones.edit', [$grupo, $materia, $numero]) }}"
                   class="cal-pestana {{ $numero === $bloque ? 'activa' : '' }}"
                   @if ($numero === $bloque) aria-current="page" @endif>
                    <strong>Bloque {{ $numero }}</strong>
                    <small>{{ $avance['capturadas'] }} / {{ $avance['total'] }} capturadas</small>
                </a>
            @endforeach
        </nav>

        <p class="ayuda">Escala de 5 a 10 con un solo decimal (por ejemplo, 8.1). Deja el campo vacío si aún no tienes la calificación. Las menores a 6 se marcan en rojo.</p>

        {{-- Aviso en rojo cuando no se pudo guardar: dice cuántas calificaciones hay que corregir (están marcadas en su fila) y muestra los errores generales, si los hay. --}}
        @if ($filasConError > 0 || count($erroresGenerales) > 0)
            <div class="aviso error" role="alert">
                @if ($filasConError > 0)
                    <strong>No se guardó. Corrige {{ $filasConError }} {{ $filasConError === 1 ? 'calificación marcada' : 'calificaciones marcadas' }} en rojo.</strong>
                @else
                    <strong>No se guardó.</strong>
                @endif
                @foreach ($erroresGenerales as $mensaje)
                    <div>{{ $mensaje }}</div>
                @endforeach
            </div>
        @endif

        {{-- Formulario de captura. Se manda con el código de seguridad de Laravel y como actualización del parcial abierto. --}}
        {{-- Las tres listas (lo guardado, lo que está en pantalla y los errores) pasan a la lógica de _scripts, que revisa lo escrito al instante. --}}
        {{-- Al enviar se desactiva el botón; si se regresa a la página con el botón atrás del navegador, se vuelve a activar. --}}
        <form method="POST" action="{{ route('docente.calificaciones.update', [$grupo, $materia, $bloque]) }}"
              x-data="capturaCalificaciones(@js((object) $inicial), @js((object) $valores), @js((object) $erroresPorId))"
              @submit="enviando = true" @pageshow.window="enviando = false">
            @csrf
            @method('PUT')

            {{-- Tabla de alumnos: número, matrícula, nombre, campo de la calificación y su estado. --}}
            <div class="tabla-contenedor cal-contenedor">
                <table class="tabla cal-tabla">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Matrícula</th>
                            <th>Alumno</th>
                            <th>Calificación</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Una fila por cada alumno inscrito en el grupo. --}}
                        @forelse ($alumnos as $alumno)
                            @php $id = $alumno['id']; @endphp
                            <tr>
                                <td>{{ $alumno['numero'] }}</td>
                                <td>{{ $alumno['matricula'] }}</td>
                                <td><strong>{{ $alumno['nombre'] }}</strong></td>
                                <td>
                                    {{-- Campo de la calificación: se escribe con punto decimal (máximo 6 caracteres). Mientras se escribe, se marca si hay un error o si es menor a 6, --}}
                                    {{-- y al escribir desaparece el error que había mandado el servidor. --}}
                                    <input type="text" inputmode="decimal" autocomplete="off" maxlength="6" placeholder="—"
                                           name="calificaciones[{{ $id }}]" value="{{ $valores[$id] }}"
                                           x-model="valores[{{ $id }}]" @input="errores[{{ $id }}] = ''"
                                           class="cal-entrada" :class="{ 'cal-error': estado({{ $id }}) === 'error', 'cal-bajo': estado({{ $id }}) === 'bajo' }"
                                           aria-label="Calificación de {{ $alumno['nombre'] }}">
                                </td>
                                <td>
                                    {{-- Etiqueta de estado de la fila: solo se ve una, según lo escrito (error con su aviso, sin capturar, no aprobatoria o aprobatoria). --}}
                                    <span class="insignia baja cal-estado-error" x-show="estado({{ $id }}) === 'error'" x-cloak x-text="'Error: ' + mensaje({{ $id }})"></span>
                                    <span class="insignia neutra" x-show="estado({{ $id }}) === 'vacio'" x-cloak>Sin capturar</span>
                                    <span class="insignia baja" x-show="estado({{ $id }}) === 'bajo'" x-cloak>No aprobatoria</span>
                                    <span class="insignia activo" x-show="estado({{ $id }}) === 'ok'" x-cloak>Aprobatoria</span>
                                </td>
                            </tr>
                        {{-- Si el grupo todavía no tiene alumnos inscritos. --}}
                        @empty
                            <tr><td colspan="5" class="vacio">Este grupo todavía no tiene alumnos inscritos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Resumen que se actualiza solo: cuántas calificaciones hay escritas y cuántas son menores a 6. --}}
            <p class="cal-resumen">
                <span><strong>Capturadas:</strong> <span x-text="capturadas">0</span> de {{ count($alumnos) }}</span>
                <span><strong>No aprobatorias (menores a 6):</strong> <span x-text="noAprobatorias">0</span></span>
            </p>

            {{-- Botón de guardar (se desactiva mientras se envía o si el grupo no tiene alumnos) y aviso de que hay cambios sin guardar. --}}
            <div class="cal-acciones">
                <button type="submit" class="btn btn-primario" :disabled="enviando || {{ count($alumnos) === 0 ? 'true' : 'false' }}">Guardar calificaciones</button>
                <span class="cal-cambios" x-show="hayCambios && !enviando" x-cloak>Tienes cambios sin guardar. Si sales de la página, se perderán.</span>
            </div>
        </form>
    </div>
</div>
@endsection
