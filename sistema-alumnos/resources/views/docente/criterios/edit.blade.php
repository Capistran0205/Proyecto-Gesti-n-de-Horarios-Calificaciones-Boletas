@extends('layouts.panel')

@section('titulo', 'Definir criterios del bloque')
@section('titulo-exito', 'Criterios guardados')
@section('titulo-errores', 'No se pudieron guardar los criterios')

@section('contenido')
@php
    // Lo que hay guardado en la base, como lista de {nombre, puntaje}
    $guardados = $criterios->map(fn ($c) => ['nombre' => $c->nombre, 'puntaje' => (string) $c->puntaje])->values()->all();

    // Lo que se muestra en el formulario: si hubo errores al guardar, lo que se había escrito; si no, lo guardado (o un renglón vacío si no hay nada)
    $filasForm = old('criterios') !== null
        ? array_values(array_map(fn ($f) => ['nombre' => (string) ($f['nombre'] ?? ''), 'puntaje' => (string) ($f['puntaje'] ?? '')], (array) old('criterios')))
        : $guardados;
    if ($filasForm === []) {
        $filasForm = [['nombre' => '', 'puntaje' => '1']];
    }

    // Errores del servidor por renglón: { posición: { nombre, puntaje } } y el error general del conjunto (suma distinta de 10, bloqueo...)
    $erroresFila = [];
    foreach ($errors->getMessages() as $llave => $mensajes) {
        if (preg_match('/^criterios\.(\d+)\.(nombre|puntaje)$/', $llave, $m)) {
            $erroresFila[(int) $m[1]][$m[2]] = $mensajes[0];
        }
    }
    $errorGeneral = $errors->first('criterios');
    $errorDestinos = $errors->first('destinos');

    $faltanTexto = count($faltantes) === 1 ? 'falta el bloque ' . $faltantes[0] : 'faltan los bloques ' . implode(' y ', $faltantes);
@endphp

@include('docente.criterios._scripts')

