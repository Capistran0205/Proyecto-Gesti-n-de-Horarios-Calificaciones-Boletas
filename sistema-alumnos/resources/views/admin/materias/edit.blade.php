@extends('layouts.panel')

@section('titulo', 'Modificar materia')
@section('titulo-errores', 'No se pudieron guardar los cambios')

@section('contenido')
    {{-- Formulario que redirige los datos a la ruta de guardado de la materia con el método POST --}}
    <form method="POST" action="{{ route('admin.materias.update', $materia) }}" class="formulario-tarjeta" novalidate
        x-data="{
            tipo: @js((string) old('tipo', $materia->tipo)),
            especialidad: @js((string) old('id_especialidad', $materia->id_especialidad)),
            opcion: @js((string) old('id_opcion', $materia->id_opcion)),
            opciones: @js($opcionesPorTipo),
            semestres: @js($semestresOpcion),
            init() {
                this.$watch('tipo', valor => {
                    if (valor !== '{{ \App\Models\Materia::TIPO_ESPECIALIDAD }}') this.especialidad = '';
                    this.opcion = '';
                });
            }
        }">
        @csrf
        @method('PUT') {{-- Los formularios HTML solo envían GET o POST: este campo oculto hace que se trate como PUT (método update) --}}
        <h1>Modificar materia</h1>

        {{-- Ya está en un horario: no se puede modificar (el servidor también lo impide) --}}
        {{-- Un fieldset deshabilitado bloquea todos sus campos a la vez y estos no se envían --}}
        <fieldset class="campos-bloqueados" @disabled($enHorario)>
            @include('admin.materias._form')
        </fieldset>

        @if ($enHorario)
            <div class="nota-vacia">Ya está en un horario: no se puede modificar. Para cambiarla, primero quítala del horario
                y vuelve a asignarla.</div>
        @endif

        <div class="meta">
            Registrado: {{ $materia->fecha_registro->format('d/m/Y H:i') }}<br>
            Última modificación: {{ $materia->fecha_modificacion->format('d/m/Y H:i') }}
        </div>

        <div class="formulario-acciones">
            <a href="{{ route('admin.materias.index') }}" class="btn btn-borde">Cancelar</a>
            {{-- Guardar queda deshabilitado mientras la materia esté en un horario --}}
            <button type="submit" class="btn btn-primario" @disabled($enHorario)>Guardar cambios</button>
        </div>
    </form>
@endsection
