{{-- Campos del alta y la edición de grupos. Variables: $modo ('crear' | 'editar'), $especialidades, $letras y
     - en el alta: $periodos, $periodoVigente, $idPeriodoSugerido y $capacidad;
     - al editar: $grupo (con periodo y alumnos_count), $tieneAlumnos, $tieneClases (clases en su horario) y $aulas (aulas libres del periodo más la del grupo).
     El formulario que lo incluye declara el x-data con: semestre, letra, especialidad y requiereEspecialidad(); en el alta, además,
     periodo, salon y aulasLibres (el aula fija se elige entre las aulas libres del periodo elegido). --}}
@php
    // con alumnos inscritos o con clases en su horario, semestre y especialidad no cambian
    $bloqueado = $modo === 'editar' && ($tieneAlumnos || ($tieneClases ?? false));
@endphp

<div class="campo-grupo">
    @if ($modo === 'crear')
        <label class="etiqueta" for="id_periodo">Periodo *</label>
        <select class="entrada @error('id_periodo') invalido @enderror" id="id_periodo" name="id_periodo" x-model="periodo">
            <option value="">Selecciona</option>
            @foreach ($periodos as $periodo)
                <option value="{{ $periodo->id }}" @selected((string) old('id_periodo', $idPeriodoSugerido) === (string) $periodo->id)>{{ $periodo->nombre }}{{ $periodoVigente?->id === $periodo->id ? ' (vigente)' : '' }}</option>
            @endforeach
        </select>
    @else
        {{-- El periodo de un grupo nunca cambia --}}
        <label class="etiqueta" for="id_periodo">Periodo</label>
        <input class="entrada" type="text" id="id_periodo" value="{{ $grupo->periodo->nombre }}" disabled>
    @endif
</div>

<div class="fila">
    <div class="campo-grupo">
        <label class="etiqueta" for="semestre">Semestre *</label>
        {{-- Deshabilitado no se envía: con alumnos o clases el servidor conserva el semestre guardado --}}
        <select class="entrada @error('semestre') invalido @enderror" id="semestre" name="semestre" x-model="semestre"
                @change="if (!requiereEspecialidad()) especialidad = ''" @disabled($bloqueado)>
            <option value="">Del 1 al 6</option>
            @for ($numero = \App\Models\Alumno::SEMESTRE_MINIMO; $numero <= \App\Models\Alumno::SEMESTRE_MAXIMO; $numero++)
                <option value="{{ $numero }}">{{ $numero }}</option>
            @endfor
        </select>
    </div>
    <div class="campo-grupo">
        <label class="etiqueta" for="letra">Letra *</label>
        <select class="entrada @error('letra') invalido @enderror" id="letra" name="letra" x-model="letra">
            <option value="">De la A a la Z</option>
            @foreach ($letras as $letra)
                <option value="{{ $letra }}">{{ $letra }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="campo-grupo">
    <label class="etiqueta" for="id_especialidad">Especialidad<span x-show="requiereEspecialidad()"> *</span></label>
    <select class="entrada @error('id_especialidad') invalido @enderror" id="id_especialidad" name="id_especialidad" x-model="especialidad"
            :disabled="!requiereEspecialidad() || @js($bloqueado)">
        <option value="" x-text="requiereEspecialidad() ? 'Selecciona' : 'Solo para grupos de 5.º y 6.º semestre'">Solo para grupos de 5.º y 6.º semestre</option>
        @foreach ($especialidades as $especialidad)
            <option value="{{ $especialidad->id }}">{{ $especialidad->descripcion }}</option>
        @endforeach
    </select>
</div>

{{-- Aula fija del grupo: todas sus clases se dan en ella durante el periodo. Una aula normal por grupo en cada periodo --}}
@if ($modo === 'crear')
    {{-- Alta: las aulas libres dependen del periodo elegido (las filtra Alpine con los datos del formulario) --}}
    <div class="campo-grupo">
        <label class="etiqueta" for="id_salon">Aula del grupo *</label>
        <select class="entrada @error('id_salon') invalido @enderror" id="id_salon" name="id_salon" x-model="salon" :disabled="aulasLibres.length === 0">
            <option value="" x-text="aulasLibres.length > 0 ? 'Selecciona un aula' : 'No hay aulas libres en este periodo'">Selecciona un aula</option>
            <template x-for="aula in aulasLibres" :key="aula.id">
                <option :value="String(aula.id)" x-text="aula.texto" :selected="String(aula.id) === salon"></option>
            </template>
        </select>
        <p class="ayuda" x-show="aulasLibres.length === 0" x-cloak>Todas las aulas normales de ese periodo ya tienen grupo. Pide al SuperUsuario que registre más aulas.</p>
    </div>
@elseif ($grupo->tieneAulaFija())
    {{-- Modificación: se puede cambiar de aula; las clases del grupo pasan a la nueva (si no choca con otro grupo) --}}
    <div class="campo-grupo">
        <label class="etiqueta" for="id_salon">Aula del grupo *</label>
        <select class="entrada @error('id_salon') invalido @enderror" id="id_salon" name="id_salon">
            @foreach ($aulas as $aula)
                <option value="{{ $aula->id }}" @selected((string) old('id_salon', $grupo->id_salon) === (string) $aula->id)>{{ $aula->etiqueta }}</option>
            @endforeach
        </select>
        @if ($tieneClases ?? false)
            <p class="ayuda">Al cambiar el aula, todas las clases del grupo pasan a la nueva. Si esa aula ya está ocupada por otro grupo en alguna de sus horas, no se cambia nada.</p>
        @endif
    </div>
@else
    {{-- Grupos anteriores al aula fija: no se les asigna; cada clase de su horario lleva su propia aula --}}
    <div class="campo-grupo">
        <label class="etiqueta" for="id_salon">Aula del grupo</label>
        <input class="entrada" type="text" id="id_salon" value="Sin aula fija (grupo anterior)" disabled>
        <p class="ayuda">Este grupo es anterior al aula fija: el aula se elige en cada clase de su horario.</p>
    </div>
@endif

{{-- La capacidad solo se muestra: la fija el sistema (40) y solo el SuperUsuario puede cambiarla --}}
@if ($modo === 'crear')
    <div class="campo-grupo">
        <label class="etiqueta" for="capacidad_max">Capacidad máxima</label>
        <input class="entrada" type="text" id="capacidad_max" value="{{ $capacidad }}" readonly>
        <p class="ayuda">Los grupos nuevos se crean con capacidad de {{ $capacidad }} alumnos. Solo el SuperUsuario puede ampliarla.</p>
    </div>
@else
    <div class="fila">
        <div class="campo-grupo">
            <label class="etiqueta" for="capacidad_max">Capacidad máxima</label>
            <input class="entrada" type="text" id="capacidad_max" value="{{ $grupo->capacidad_max }}" readonly>
        </div>
        <div class="campo-grupo">
            <label class="etiqueta" for="inscritos">Alumnos inscritos</label>
            <input class="entrada" type="text" id="inscritos" value="{{ $grupo->alumnos_count }}" readonly>
        </div>
    </div>
@endif