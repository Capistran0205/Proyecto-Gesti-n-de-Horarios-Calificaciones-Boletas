@extends('layouts.panel')

@section('titulo', 'Editar aula')
{{-- Título de la ventana emergente cuando falla el guardado por un problema general --}}
@section('titulo-errores', 'No se pudo guardar el aula')
{{-- Los errores de cada campo se muestran dentro de la pantalla, debajo del campo; la ventana emergente queda para las fallas generales --}}
@section('errores-en-linea', '1')

@section('contenido')
    @php
        // Texto de "cuántas clases usan el aula" (llega $clases del controlador)
        $usoTexto =
            $clases === 0
                ? 'Sin clases en los horarios'
                : $clases . ($clases === 1 ? ' clase en los horarios' : ' clases en los horarios');
    @endphp

    {{-- Lógica de los campos: detecta los cambios y arma la ventana de confirmación --}}
    @include('superusuario.aulas._scripts')

    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.superusuario') }}">Panel SuperUsuario</a> › <a
                        href="{{ route('superusuario.aulas.index') }}">Aulas</a> › Editar aula</p>
                <h1>Editar aula</h1>
                <p class="encabezado-subtitulo">«{{ $salon->descripcion }}» · {{ $salon->edificio }} ·
                    {{ $salon->tipo_corto }}</p>
            </div>
        </div>

        {{-- Advertencia: solo si el aula ya está en clases de los horarios --}}
        @if ($clases > 0)
            <div class="aviso advertencia aviso-con-icono" role="status">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
                    <line x1="12" y1="9" x2="12" y2="13" />
                    <line x1="12" y1="17" x2="12.01" y2="17" />
                </svg>
                <div>
                    <strong>Esta aula ya está en {{ $clases }} {{ $clases === 1 ? 'clase' : 'clases' }} de los
                        horarios</strong>
                    Si cambias el edificio o la descripción, los horarios la mostrarán con el nombre nuevo. Si cambias el
                    tipo, las clases que ya la usan no se mueven de aula.
                </div>
            </div>
        @endif

        {{-- Formulario de edición. Se manda como actualización. "Guardar cambios" solo se activa cuando algo cambió y, si el aula ya tiene clases, al pulsarlo abre la ventana de confirmación --}}
        <form method="POST" action="{{ route('superusuario.aulas.update', $salon) }}"
            class="formulario-tarjeta periodo-formulario" novalidate x-data="aulaFormulario(@js([
    'modo' => 'editar',
    'clases' => $clases,
    'original' => [
        'edificio' => $salon->edificio,
        'descripcion' => $salon->descripcion,
        'tipo' => (string) $salon->tipo,
    ],
    'inicial' => [
        'edificio' => (string) old('edificio', $salon->edificio),
        'descripcion' => (string) old('descripcion', $salon->descripcion),
        'tipo' => (string) old('tipo', $salon->tipo),
    ],
]))" @submit="alEnviar($event)"
            @pageshow.window="enviando = false; confirmado = false; confirmando = false"
            @keydown.escape.window="confirmando = false">
            @csrf
            @method('PUT')

            {{-- Cuántas clases de horario usan el aula --}}
            <div class="periodo-estado">
                <strong>Uso actual</strong>
                <span class="tenue">{{ $usoTexto }}</span>
            </div>

            @include('superusuario.aulas._form')

            <div class="formulario-acciones">
                <a href="{{ route('superusuario.aulas.index') }}" class="btn btn-borde">Cancelar</a>
                <button type="submit" class="btn btn-primario" :disabled="!hayCambios || enviando">Guardar cambios</button>
                <span class="ayuda" x-show="!hayCambios" x-cloak style="margin: 0">Cambia algún dato para poder
                    guardar.</span>
            </div>

            {{-- Ventana de confirmación (solo si el aula ya tiene clases): resume lo que cambia y qué pasa con las clases. "Sí, guardar los cambios" envía el formulario --}}
            <div class="modal-fondo" x-show="confirmando" x-cloak role="dialog" aria-modal="true"
                aria-labelledby="titulo-confirmar">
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
                        <button type="submit" class="btn btn-primario" @click="confirmado = true"
                            :disabled="enviando">Sí, guardar los cambios</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection
