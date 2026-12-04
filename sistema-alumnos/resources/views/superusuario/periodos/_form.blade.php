{{-- Campos compartidos por "Registrar periodo" y "Editar periodo": nombre y fechas de inicio y de fin. Al editar llega también $periodo.
     El formulario que lo incluye debe declarar x-data="periodoFormulario(...)", que guarda lo escrito en nombre, inicio y fin.
     Los errores de cada campo se muestran debajo de él; el de traslape (fechas que se cruzan con otro periodo) sale en un recuadro debajo de las dos fechas. --}}

{{-- Nombre del periodo: mes (completo o 3 letras) y año (4 dígitos o 2) de cada lado del guion, o solo los dos años con 2 dígitos --}}
<div class="campo-grupo">
    <label class="etiqueta" for="nombre">Nombre del periodo</label>
    <input class="entrada @error('nombre') invalido @enderror" type="text" id="nombre" name="nombre" maxlength="40"
        x-model="nombre" value="{{ old('nombre', $periodo->nombre ?? '') }}" autocomplete="off">
    <p class="ayuda">Por ejemplo, Enero2026-Julio2026, Ene26-Jul26 o 26-27. El nombre no puede repetirse.</p>
    @error('nombre')
        <p class="error-campo">{{ $message }}</p>
    @enderror
</div>

{{-- Fechas de inicio y de fin. La de fin también se marca en rojo cuando las fechas se cruzan con otro periodo --}}
<div class="fila">
    <div class="campo-grupo">
        <label class="etiqueta" for="fecha_inicio">Fecha de inicio</label>
        <input class="entrada @error('fecha_inicio') invalido @enderror" type="date" id="fecha_inicio" name="fecha_inicio"
            x-model="inicio" value="{{ old('fecha_inicio', isset($periodo) ? $periodo->fecha_inicio->format('Y-m-d') : '') }}">
        @error('fecha_inicio')
            <p class="error-campo">{{ $message }}</p>
        @enderror
    </div>
    <div class="campo-grupo">
        <label class="etiqueta" for="fecha_fin">Fecha de fin</label>
        <input class="entrada @if ($errors->has('fecha_fin') || $errors->has('traslape')) invalido @endif" type="date" id="fecha_fin" name="fecha_fin"
            x-model="fin" value="{{ old('fecha_fin', isset($periodo) ? $periodo->fecha_fin->format('Y-m-d') : '') }}">
        @error('fecha_fin')
            <p class="error-campo">{{ $message }}</p>
        @enderror
    </div>
</div>

{{-- Aviso cuando las fechas se cruzan con otro periodo (dice con cuál) --}}
@error('traslape')
    <div class="aviso error">{{ $message }}</div>
@enderror
