@extends('layouts.auth')

@section('titulo', 'Cambiar contraseña')

@section('contenido') {{-- Cambio de contraseña tras primer acceso de un nuevo usuario --}}
    <h1>Crear nueva contraseña</h1>
    {{-- Formulario con método POST para enviar la nueva contraseña y su correspondiente confirmación a la ruta contrasena.actualizar --}}
    <form method="POST" action="{{ route('contrasena.actualizar') }}" novalidate>
        @csrf
        @method('PUT')

        {{-- Validación para muestra de errores. Muestra el usuario en sesión (auth) y el aviso de contraseña temporal tras el primer inicio de sesión --}}
        @if ($errors->any())
            <div class="alerta alerta-error" role="alert">{{ $errors->first() }}</div>
        @else
            <p class="texto">Usuario <strong>{{ auth()->user()->usuario }}</strong></p>
            <p class="texto">Estás usando una contraseña temporal. Crea una nueva para continuar.</p>
        @endif
        {{-- Incluye la vista parcial con los campos de nueva contraseña y su confirmación
             (resources/views/auth/_campos-nueva-contrasena.blade.php) --}}
        @include('auth._campos-nueva-contrasena')

        <button type="submit" class="boton boton-principal">Guardar contraseña</button>
    </form>

    {{-- Formulario independiente para cerrar sesión (no se pueden anidar formularios en HTML). Va por POST con CSRF para evitar cierres de sesión provocados desde enlaces externos --}}
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="boton boton-borde">Cerrar sesión</button>
    </form>
@endsection
