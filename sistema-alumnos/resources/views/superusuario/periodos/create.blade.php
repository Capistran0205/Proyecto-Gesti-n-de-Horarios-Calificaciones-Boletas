@extends('layouts.panel')

@section('titulo', 'Registrar periodo')
{{-- Título de la ventana emergente cuando falla el guardado por un problema general --}}
@section('titulo-errores', 'No se pudo guardar el periodo')
{{-- Los errores de cada campo se muestran dentro de la pantalla, debajo del campo; la ventana emergente queda para las fallas generales --}}
@section('errores-en-linea', '1')

@section('contenido')
    {{-- Lógica de los campos: dice cómo quedaría el periodo con las fechas escritas --}}
    @include('superusuario.periodos._scripts')

    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.superusuario') }}">Panel SuperUsuario</a> › <a
                        href="{{ route('superusuario.periodos.index') }}">Periodos</a> › Registrar periodo</p>
                <h1>Registrar periodo</h1>
                <p class="encabezado-subtitulo">Un periodo es un semestre. Registra su nombre y las fechas en que empieza y
                    termina.</p>
            </div>
        </div>

        {{-- Formulario de alta. Se manda a la ruta de guardado; el botón se desactiva al enviar para no registrar el periodo dos veces --}}
        <form method="POST" action="{{ route('superusuario.periodos.store') }}" class="formulario-tarjeta periodo-formulario"
            novalidate x-data="periodoFormulario(@js([
    'modo' => 'crear',
    'hoy' => $hoy,
    'hayVigente' => $hayVigente,
    'inicial' => [
        'nombre' => (string) old('nombre', ''),
        'inicio' => (string) old('fecha_inicio', ''),
        'fin' => (string) old('fecha_fin', ''),
    ],
]))" @submit="alEnviar($event)" @pageshow.window="enviando = false">
            @csrf

            @include('superusuario.periodos._form')

            {{-- Vista previa: cuando las dos fechas son válidas, dice cómo quedaría el periodo (próximo, vigente o concluido) y qué significa --}}
            <template x-if="estado">
                <div class="periodo-vista-previa">
                    <p><strong>Con estas fechas, el periodo quedaría como</strong> <span class="insignia"
                            :class="estadoClase" x-text="estadoTexto"></span></p>
                    <p x-text="vistaPrevia"></p>
                </div>
            </template>

            <div class="formulario-acciones">
                <a href="{{ route('superusuario.periodos.index') }}" class="btn btn-borde">Cancelar</a>
                <button type="submit" class="btn btn-primario" :disabled="enviando">Guardar periodo</button>
            </div>
        </form>

        {{-- Ventana "Periodo registrado": aparece después de guardar. No se puede cerrar con Esc ni al pulsar fuera: la única salida es volver al listado --}}
        @if (session('periodo_registrado'))
            @php $registrado = session('periodo_registrado'); @endphp
            <div class="modal-fondo" role="dialog" aria-modal="true" aria-labelledby="titulo-registrado">
                <div class="modal">
                    <div class="modal-cabecera">
                        <span class="modal-icono exito">✓</span>
                        <h2 id="titulo-registrado">Periodo registrado</h2>
                    </div>
                    <p>«{{ $registrado['nombre'] }}» ({{ $registrado['rango'] }}) quedó registrado como
                        {{ $registrado['estado'] }}.</p>
                    <div class="modal-acciones">
                        <a href="{{ route('superusuario.periodos.index') }}" class="btn btn-primario" autofocus>Volver al
                            listado</a>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
