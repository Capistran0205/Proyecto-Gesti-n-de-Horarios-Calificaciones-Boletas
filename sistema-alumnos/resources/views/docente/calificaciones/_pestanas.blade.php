{{-- Pestañas de la sección de calificaciones del docente: "Mis grupos y materias" (captura) y "Criterios de evaluación". Dato: activa ('captura' o 'criterios'). --}}
@props(['activa' => 'captura'])
<nav class="cal-pestanas cal-seccion" aria-label="Calificaciones">
    <a href="{{ route('docente.calificaciones.index') }}" class="cal-pestana {{ $activa === 'captura' ? 'activa' : '' }}" @if ($activa === 'captura') aria-current="page" @endif>
        <strong>Mis grupos y materias</strong>
        <small>Capturar calificaciones</small>
    </a>
    <a href="{{ route('docente.calificaciones.criterios.index') }}" class="cal-pestana {{ $activa === 'criterios' ? 'activa' : '' }}" @if ($activa === 'criterios') aria-current="page" @endif>
        <strong>Criterios de evaluación</strong>
        <small>Definir por materia y bloque</small>
    </a>
</nav>
