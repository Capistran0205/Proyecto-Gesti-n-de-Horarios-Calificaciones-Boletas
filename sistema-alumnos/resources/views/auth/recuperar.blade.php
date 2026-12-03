@extends('layouts.auth')

@section('titulo', 'Recuperar contraseña')

@section('contenido')
    <h1>Recuperar contraseña</h1>
    {{-- Formulario para solicitar el correo de recuperación con el número de usuario o correo registrado --}}
    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf
        {{-- Si hay error en el usuario/correo (campo vacío o dato no registrado), lo muestra; si no, muestra la instrucción para el usuario. Validado en el controlado --}}
        @error('identificador')
            <div class="alerta alerta-error" role="alert">{{ $message }}</div>
        @else
            <p class="texto">Ingresa tu número de usuario o tu correo. Te enviaremos un mensaje de recuperación al correo
                registrado.</p>
        @enderror

        <input class="campo @error('identificador') invalido @enderror" type="text" name="identificador"
            value="{{ old('identificador') }}" placeholder="Número de usuario o correo" autofocus>
        {{-- Botones para enviar la solicitud y enlace para volver al login de la página --}}
        <button type="submit" class="boton boton-principal">Enviar mensaje de recuperación</button>
        <a class="boton boton-borde" href="{{ route('login') }}">Volver al inicio de sesión</a>
    </form>
@endsection
