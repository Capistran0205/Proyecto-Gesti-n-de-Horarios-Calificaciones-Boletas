@extends('layouts.panel')

@section('titulo', 'Editar periodo')
{{-- Título de la ventana emergente cuando falla el guardado por un problema general --}}
@section('titulo-errores', 'No se pudo guardar el periodo')
{{-- Los errores de cada campo se muestran dentro de la pantalla, debajo del campo; la ventana emergente queda para las fallas generales --}}
@section('errores-en-linea', '1')

@section('contenido')
@php
    // Cuánta información depende de este periodo (llega del controlador)
    $grupos = $dependencias['grupos'];
    $clases = $dependencias['clases'];
    $calificaciones = $dependencias['calificaciones'];
    $unidad = fn (int $n, string $uno, string $varios) => "{$n} " . ($n === 1 ? $uno : $varios);

    // Advertencia que siempre se muestra al modificar un periodo. Cambia según el estado del periodo y lo que depende de él.
    if ($periodo->estado === \App\Models\PeriodoEscolar::ESTADO_CONCLUIDO) {
        // Periodo que ya terminó: sus grupos conservan su historial, pero cambiar las fechas lo podría volver a poner en curso
        $tituloAviso = 'Este periodo ya concluyó';
        $textoAviso = ($grupos > 0 ? ($grupos === 1 ? 'Su grupo conserva su historial' : "Sus {$grupos} grupos conservan su historial") . ' de horarios y calificaciones. ' : '')
            . 'Cambiar las fechas puede volver a ponerlo como periodo vigente y permitir de nuevo la edición de sus horarios.';
    } elseif ($grupos > 0) {
        // Periodo con grupos (en curso o próximo): cambiar las fechas afecta cuál es el vigente y hasta cuándo se editan los horarios
        $tituloAviso = 'Este periodo ya tiene ' . $unidad($grupos, 'grupo', 'grupos') . ($clases > 0 ? ' con horarios' : '');
        $textoAviso = 'Cambiar sus fechas puede modificar cuál es el periodo vigente (lo que ven docentes y alumnos) y hasta cuándo se pueden editar sus horarios.'
            . ($calificaciones > 0 ? ' Además, tiene ' . $unidad($calificaciones, 'calificación capturada', 'calificaciones capturadas') . '.' : '');
    } else {
        // Periodo sin grupos todavía
        $tituloAviso = 'Este periodo todavía no tiene grupos';
        $textoAviso = 'Cambiar sus fechas puede modificar cuál es el periodo vigente (lo que ven docentes y alumnos).';
    }

    // Color de la etiqueta de estado
    $claseEstado = ['proximo' => 'proximo', 'vigente' => 'activo', 'concluido' => 'neutra'][$periodo->estado];
@endphp

{{-- Lógica de los campos: detecta los cambios y arma la ventana de confirmación --}}
@include('superusuario.periodos._scripts')

<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas"><a href="{{ route('panel.superusuario') }}">Panel SuperUsuario</a> › <a href="{{ route('superusuario.periodos.index') }}">Periodos</a> › Editar periodo</p>
            <h1>Editar periodo</h1>
            <p class="encabezado-subtitulo">«{{ $periodo->nombre }}» · {{ $periodo->rango_texto }}</p>
        </div>
    </div>

    {{-- Advertencia: siempre visible al modificar un periodo, con lo que depende de él --}}
    <div class="aviso advertencia aviso-con-icono" role="status">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        <div>
            <strong>{{ $tituloAviso }}</strong>
            {{ $textoAviso }}
        </div>
    </div>

    {{-- Formulario de edición. Se manda como actualización. "Guardar cambios" solo se activa cuando algo cambió y, al pulsarlo, abre la ventana de confirmación --}}
    <form method="POST" action="{{ route('superusuario.periodos.update', $periodo) }}" class="formulario-tarjeta periodo-formulario" novalidate
          x-data="periodoFormulario(@js([
              'modo' => 'editar',
              'hoy' => $hoy,
              'hayVigente' => true,
              'original' => [
                  'nombre' => $periodo->nombre,
                  'inicio' => $periodo->fecha_inicio->format('Y-m-d'),
                  'fin' => $periodo->fecha_fin->format('Y-m-d'),
                  'estado' => $periodo->estado,
              ],
              'inicial' => [
                  'nombre' => (string) old('nombre', $periodo->nombre),
                  'inicio' => (string) old('fecha_inicio', $periodo->fecha_inicio->format('Y-m-d')),
                  'fin' => (string) old('fecha_fin', $periodo->fecha_fin->format('Y-m-d')),
              ],
          ]))"
          @submit="alEnviar($event)" @pageshow.window="enviando = false; confirmado = false; confirmando = false"
          @keydown.escape.window="confirmando = false">
        @csrf
        @method('PUT')

        {{-- Estado actual del periodo y cuántos grupos tiene --}}
        <div class="periodo-estado">
            <strong>Estado actual</strong>
            <span class="insignia {{ $claseEstado }}">{{ $periodo->estado_texto }}</span>
            <span class="tenue">{{ $grupos === 0 ? 'Sin grupos' : $unidad($grupos, 'grupo', 'grupos') }}</span>
        </div>

        @include('superusuario.periodos._form')

        <div class="formulario-acciones">
            <button type="submit" class="btn btn-primario" :disabled="!hayCambios || enviando">Guardar cambios</button>
            <a href="{{ route('superusuario.periodos.index') }}" class="btn btn-borde">Cancelar</a>
            <span class="ayuda" x-show="!hayCambios" x-cloak style="margin: 0">Cambia el nombre o las fechas para poder guardar.</span>
        </div>

        {{-- Ventana de confirmación: resume lo que cambia y qué pasará con el periodo. "Sí, guardar los cambios" envía el formulario --}}
        <div class="modal-fondo" x-show="confirmando" x-cloak role="dialog" aria-modal="true" aria-labelledby="titulo-confirmar">
            <div class="modal" @click.outside="confirmando = false">
                <h2 id="titulo-confirmar">¿Guardar los cambios?</h2>
                <div class="periodo-cambios">
                    <template x-for="cambio in cambios" :key="cambio">
                        <p x-text="cambio"></p>
                    </template>
                </div>
                <template x-for="linea in consecuencias" :key="linea">
                    <p class="nota-pequena" x-text="linea"></p>
                </template>
                <div class="modal-acciones">
                    <button type="button" class="btn btn-borde" @click="confirmando = false">Seguir editando</button>
                    <button type="submit" class="btn btn-primario" @click="confirmado = true" :disabled="enviando">Sí, guardar los cambios</button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
