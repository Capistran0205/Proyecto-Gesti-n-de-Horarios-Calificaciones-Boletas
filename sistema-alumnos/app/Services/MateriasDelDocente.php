<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\Materia;
use App\Models\PeriodoEscolar;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Lo que comparten las tres pantallas donde se eligen materias: "Mi perfil académico" (docente), "Materias del docente"
 * (administrador) y el bloque opcional del alta de docente. Una sola clase para que las tres usen el mismo catálogo y la misma regla.
 */
class MateriasDelDocente
{
    // Resultados posibles de guardar()
    public const GUARDADO = 'guardado';
    public const SIN_CAMBIOS = 'sin_cambios';
    public const BLOQUEADO = 'bloqueado'; // alguna materia por quitar tiene clases en el periodo vigente: no se guardó nada
    public const ERROR = 'error';

    /**
     * Datos de la pantalla de selección. Con docente (null en el alta, donde todavía no existe):
     *  - 'catalogo': materias activas (id, clave, nombre, semestre, tipo, tipo_texto, tipo_clase, area, horas, su_area),
     *    primero las del área disciplinar del docente y luego por semestre y clave.
     *  - 'elegidas': ids de las materias activas que ya tiene elegidas.
     *  - 'bloqueadas': [id_materia => ['nombre', 'grupos']] con clases en el periodo vigente (no se pueden quitar).
     * $idArea sirve para el alta: el área que se eligió en el formulario (con docente se toma la suya).
     */
    public function datos(?Docente $docente, ?int $idArea = null): array
    {
        $idArea = $docente?->id_area_disciplinar ?? $idArea;

        $catalogo = Materia::activas()
            ->with('areaDisciplinar')
            ->orderBy('semestre')
            ->orderBy('clave')
            ->get()
            ->map(fn (Materia $materia) => [
                'id' => $materia->id,
                'clave' => $materia->clave,
                'nombre' => $materia->nombre,
                'semestre' => $materia->semestre,
                'tipo' => $materia->tipo,
                'tipo_texto' => $materia->tipo_texto,
                'tipo_clase' => $materia->tipo_clase,
                'area' => $materia->areaDisciplinar?->descripcion,
                'horas' => $materia->horas_semana,
                'su_area' => $idArea !== null && $materia->id_area_disciplinar === $idArea,
            ])
            // sortBy es estable: dentro de cada grupo se conserva el orden por semestre y clave
            ->sortByDesc('su_area')
            ->values();

        $ids = $catalogo->pluck('id');

        return [
            'catalogo' => $catalogo->all(),
            'elegidas' => $docente ? $docente->materias()->whereIn('materia.id', $ids)->pluck('materia.id')->map(fn ($id) => (int) $id)->values()->all() : [],
            'bloqueadas' => $docente ? $docente->materiasBloqueadas(PeriodoEscolar::vigente()?->id) : [],
        ];
    }

    // Cuántas materias activas tiene elegidas ahora (el contador que ve la persona en la pantalla)
    public function totalElegidas(Docente $docente): int
    {
        return $docente->materias()->where('materia.estado', Materia::ESTADO_ACTIVA)->count();
    }

    /**
     * Guarda los cambios del docente. Devuelve ['resultado' => una de las constantes, 'bloqueo' => [...]].
     * 'bloqueo' trae, si hubo bloqueo, [id_materia => ['nombre', 'grupos']]. Los errores de base de datos se
     * registran en el log (sin datos sensibles) y se devuelven como ERROR, para mostrar un mensaje genérico.
     */
    public function guardar(Docente $docente, array $agregar, array $quitar): array
    {
        if (! $agregar && ! $quitar) {
            return ['resultado' => self::SIN_CAMBIOS, 'bloqueo' => []];
        }

        try {
            // La revisión de clases se hace aquí, al guardar, y no solo al pintar la pantalla: las clases pueden asignarse con la pantalla abierta
            $bloqueo = $docente->guardarMaterias($agregar, $quitar, PeriodoEscolar::vigente()?->id);
        } catch (QueryException $error) {
            Log::error('Error al guardar las materias del docente', ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

            return ['resultado' => self::ERROR, 'bloqueo' => []];
        }

        return $bloqueo
            ? ['resultado' => self::BLOQUEADO, 'bloqueo' => $bloqueo]
            : ['resultado' => self::GUARDADO, 'bloqueo' => []];
    }

    /**
     * Arma lo que muestra la ventana "No se pudo quitar la materia": una línea por materia con sus grupos.
     * Ejemplo: [['materia' => 'MAT-101 · Álgebra', 'grupos' => '1°A y 1°B']]
     */
    public function textoDeBloqueo(array $bloqueo): array
    {
        return collect($bloqueo)->map(fn ($dato) => [
            'materia' => "{$dato['clave']} · {$dato['nombre']}",
            'grupos' => $this->unir($dato['grupos']),
        ])->values()->all();
    }

    // "1°A", "1°A y 1°B" o "1°A, 1°B y 1°C"
    private function unir(array $grupos): string
    {
        if (count($grupos) <= 1) {
            return implode('', $grupos);
        }

        return implode(', ', array_slice($grupos, 0, -1)) . ' y ' . end($grupos);
    }
}
