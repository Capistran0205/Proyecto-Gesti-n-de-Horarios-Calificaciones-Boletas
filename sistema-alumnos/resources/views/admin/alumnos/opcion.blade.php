@extends('layouts.panel')

@section('titulo', 'Opción de CA y FL del alumno')
@section('titulo-errores', 'No se pudo guardar la opción')

@php
    // ¿Hay algo que el administrador pueda cambiar? (una sección que aplica al semestre y no está bloqueada por calificaciones)
    $hayEditable = collect($secciones)->contains(fn ($seccion) => $seccion['aplica'] && ! $seccion['bloqueada']);
@endphp

@section('contenido')
{{-- Registro y corrección de la CA y la FL de un alumno (Plan 13, RN-CAFL-10). Con calificaciones en una opción, esa opción queda bloqueada --}}
<form method="POST" action="{{ route('admin.alumnos.opcion.update', $alumno) }}" class="formulario-tarjeta tarjeta-media" novalidate
      x-data="{
          ca: @js((string) old('id_opcion_ca', $secciones[\App\Models\OpcionCaFl::TIPO_CA]['actual']?->id ?? '')),
          fl: @js((string) old('id_opcion_fl', $secciones[\App\Models\OpcionCaFl::TIPO_FL]['actual']?->id ?? '')),
          ca0: @js((string) ($secciones[\App\Models\OpcionCaFl::TIPO_CA]['actual']?->id ?? '')),
          fl0: @js((string) ($secciones[\App\Models\OpcionCaFl::TIPO_FL]['actual']?->id ?? '')),
          enviando: false,
          get hayCambios() { return this.ca !== this.ca0 || this.fl !== this.fl0; }
      }"
      @submit="enviando = true">
    @csrf
    @method('PUT')
    <h1>Opción de CA y FL del alumno</h1>
    <p class="ayuda" style="margin-top: 0">Registra o corrige su currículum ampliado y su formación laboral. Solo se puede mientras el alumno no tenga calificaciones en la opción.</p>

    {{-- Datos del alumno --}}
    <div class="fila">
        <dl class="dato-lectura"><dt>Alumno</dt><dd>{{ $alumno->nombre_completo }}</dd></dl>
        <dl class="dato-lectura"><dt>Matrícula</dt><dd>{{ $alumno->usuario }}</dd></dl>
    </div>
    <div class="fila">
        <dl class="dato-lectura"><dt>Semestre</dt><dd>{{ $perfil->semestre }}.º</dd></dl>
        <dl class="dato-lectura"><dt>Grupo del periodo vigente</dt><dd>{{ $grupoVigente->nombre ?? 'Sin grupo' }}</dd></dl>
    </div>

    {{-- Una sección por tipo de opción: currículum ampliado (CA) y formación laboral (FL) --}}
    @foreach ($secciones as $seccion)
        @php
            $actual = $seccion['actual'];
            $materia = $seccion['materia'];
            $oferta = $seccion['oferta'];
        @endphp
        <section class="opcion-bloque">
            <div class="opcion-bloque-encabezado">
                <h2>{{ $seccion['titulo'] }} ({{ $seccion['siglas'] }})</h2>
                @if (! $seccion['aplica'])
                    <span class="insignia neutra">No aplica todavía</span>
                @elseif ($seccion['bloqueada'])
                    <span class="insignia oferta-alerta">Bloqueada</span>
                @elseif ($actual)
                    <span class="insignia activo">Registrada</span>
                @else
                    <span class="insignia neutra">Sin registrar</span>
                @endif
            </div>

            @if (! $seccion['aplica'])
                {{-- La FL solo se registra desde 3.º semestre --}}
                <p class="ayuda" style="margin: 0">La {{ $seccion['siglas'] }} se registra desde {{ $seccion['desde'] }}.º semestre; el alumno cursa {{ $perfil->semestre }}.º.</p>
            @else
                {{-- Qué cursa el alumno con la opción que tiene hoy: materia del semestre y docente de la oferta --}}
                @if ($actual)
                    <div class="fila">
                        <dl class="dato-lectura">
                            <dt>Materia de este semestre</dt>
                            <dd>{{ $materia ? $materia->clave . ' · ' . $materia->nombre : 'Sin materia en ' . $perfil->semestre . '.º semestre' }}</dd>
                        </dl>
                        <dl class="dato-lectura">
                            <dt>Docente</dt>
                            <dd>{{ $oferta ? $oferta->docente->usuario->nombre_completo : ($materia ? 'Oferta sin abrir en este periodo' : '—') }}</dd>
                        </dl>
                    </div>
                @endif

                @if ($seccion['bloqueada'])
                    {{-- Con calificaciones en la opción: se muestra, pero no se puede cambiar ni quitar --}}
                    <div class="campo-grupo">
                        <label class="etiqueta" for="bloqueada-{{ $seccion['siglas'] }}">Opción registrada</label>
                        <input class="entrada" type="text" id="bloqueada-{{ $seccion['siglas'] }}" value="{{ $actual->nombre }}" disabled>
                    </div>
                    <div class="aviso advertencia" style="margin-bottom: 0">
                        El alumno ya tiene calificaciones en {{ $actual->nombre }}: no se puede cambiar ni quitar.
                    </div>
                @else
                    {{-- Selector: "Sin opción" quita la opción registrada --}}
                    <div class="campo-grupo" style="margin-bottom: 0">
                        <label class="etiqueta" for="{{ $seccion['campo'] }}">{{ $seccion['titulo'] }}</label>
                        <select class="entrada @error($seccion['campo']) invalido @enderror" id="{{ $seccion['campo'] }}" name="{{ $seccion['campo'] }}"
                                x-model="{{ $seccion['siglas'] === 'CA' ? 'ca' : 'fl' }}">
                            <option value="">Sin opción</option>
                            @foreach ($seccion['opciones'] as $opcion)
                                <option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            @endif
        </section>
    @endforeach

    @if ($hayEditable)
        <div class="aviso informativo" style="margin-bottom: 1rem">
            Al cambiar o quitar una opción, se quita la inscripción anterior de este periodo y, si la nueva ya tiene oferta abierta, se inscribe al alumno.
            No se rechaza por cupo ni por choque de horario: el mensaje al guardar lo avisa.
        </div>
    @endif

    <div class="formulario-acciones">
        <a href="{{ route('admin.alumnos.index') }}" class="btn btn-borde">{{ $hayEditable ? 'Cancelar' : 'Volver' }}</a>
        @if ($hayEditable)
            <button type="submit" class="btn btn-primario" :disabled="! hayCambios || enviando">Guardar opción</button>
        @endif
    </div>
</form>
@endsection
