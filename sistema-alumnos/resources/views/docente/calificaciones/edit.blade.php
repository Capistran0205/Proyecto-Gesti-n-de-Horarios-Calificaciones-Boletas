@extends('layouts.panel')

@section('titulo', 'Captura de calificaciones')
{{-- Los errores de cada alumno se muestran en su fila; la ventana emergente genérica queda solo para los demás avisos (por ejemplo, un fallo al guardar). --}}
@section('errores-en-linea', '1')

@section('contenido')
@php
    // Captura de un grupo ($grupo) o de un grupo de opción de CA/FL ($oferta, sin grupo): la matriz es la misma.
    $esOferta = $oferta !== null;
    $nombreGrupo = $esOferta ? 'Grupo de opción' . ($materia->opcion ? ' · ' . $materia->opcion->nombre : '') : $grupo->nombre_grupo;
    $rutaBloque = fn ($n) => $esOferta
        ? route('docente.calificaciones.oferta.edit', [$oferta, $n])
        : route('docente.calificaciones.edit', [$grupo, $materia, $n]);
    $gruposDeAlumnos = collect($alumnos)->pluck('grupo')->filter()->unique()->sort()->implode(', ');

    // Criterios del bloque para la lógica de la pantalla: [{id, nombre, max}]
    $criteriosJs = $criterios->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre, 'max' => $c->puntaje])->values()->all();

    // Lo guardado, lo que se muestra en cada campo (si hubo error, lo que se había escrito) y los errores de cada alumno
    $inicial = [];
    $valores = [];
    $erroresPorId = [];
    foreach ($alumnos as $alumno) {
        foreach ($criterios as $criterio) {
            $guardado = (string) ($alumno['puntos'][$criterio->id] ?? '');
            $inicial[$alumno['id']][$criterio->id] = $guardado;
            $valores[$alumno['id']][$criterio->id] = (string) old("puntos.{$alumno['id']}.{$criterio->id}", $guardado);
        }
        if ($errors->has("calificaciones.{$alumno['id']}")) {
            $erroresPorId[$alumno['id']] = $errors->first("calificaciones.{$alumno['id']}");
        }
    }
    $filasConError = count($erroresPorId);
    $erroresGenerales = array_merge($errors->get('calificaciones'), $errors->get('puntos'));
@endphp

@if ($habilitada)
    @include('docente.calificaciones._scripts')
@endif

