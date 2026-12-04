@extends('layouts.panel')

@section('titulo', 'Registrar aula')
{{-- Título de la ventana emergente cuando falla el guardado por un problema general --}}
@section('titulo-errores', 'No se pudo guardar el aula')
{{-- Los errores de cada campo se muestran dentro de la pantalla, debajo del campo; la ventana emergente queda para las fallas generales --}}
@section('errores-en-linea', '1')

@section('contenido')
    {{-- Lógica de los campos: evita mandar el formulario dos veces --}}
    @include('superusuario.aulas._scripts')

    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.superusuario') }}">Panel SuperUsuario</a> › <a
                        href="{{ route('superusuario.aulas.index') }}">Aulas</a> › Registrar aula</p>
                <h1>Registrar aula</h1>
                <p class="encabezado-subtitulo">Registra el edificio, la descripción y el tipo del aula.</p>
            </div>
        </div>

        {{-- Formulario de alta. Se manda a la ruta de guardado; el botón se desactiva al enviar para no registrar el aula dos veces --}}
        <form method="POST" action="{{ route('superusuario.aulas.store') }}" class="formulario-tarjeta periodo-formulario"
            novalidate x-data="aulaFormulario(@js([
    'modo' => 'crear',
    'inicial' => [
        'edificio' => (string) old('edificio', ''),
        'descripcion' => (string) old('descripcion', ''),
        'tipo' => (string) old('tipo', '1'),
    ],
]))" @submit="alEnviar($event)" @pageshow.window="enviando = false">
            @csrf

            @include('superusuario.aulas._form')

            <div class="formulario-acciones">
                <a href="{{ route('superusuario.aulas.index') }}" class="btn btn-borde">Cancelar</a>
                <button type="submit" class="btn btn-primario" :disabled="enviando">Guardar aula</button>
            </div>
        </form>

        {{-- Ventana "Aula registrada": aparece después de guardar. No se puede cerrar con Esc ni al pulsar fuera: la única salida es volver al listado --}}
        @if (session('aula_registrada'))
            @php $registrada = session('aula_registrada'); @endphp
            <div class="modal-fondo" role="dialog" aria-modal="true" aria-labelledby="titulo-registrada">
                <div class="modal">
                    <div class="modal-cabecera">
                        <span class="modal-icono exito">✓</span>
                        <h2 id="titulo-registrada">Aula registrada</h2>
                    </div>
                    <p>El aula «{{ $registrada['descripcion'] }}» ({{ $registrada['edificio'] }}, {{ $registrada['tipo'] }})
                        ya se puede asignar a los horarios.</p>
                    <div class="modal-acciones">
                        <a href="{{ route('superusuario.aulas.index') }}" class="btn btn-primario" autofocus>Volver al
                            listado</a>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
