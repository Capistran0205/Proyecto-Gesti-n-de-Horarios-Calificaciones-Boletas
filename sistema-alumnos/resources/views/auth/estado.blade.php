@extends('layouts.auth')

@section('titulo', $titulo)

@section('contenido')
    <h1>{{ $titulo }}</h1>

    {{-- Alerta opcional: solo se muestra si el controlador envió $mensaje.
         $tipo decide el estilo: 'error' usa alerta-error y cualquier otro valor usa alerta-exito --}}
    @isset($mensaje)
        <div class="alerta {{ $tipo === 'error' ? 'alerta-error' : 'alerta-exito' }}" role="alert">{{ $mensaje }}</div>
    @endisset

    @foreach ($textos ?? [] as $texto)
        <p class="texto">{{ $texto }}</p>
    @endforeach
    {{-- Botones de acción: cada elemento de $botones es un arreglo con 'texto', 'url' --}}
    @foreach ($botones as $boton)
        <a class="boton {{ $boton['principal'] ? 'boton-principal' : 'boton-borde' }}"
            href="{{ $boton['url'] }}">{{ $boton['texto'] }}</a>
    @endforeach
@endsection