<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">
                Panel Docente › <a href="{{ route('docente.calificaciones.index') }}">Calificaciones</a> › {{ $nombreGrupo }} · {{ $materia->nombre }}
            </p>
            <h1>Captura de calificaciones</h1>
            <p class="encabezado-subtitulo">Escribe los puntos de cada alumno en cada criterio; la calificación del bloque es la suma.</p>
        </div>
        <x-boton-regresar :ruta="route('docente.calificaciones.index')" texto="Volver a mis grupos" />
    </div>

    <dl class="hor-resumen hor-bloque-resumen">
        <div><dt>Grupo</dt><dd>{{ $nombreGrupo }}</dd></div>
        <div><dt>Materia</dt><dd>{{ $materia->clave }} · {{ $materia->nombre }}</dd></div>
        <div><dt>Alumnos inscritos</dt><dd>{{ count($alumnos) }}</dd></div>
        @if ($esOferta)
            <div><dt>Alumnos de los grupos</dt><dd>{{ $gruposDeAlumnos ?: '—' }}</dd></div>
        @endif
        <div><dt>Periodo</dt><dd>{{ $periodo->rango_corto }}</dd></div>
    </dl>

    <div class="hor-tarjeta">
        @if (! $habilitada)
            {{-- Captura no disponible: faltan criterios en algún bloque (decisión del PO: sin los tres bloques no se califica ninguno). --}}
            <div class="aviso advertencia" role="status">
                <strong>La captura no está disponible todavía</strong>
                Para calificar {{ $materia->clave }} debes definir los criterios de los tres bloques (cada uno debe sumar 10).
                Falta{{ count($faltantes) === 1 ? '' : 'n' }} el bloque {{ implode(' y ', $faltantes) }}.
            </div>
            <div class="cri-estado-bloques">
                @foreach ($bloques as $numero => $datos)
                    <a href="{{ route('docente.calificaciones.criterios.edit', [$materia, $numero]) }}" class="cal-chip {{ $datos['definido'] ? 'completo' : 'sin_criterios' }}">
                        <strong>Bloque {{ $numero }}</strong>
                        <span>{{ $datos['definido'] ? 'Con criterios · ' . $datos['criterios']->count() : 'Sin criterios' }}</span>
                    </a>
                @endforeach
            </div>
            <div class="cal-acciones">
                <a href="{{ route('docente.calificaciones.criterios.edit', [$materia, $faltantes[0]]) }}" class="btn btn-primario">Definir los criterios que faltan</a>
            </div>
        @else
            {{-- Pestañas de los tres bloques: "N / M capturadas" y candado si ya tiene calificaciones. --}}
            <nav class="cal-pestanas" aria-label="Bloques">
                @foreach ($bloques as $numero => $avance)
                    <a href="{{ $rutaBloque($numero) }}" class="cal-pestana {{ $numero === $bloque ? 'activa' : '' }}" @if ($numero === $bloque) aria-current="page" @endif>
                        <strong>Bloque {{ $numero }}@if ($avance['bloqueado']) <span aria-hidden="true">🔒</span>@endif</strong>
                        <small>{{ $avance['capturadas'] }} / {{ $avance['total'] }} capturadas</small>
                    </a>
                @endforeach
            </nav>

            {{-- Criterios del bloque; se pueden editar mientras no haya calificaciones. --}}
            <div class="cri-chips">
                <strong>Criterios del bloque {{ $bloque }}:</strong>
                @foreach ($criterios as $criterio)
                    <span class="cri-chip">{{ $criterio->nombre }} · {{ $criterio->puntaje }}</span>
                @endforeach
                @if ($bloqueado)
                    <span class="cri-candado">🔒 Bloqueados</span>
                @else
                    <a href="{{ route('docente.calificaciones.criterios.edit', [$materia, $bloque]) }}">Editar criterios</a>
                @endif
            </div>

            <p class="ayuda">Puntos de 0 al máximo de cada criterio, con un solo decimal (por ejemplo, 4.5). Escribe 0 si el alumno no obtuvo puntos; un alumno sin ningún punto escrito queda sin capturar. Si la suma es menor a 5, se asigna 5. Las menores a 6 se marcan en rojo.</p>

            @if ($filasConError > 0 || count($erroresGenerales) > 0)
                <div class="aviso error" role="alert">
                    @if ($filasConError > 0)
                        <strong>No se guardó. Corrige {{ $filasConError }} {{ $filasConError === 1 ? 'fila marcada' : 'filas marcadas' }} en rojo.</strong>
                    @else
                        <strong>No se guardó.</strong>
                    @endif
                    @foreach ($erroresGenerales as $mensaje)
                        <div>{{ $mensaje }}</div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ $rutaGuardar }}" x-ref="form"
                  x-data="capturaPorCriterio(@js($criteriosJs), @js((object) $inicial), @js((object) $valores), @js((object) $erroresPorId), @js($bloqueado))"
                  @submit="enviando = true" @pageshow.window="enviando = false">
                @csrf
                @method('PUT')

                <div class="tabla-contenedor cal-contenedor">
                    <table class="tabla cal-tabla cal-tabla-criterios">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Matrícula</th>
                                <th>Alumno</th>
                                @if ($esOferta)<th>Grupo</th>@endif
                                @foreach ($criterios as $criterio)
                                    <th class="cal-col-criterio">{{ $criterio->nombre }}<small class="cal-subtexto">máx. {{ $criterio->puntaje }}</small></th>
                                @endforeach
                                <th>Suma</th>
                                <th>Calificación</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($alumnos as $alumno)
                                @php $id = $alumno['id']; @endphp
                                <tr>
                                    <td>{{ $alumno['numero'] }}</td>
                                    <td>{{ $alumno['matricula'] }}</td>
                                    <td><strong>{{ $alumno['nombre'] }}</strong></td>
                                    @if ($esOferta)<td>{{ $alumno['grupo'] ?? '—' }}</td>@endif
                                    @foreach ($criterios as $criterio)
                                        <td>
                                            <input type="text" inputmode="decimal" autocomplete="off" maxlength="6" placeholder="—"
                                                   name="puntos[{{ $id }}][{{ $criterio->id }}]" value="{{ $valores[$id][$criterio->id] }}"
                                                   x-model="valores[{{ $id }}][{{ $criterio->id }}]" @input="limitar({{ $id }}, criterios[{{ $loop->index }}], $event); errores[{{ $id }}] = ''"
                                                   class="cal-entrada" :class="{ 'cal-error': celdaInvalida({{ $id }}, criterios[{{ $loop->index }}]) }"
                                                   aria-label="{{ $criterio->nombre }} de {{ $alumno['nombre'] }} (máximo {{ $criterio->puntaje }})">
                                        </td>
                                    @endforeach
                                    <td class="cal-suma" x-text="suma({{ $id }})">—</td>
                                    <td class="cal-final" :class="{ 'cal-bajo-texto': ['piso', 'bajo'].includes(estado({{ $id }})) }" x-text="calificacion({{ $id }})">—</td>
                                    <td>
                                        <span class="insignia baja cal-estado-error" x-show="estado({{ $id }}) === 'error'" x-cloak x-text="'Error: ' + mensaje({{ $id }})"></span>
                                        <span class="insignia neutra" x-show="estado({{ $id }}) === 'vacio'" x-cloak>Sin capturar</span>
                                        <span class="insignia aviso" x-show="estado({{ $id }}) === 'piso'" x-cloak>Suma menor a 5: se asignará 5</span>
                                        <span class="insignia baja" x-show="estado({{ $id }}) === 'bajo'" x-cloak>No aprobatoria</span>
                                        <span class="insignia activo" x-show="estado({{ $id }}) === 'ok'" x-cloak>Aprobatoria</span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ 6 + count($criteriosJs) + ($esOferta ? 1 : 0) }}" class="vacio">Todavía no hay alumnos inscritos para capturar.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <p class="cal-resumen">
                    <span><strong>Capturadas:</strong> <span x-text="capturadas">0</span> de {{ count($alumnos) }}</span>
                    <span><strong>No aprobatorias (menores a 6):</strong> <span x-text="noAprobatorias">0</span></span>
                    <span><strong>Con 5 asignado:</strong> <span x-text="conPiso">0</span></span>
                </p>

                <div class="cal-acciones">
                    <button type="button" class="btn btn-primario" @click="intentarGuardar($refs.form)"
                            :disabled="enviando || hayErrores || {{ count($alumnos) === 0 ? 'true' : 'false' }}">Guardar calificaciones</button>
                    <span class="cal-cambios" x-show="hayCambios && !enviando" x-cloak>Tienes cambios sin guardar. Si sales de la página, se perderán.</span>
                </div>

                {{-- Aviso antes de la primera calificación del bloque: sus criterios quedarán bloqueados. --}}
                <div x-show="confirmando" x-cloak class="modal-fondo" role="dialog" aria-modal="true" @keydown.escape.window="confirmando = false">
                    <div class="modal modal-ancho" @click.outside="confirmando = false">
                        <h2>Se bloquearán los criterios del bloque {{ $bloque }}</h2>
                        <p>Al guardar la primera calificación de este bloque, sus criterios ya no se podrán modificar ni borrar (ni el nombre). Los otros bloques seguirán editables.</p>
                        <div class="modal-acciones">
                            <button type="button" class="btn btn-borde" @click="confirmando = false">Cancelar</button>
                            <button type="submit" class="btn btn-primario" :disabled="enviando">Guardar y bloquear criterios</button>
                        </div>
                    </div>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection
