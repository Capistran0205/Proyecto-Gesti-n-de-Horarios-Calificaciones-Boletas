{{-- Tabla para elegir en qué días y a qué horas puede dar clase el docente. Se usa al registrar un docente nuevo y al cambiar su disponibilidad. (La pantalla que la usa debe cargar antes las funciones de _scripts.blade.php) --}}
@php
    // Hora en que empieza y termina el horario de la escuela (viene de la configuración)
    $bloquesHorario = config('horario.bloques');
    $inicioEscolar = $bloquesHorario[array_key_first($bloquesHorario)]['inicio'];
    $finEscolar = $bloquesHorario[array_key_last($bloquesHorario)]['fin'];
    // Convierte una hora como "15:00" en "3:00 p. m." para que sea más fácil de leer
    $formato12 = fn (string $hora) => \Carbon\Carbon::createFromFormat('H:i', $hora)->format('g:i') . ' ' . ((int) substr($hora, 0, 2) >= 12 ? 'p. m.' : 'a. m.');
@endphp

{{-- Atajos: marcar de lunes a viernes con un solo clic, o quitar todas las marcas --}}
<div class="botones-fila">
    <button type="button" class="btn btn-borde" @click="todosLosDias()" :disabled="!habilitado()">Lunes a viernes</button>
    <button type="button" class="btn btn-borde" @click="limpiar()" :disabled="!habilitado()">Limpiar</button>
</div>

{{-- Tabla de la semana: una fila por día, con su casilla y las horas "Desde" y "Hasta" --}}
<div class="cuadricula-disp">
    <div class="disp-fila disp-encabezado"><span>Día</span><span>Desde</span><span>Hasta</span></div>

    {{-- Se repite una fila por cada día (de lunes a viernes) --}}
    @foreach (config('horario.dias') as $dia => $nombre)
        <div class="disp-fila">
            {{-- Casilla: se marca si el docente trabaja ese día --}}
            <label class="dia-check">
                <input type="checkbox" name="disponibilidad[{{ $dia }}][activo]" value="1"
                       x-model="disp[{{ $dia }}].activo" :disabled="!habilitado()">
                <span>{{ $nombre }}</span>
            </label>
            {{-- Hora en que empieza y hora en que termina. Solo se pueden cambiar si el día está marcado --}}
            <input class="entrada" type="time" name="disponibilidad[{{ $dia }}][desde]" min="{{ $inicioEscolar }}" max="{{ $finEscolar }}"
                   aria-label="Desde, {{ $nombre }}" x-model="disp[{{ $dia }}].desde" :disabled="!habilitado() || !disp[{{ $dia }}].activo">
            <input class="entrada" type="time" name="disponibilidad[{{ $dia }}][hasta]" min="{{ $inicioEscolar }}" max="{{ $finEscolar }}"
                   aria-label="Hasta, {{ $nombre }}" x-model="disp[{{ $dia }}].hasta" :disabled="!habilitado() || !disp[{{ $dia }}].activo">
        </div>
    @endforeach
</div>

{{-- Aviso en rojo si falta algo o si las horas no son correctas --}}
<p class="texto-error" x-show="errorDisp" x-text="errorDisp" x-cloak></p>
{{-- Recordatorio de las reglas para quien llena la tabla --}}
<p class="ayuda">Selecciona al menos un día. El horario escolar es de {{ $formato12($inicioEscolar) }} a {{ $formato12($finEscolar) }} y la hora “Hasta” debe ser mayor que “Desde”.</p>
