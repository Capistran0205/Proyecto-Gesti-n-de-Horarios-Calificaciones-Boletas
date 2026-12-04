{{-- Campos compartidos por "Registrar aula" y "Editar aula": edificio o zona, descripción y tipo. Al editar llega también $salon.
     El formulario que lo incluye debe declarar x-data="aulaFormulario(...)", que guarda lo elegido en edificio, descripcion y tipo.
     Los errores de cada campo se muestran debajo de él. Llegan $edificios (lista para elegir) y $tipos (1 Normal, 2 Especial). --}}

<div class="fila">
    {{-- Edificio o zona: lista desplegable con los edificios de config/edificios.php --}}
    <div class="campo-grupo">
        <label class="etiqueta" for="edificio">Edificio o zona</label>
        <select class="entrada @error('edificio') invalido @enderror" id="edificio" name="edificio" x-model="edificio">
            <option value="">Selecciona un edificio o zona</option>
            @foreach ($edificios as $edificio)
                <option value="{{ $edificio }}" @selected(old('edificio', $salon->edificio ?? '') === $edificio)>{{ $edificio }}</option>
            @endforeach
        </select>
        <p class="ayuda">Elige dónde está el aula.</p>
        @error('edificio')
            <p class="error-campo">{{ $message }}</p>
        @enderror
    </div>

    {{-- Descripción: nombre o número del aula --}}
    <div class="campo-grupo">
        <label class="etiqueta" for="descripcion">Descripción</label>
        <input class="entrada @error('descripcion') invalido @enderror" type="text" id="descripcion" name="descripcion" maxlength="40"
            x-model="descripcion" value="{{ old('descripcion', $salon->descripcion ?? '') }}" autocomplete="off">
        <p class="ayuda">Por ejemplo, Aula 101 o Laboratorio de cómputo. No puede repetirse dentro del mismo edificio.</p>
        @error('descripcion')
            <p class="error-campo">{{ $message }}</p>
        @enderror
    </div>
</div>

{{-- Tipo de aula: dos opciones en forma de tarjeta; la elegida se resalta --}}
<fieldset class="campo-grupo tipo-aula">
    <legend class="etiqueta">Tipo de aula</legend>
    <div class="tipo-opciones">
        <label class="tipo-opcion">
            <input type="radio" name="tipo" value="1" x-model="tipo" @checked((string) old('tipo', $salon->tipo ?? 1) === '1')>
            <span><strong>Normal</strong><small>Salón de clases común.</small></span>
        </label>
        <label class="tipo-opcion">
            <input type="radio" name="tipo" value="2" x-model="tipo" @checked((string) old('tipo', $salon->tipo ?? 1) === '2')>
            <span><strong>Especial</strong><small>Laboratorio, taller o sala de cómputo.</small></span>
        </label>
    </div>
    @error('tipo')
        <p class="error-campo">{{ $message }}</p>
    @enderror
</fieldset>