{{-- Pantalla "Definir criterios del bloque": arriba la materia, luego las pestañas de los tres bloques y el formulario con todo el conjunto del bloque. --}}
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Docente › <a href="{{ route('docente.calificaciones.index') }}">Calificaciones</a> › <a href="{{ route('docente.calificaciones.criterios.index') }}">Criterios de evaluación</a> › {{ $materia->clave }}</p>
            <h1>Criterios del bloque {{ $bloque }}</h1>
            <p class="encabezado-subtitulo">Define en qué se evalúa este bloque y cuántos puntos vale cada cosa. Deben sumar exactamente 10.</p>
        </div>
        <x-boton-regresar :ruta="route('docente.calificaciones.criterios.index')" texto="Volver a criterios" />
    </div>

    <dl class="hor-resumen hor-bloque-resumen">
        <div><dt>Materia</dt><dd>{{ $materia->clave }} · {{ $materia->nombre }}</dd></div>
        <div><dt>Aplica a</dt><dd>{{ $grupos ? implode(', ', $grupos) : 'Grupo de opción' }}</dd></div>
        <div><dt>Periodo</dt><dd>{{ $periodo->rango_corto }}</dd></div>
        <div><dt>Captura de calificaciones</dt>
            <dd>
                @if ($habilitada)
                    <span class="insignia activo">Habilitada</span>
                @else
                    <span class="insignia aviso">Deshabilitada: {{ $faltanTexto }}</span>
                @endif
            </dd>
        </div>
    </dl>

    <div class="hor-tarjeta">
        {{-- Pestañas de los tres bloques: muestran si ya están definidos (con su suma) y si tienen candado. --}}
        <nav class="cal-pestanas" aria-label="Bloques">
            @foreach ($estado as $numero => $datos)
                <a href="{{ route('docente.calificaciones.criterios.edit', [$materia, $numero]) }}"
                   class="cal-pestana {{ $numero === $bloque ? 'activa' : '' }}"
                   @if ($numero === $bloque) aria-current="page" @endif>
                    <strong>Bloque {{ $numero }}@if ($datos['bloqueado']) <span aria-hidden="true">🔒</span>@endif</strong>
                    <small>{{ $datos['definido'] ? "Definidos · {$datos['suma']} / 10" : 'Sin criterios' }}</small>
                </a>
            @endforeach
        </nav>

        @if ($errorGeneral)
            <div class="aviso error" role="alert" style="margin-top: 1rem">{{ $errorGeneral }}</div>
        @endif

        {{-- Copiar del bloque 1 a los otros dos: la ventana pide elegir destinos y confirmar el reemplazo si ya tienen criterios. --}}
        <div class="cri-barra" x-data="{ abierto: {{ $errorDestinos ? 'true' : 'false' }}, destinos: [], conCriterios: @js($conCriterios), get reemplaza() { return this.destinos.some((d) => this.conCriterios.includes(Number(d))); } }">
            @if ($estado[1]['definido'])
                <button type="button" class="btn btn-borde" @click="abierto = true">Copiar del bloque 1…</button>
            @else
                <button type="button" class="btn btn-borde" disabled title="Primero define el bloque 1">Copiar del bloque 1…</button>
            @endif

            <div x-show="abierto" x-cloak class="modal-fondo" role="dialog" aria-modal="true" @keydown.escape.window="abierto = false">
                <div class="modal modal-ancho" @click.outside="abierto = false">
                    <h2>Copiar criterios del bloque 1</h2>
                    <p>Elige a qué bloques copiar los {{ $estado[1]['criterios']->count() }} criterios del bloque 1 (suman 10). Después podrás editarlos mientras el bloque no tenga calificaciones.</p>
                    @if ($errorDestinos)
                        <div class="aviso error" role="alert">{{ $errorDestinos }}</div>
                    @endif
                    <form method="POST" action="{{ route('docente.calificaciones.criterios.copiar', $materia) }}">
                        @csrf
                        @foreach ([2, 3] as $destino)
                            <label class="cri-destino {{ $estado[$destino]['bloqueado'] ? 'deshabilitado' : '' }}">
                                <input type="checkbox" name="destinos[]" value="{{ $destino }}" x-model="destinos" @disabled($estado[$destino]['bloqueado'])>
                                <span>
                                    <strong>Bloque {{ $destino }}</strong>
                                    <small>
                                        @if ($estado[$destino]['bloqueado'])
                                            🔒 Bloqueado: ya tiene calificaciones, no se puede sobrescribir
                                        @elseif ($estado[$destino]['criterios']->isNotEmpty())
                                            Ya tiene criterios; se reemplazarán
                                        @else
                                            Sin criterios
                                        @endif
                                    </small>
                                </span>
                            </label>
                        @endforeach
                        <input type="hidden" name="reemplazar" :value="reemplaza ? 1 : 0">
                        <div class="aviso advertencia" x-show="reemplaza" x-cloak>Los criterios que ya tienen los bloques marcados se reemplazarán por los del bloque 1.</div>
                        <div class="modal-acciones">
                            <button type="button" class="btn btn-borde" @click="abierto = false">Cancelar</button>
                            <button type="submit" class="btn btn-primario" :disabled="destinos.length === 0" x-text="reemplaza ? 'Reemplazar y copiar' : 'Copiar'">Copiar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @if ($bloqueado)
            {{-- Bloque con calificaciones: solo lectura. --}}
            <div class="aviso informativo" role="status" style="margin-top: 1rem">
                <strong>🔒 Criterios bloqueados</strong>
                Este bloque ya tiene calificaciones capturadas, así que sus criterios no se pueden modificar ni borrar. Los otros bloques siguen editables.
            </div>
            <div class="tabla-contenedor cal-contenedor">
                <table class="tabla">
                    <thead><tr><th>Criterio</th><th>Puntaje</th></tr></thead>
                    <tbody>
                        @foreach ($criterios as $criterio)
                            <tr><td>{{ $criterio->nombre }}</td><td>{{ $criterio->puntaje }}</td></tr>
                        @endforeach
                        <tr><td><strong>Total</strong></td><td><strong>{{ $criterios->sum('puntaje') }} / 10</strong></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="cal-acciones">
                <a href="{{ route('docente.calificaciones.index') }}" class="btn btn-primario">Ir a la captura</a>
            </div>
        @else
            {{-- Formulario editable: el conjunto completo del bloque. Solo se guarda con total 10 y sin campos con error. --}}
            <form method="POST" action="{{ route('docente.calificaciones.criterios.update', [$materia, $bloque]) }}"
                  x-data="definirCriterios(@js($filasForm), @js((object) $erroresFila), @js($guardados))"
                  @submit="enviando = true" @pageshow.window="enviando = false">
                @csrf
                @method('PUT')

                <div class="cri-filas">
                    <template x-for="(fila, i) in filas" :key="fila.k">
                        <div class="cri-fila">
                            <div class="cri-campo">
                                <label class="cri-etiqueta">Criterio</label>
                                <input type="text" maxlength="60" autocomplete="off" placeholder="Ej. Examen"
                                       :name="'criterios[' + i + '][nombre]'" x-model="fila.nombre" @input="limpiarError(i)"
                                       class="cri-entrada" :class="{ 'cal-error': errorNombre(fila, i) !== '' }">
                                <small class="cri-error" x-show="errorNombre(fila, i) !== ''" x-cloak x-text="errorNombre(fila, i)"></small>
                            </div>
                            <div class="cri-campo cri-campo-puntaje">
                                <label class="cri-etiqueta">Puntaje</label>
                                <div class="cri-puntaje">
                                    <button type="button" class="btn btn-mini" @click="cambiar(fila, -1); limpiarError(i)" aria-label="Restar un punto">−</button>
                                    <input type="text" inputmode="numeric" autocomplete="off" maxlength="3"
                                           :name="'criterios[' + i + '][puntaje]'" x-model="fila.puntaje" @input="filtrarPuntaje(fila, $event); limpiarError(i)"
                                           class="cri-entrada cri-entrada-puntaje" :class="{ 'cal-error': errorPuntaje(fila, i) !== '' }">
                                    <button type="button" class="btn btn-mini" @click="cambiar(fila, 1); limpiarError(i)" aria-label="Sumar un punto">+</button>
                                </div>
                                <small class="cri-error" x-show="errorPuntaje(fila, i) !== ''" x-cloak x-text="errorPuntaje(fila, i)"></small>
                            </div>
                            <button type="button" class="btn btn-mini quitar cri-quitar" @click="quitar(i)">Quitar</button>
                        </div>
                    </template>
                </div>

                <button type="button" class="btn btn-borde" @click="agregar()" :disabled="filas.length >= MAXIMO">+ Agregar criterio</button>
                <small class="ayuda" x-show="filas.length >= MAXIMO" x-cloak>Máximo {{ \App\Services\CriteriosEvaluacionService::MAXIMO_CRITERIOS }} criterios por bloque.</small>

                {{-- Total en vivo: verde = 10, ámbar = faltan puntos, rojo = se pasa. --}}
                <div class="cri-total" :class="estadoTotal" role="status" aria-live="polite">
                    <strong>Total: <span x-text="total"></span> / 10</strong>
                    <span x-text="mensajeTotal"></span>
                </div>

                <div class="cal-acciones">
                    <button type="submit" class="btn btn-primario" :disabled="!puedeGuardar">Guardar criterios</button>
                    <button type="button" class="btn btn-borde" @click="descartar()" x-show="hayCambios" x-cloak>Descartar cambios</button>
                    <span class="cal-cambios" x-show="hayCambios && !enviando" x-cloak>Tienes cambios sin guardar. Si sales de la página, se perderán.</span>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection
