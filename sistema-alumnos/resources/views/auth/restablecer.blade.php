@extends('layouts.auth')

@section('titulo', 'Crear nueva contraseña')

@section('contenido')
    <h1>Crear nueva contraseña</h1>
    {{-- Formulario que envía por POST la nueva contraseña a password.update, junto con el token y el usuario --}}
    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="usuario" value="{{ $usuario }}">
        {{-- Si la validación falló, muestra el error correspondiente. Si no hay errores, muestra el usuario al que se cambiará la contraseña --}}
        @if ($errors->any())
            <div class="alerta alerta-error" role="alert">{{ $errors->first() }}</div>
        @else
            <p class="texto">Usuario <strong>{{ $usuario }}</strong></p>
        @endif
        {{-- Incluye la vista parcial con los campos de nueva contraseña y su confirmación definidos en _campos-nueva-contrasena.blade.php --}}
        @include('auth._campos-nueva-contrasena')

        <button type="submit" class="boton boton-principal">Guardar contraseña</button>
    </form>
@endsection
