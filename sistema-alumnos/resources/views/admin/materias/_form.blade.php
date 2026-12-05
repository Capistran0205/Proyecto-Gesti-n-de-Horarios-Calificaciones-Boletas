{{-- Campos compartidos por el alta y la edición. Variables: $areas, $especialidades, $tipos y, al editar, $materia.
     El formulario que lo incluye debe declarar x-data="{ tipo: ..., especialidad: ... }" para el campo condicional. --}}
@php
    // Es un atajo para devolver el valor escrito antes de un error de validación de campo, si no hay, sera el valor por defecto del campo
    $dato = fn(string $campo, $porDefecto = '') => old($campo, $porDefecto);
@endphp

<div class="campo-grupo">
    <label class="etiqueta" for="clave">Clave *</label>
    <input class="entrada campo-mayusculas @error('clave') invalido @enderror" type="text" id="clave" name="clave"
        maxlength="20" value="{{ $dato('clave', $materia->clave ?? '') }}" placeholder="Ej. MAT1" autocomplete="off"
        autofocus>
</div>

<div class="campo-grupo">
    <label class="etiqueta" for="nombre">Nombre *</label>
    <input class="entrada @error('nombre') invalido @enderror" type="text" id="nombre" name="nombre"
        maxlength="120" value="{{ $dato('nombre', $materia->nombre ?? '') }}" placeholder="Ej. Matemáticas I"
        autocomplete="off">
</div>

<div class="fila fila-desigual">
    <div class="campo-grupo">
        <label class="etiqueta" for="semestre">Semestre *</label>
        <select class="entrada @error('semestre') invalido @enderror" id="semestre" name="semestre">
            <option value="">Del 1 al 6</option>
            {{-- @selected marca el semestre guardado o el escrito antes del error; se compara como texto --}}
            @foreach (range(1, 6) as $numero)
                <option value="{{ $numero }}" @selected((string) $dato('semestre', $materia->semestre ?? '') === (string) $numero)>{{ $numero }}</option>
            @endforeach
        </select>
    </div>
    <div class="campo-grupo">
        <label class="etiqueta" for="tipo">Tipo *</label>
        {{-- x-model enlaza el select con la variable 'tipo' del formulario; su valor inicial lo pone Alpine, no el servidor --}}
        <select class="entrada @error('tipo') invalido @enderror" id="tipo" name="tipo" x-model="tipo">
            <option value="">Selecciona el tipo</option>
            @foreach ($tipos as $valor => $texto)
                <option value="{{ $valor }}">{{ $texto }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="campo-grupo">
    <label class="etiqueta" for="id_area_disciplinar">Área disciplinar *</label>
    <select class="entrada @error('id_area_disciplinar') invalido @enderror" id="id_area_disciplinar"
        name="id_area_disciplinar">
        <option value="">Selecciona el área disciplinar</option>
        @foreach ($areas as $area)
            <option value="{{ $area->id }}" @selected((string) $dato('id_area_disciplinar', $materia->id_area_disciplinar ?? '') === (string) $area->id)>{{ $area->descripcion }}</option>
        @endforeach
    </select>
</div>

{{-- La especialidad solo aplica (y es obligatoria) cuando el tipo es "Especialidad" --}}
{{-- :disabled la bloquea en los demás casos; un select deshabilitado no se envía, y el servidor lo trata como "sin especialidad" --}}
<div class="campo-grupo">
    <label class="etiqueta" for="id_especialidad">Especialidad<span
            x-text="tipo === '{{ \App\Models\Materia::TIPO_ESPECIALIDAD }}' ? ' *' : ''"></span></label>
    <select class="entrada @error('id_especialidad') invalido @enderror" id="id_especialidad" name="id_especialidad"
        x-model="especialidad" :disabled="tipo !== '{{ \App\Models\Materia::TIPO_ESPECIALIDAD }}'">
        <option value=""
            x-text="tipo === '{{ \App\Models\Materia::TIPO_ESPECIALIDAD }}' ? 'Selecciona la especialidad' : 'Solo para materias de especialidad'">
            Solo para materias de especialidad</option>
        @foreach ($especialidades as $especialidad)
            <option value="{{ $especialidad->id }}">{{ $especialidad->descripcion }}</option>
        @endforeach
    </select>
</div>

{{-- La opción de CA/FL solo aplica (y es obligatoria) cuando el tipo es currículum ampliado (3) o formación laboral (4).
     Cada opción tiene una sola materia por semestre; la CA se cursa en 1.º y 2.º, y la FL de 3.º a 6.º --}}
<div class="campo-grupo" x-show="['3', '4'].includes(tipo)" x-cloak>
    <label class="etiqueta" for="id_opcion">Opción de <span x-text="tipo === '3' ? 'currículum ampliado' : 'formación laboral'"></span> *</label>
    <select class="entrada @error('id_opcion') invalido @enderror" id="id_opcion" name="id_opcion" x-model="opcion"
        :disabled="!['3', '4'].includes(tipo)">
        <option value="">Selecciona la opción</option>
        <template x-for="o in (opciones[tipo] || [])" :key="o.id">
            <option :value="String(o.id)" x-text="o.nombre" :selected="String(o.id) === opcion"></option>
        </template>
    </select>
    <p class="ayuda"
        x-text="'Se cursa en ' + ((semestres[tipo] || []).map(s => s + '.º').join(', ')) + ' semestre. Cada opción tiene una sola materia por semestre.'">
    </p>
</div>

{{-- min, max y step solo guían al navegador (el formulario tiene novalidate); el servidor valida de 1 a 10 --}}
<div class="campo-grupo">
    <label class="etiqueta" for="horas_semana">Horas semanales *</label>
    <input class="entrada @error('horas_semana') invalido @enderror" type="number" id="horas_semana"
        name="horas_semana" min="1" max="10" step="1" inputmode="numeric"
        value="{{ $dato('horas_semana', $materia->horas_semana ?? '') }}" placeholder="Del 1 al 10">
</div>

<p class="ayuda">La clave es única. El nombre no puede repetirse dentro del mismo semestre.</p>
