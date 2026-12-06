<?php

namespace App\Services;

use App\Models\CalificacionAlumno;
use App\Models\CriterioEvaluacion;
use App\Models\Docente;
use App\Support\Calificacion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Criterios de evaluación por bloque (Plan 09, HU-11). Reglas del PO:
 * - Un conjunto de criterios por docente + materia + periodo + bloque (1 a 3), compartido por todos sus grupos y por CA/FL.
 * - Cada bloque tiene de 1 a 5 criterios, cada uno con nombre (máximo 60) y puntaje entero de 1 a 10; la suma del bloque debe ser exactamente 10.
 * - Se guarda el conjunto completo del bloque: no existe una forma de vaciarlo, así un bloque completo nunca queda incompleto.
 * - Solo se califica si los tres bloques de la materia tienen suma 10 (capturaHabilitada).
 * - Con una calificación capturada en el bloque (en cualquiera de los grupos del docente), el bloque queda bloqueado.
 * Los errores se lanzan como ValidationException para que los controladores los muestren igual que los de un formulario.
 * Aquí "bloque" es el parcial, no el bloque de hora del horario.
 */
class CriteriosEvaluacionService
{
    public const SUMA_BLOQUE = 10;
    // Máximo de criterios por bloque (decisión del equipo)
    public const MAXIMO_CRITERIOS = 5;
    public const MAXIMO_NOMBRE = 60;
    public const PUNTAJE_MINIMO = 1;
    public const PUNTAJE_MAXIMO = 10;

    // Criterios de un bloque, en el orden en que se capturaron
    public function criterios(int $idDocente, int $idMateria, int $idPeriodo, int $bloque): Collection
    {
        return CriterioEvaluacion::where('id_docente', $idDocente)
            ->where('id_materia', $idMateria)
            ->where('id_periodo', $idPeriodo)
            ->where('bloque', $bloque)
            ->orderBy('id')
            ->get();
    }

    // Los criterios de los tres bloques de una materia en una sola consulta: [bloque => Collection de criterios] (un bloque sin criterios queda vacío)
    public function criteriosPorBloque(int $idDocente, int $idMateria, int $idPeriodo): array
    {
        $todos = CriterioEvaluacion::where('id_docente', $idDocente)
            ->where('id_materia', $idMateria)
            ->where('id_periodo', $idPeriodo)
            ->orderBy('id')
            ->get()
            ->groupBy('bloque');

        $porBloque = [];
        foreach (Calificacion::BLOQUES as $bloque) {
            $porBloque[$bloque] = $todos->get($bloque, collect());
        }

        return $porBloque;
    }

    // Suma de los puntajes de un conjunto de criterios
    public function suma(Collection $criterios): int
    {
        return (int) $criterios->sum('puntaje');
    }

    // ¿El bloque tiene criterios con suma 10? (un bloque vacío suma 0, así que no cuenta)
    public function bloqueDefinido(Collection $criterios): bool
    {
        return $this->suma($criterios) === self::SUMA_BLOQUE;
    }

    // ¿El bloque ya tiene calificaciones? Existe una fila de calificacion_alumno con ese docente, materia, periodo y bloque,
    // en cualquiera de los grupos del docente (o sin grupo, en CA/FL). Con eso los criterios del bloque ya no se tocan.
    public function bloqueBloqueado(int $idDocente, int $idMateria, int $idPeriodo, int $bloque): bool
    {
        return CalificacionAlumno::where('id_docente', $idDocente)
            ->where('id_materia', $idMateria)
            ->where('id_periodo', $idPeriodo)
            ->where('bloque', $bloque)
            ->exists();
    }

    /**
     * Estado de la materia del docente en el periodo, para las pantallas.
     * Devuelve [bloque => ['criterios' => Collection, 'suma' => int, 'definido' => bool, 'bloqueado' => bool]].
     */
    public function estado(int $idDocente, int $idMateria, int $idPeriodo): array
    {
        $porBloque = $this->criteriosPorBloque($idDocente, $idMateria, $idPeriodo);

        // Bloques con calificaciones, en una sola consulta
        $bloqueados = CalificacionAlumno::where('id_docente', $idDocente)
            ->where('id_materia', $idMateria)
            ->where('id_periodo', $idPeriodo)
            ->distinct()
            ->pluck('bloque')
            ->map(fn ($bloque) => (int) $bloque)
            ->all();

        $estado = [];
        foreach ($porBloque as $bloque => $criterios) {
            $estado[$bloque] = [
                'criterios' => $criterios,
                'suma' => $this->suma($criterios),
                'definido' => $this->bloqueDefinido($criterios),
                'bloqueado' => in_array($bloque, $bloqueados, true),
            ];
        }

        return $estado;
    }

    // Bloques que todavía no tienen criterios con suma 10, por ejemplo [2, 3]
    public function bloquesFaltantes(int $idDocente, int $idMateria, int $idPeriodo): array
    {
        $faltantes = [];
        foreach ($this->estado($idDocente, $idMateria, $idPeriodo) as $bloque => $datos) {
            if (! $datos['definido']) {
                $faltantes[] = $bloque;
            }
        }

        return $faltantes;
    }

    // Decisión del PO: solo se captura (de cualquier bloque) si los tres bloques tienen criterios con suma 10
    public function capturaHabilitada(int $idDocente, int $idMateria, int $idPeriodo): bool
    {
        return $this->bloquesFaltantes($idDocente, $idMateria, $idPeriodo) === [];
    }

    /**
     * Guarda el conjunto completo de criterios de un bloque (reemplaza el que había).
     * $criterios es una lista de ['nombre' => ..., 'puntaje' => ...] tal como llega del formulario.
     * Valida todo y reúne los errores por renglón, con la llave "criterios.{posición}.nombre" o "criterios.{posición}.puntaje",
     * y los generales en "criterios". No guarda nada si algo falla ni si el bloque ya está bloqueado.
     */
    public function guardarBloque(Docente $docente, int $idMateria, int $idPeriodo, int $bloque, array $criterios): Collection
    {
        $limpios = $this->validar($criterios);

        return DB::transaction(function () use ($docente, $idMateria, $idPeriodo, $bloque, $limpios) {
            $this->bloquearDocente($docente->id_docente);
            $this->exigirBloqueEditable($docente->id_docente, $idMateria, $idPeriodo, $bloque);

            // Se reemplaza todo el conjunto: lo viejo se borra y lo nuevo se inserta (nunca queda el bloque a medias)
            CriterioEvaluacion::where('id_docente', $docente->id_docente)
                ->where('id_materia', $idMateria)
                ->where('id_periodo', $idPeriodo)
                ->where('bloque', $bloque)
                ->delete();

            foreach ($limpios as $criterio) {
                CriterioEvaluacion::create([
                    'id_docente' => $docente->id_docente,
                    'id_materia' => $idMateria,
                    'id_periodo' => $idPeriodo,
                    'bloque' => $bloque,
                    'nombre' => $criterio['nombre'],
                    'puntaje' => $criterio['puntaje'],
                ]);
            }

            return $this->criterios($docente->id_docente, $idMateria, $idPeriodo, $bloque);
        });
    }

    // Destinos de "copiar del bloque 1" que ya tienen criterios (por ejemplo [3]): la pantalla los usa para pedir confirmación de reemplazo
    public function destinosConCriterios(int $idDocente, int $idMateria, int $idPeriodo, array $destinos): array
    {
        $porBloque = $this->criteriosPorBloque($idDocente, $idMateria, $idPeriodo);

        return array_values(array_filter($destinos, fn ($destino) => $porBloque[$destino]->isNotEmpty()));
    }

    /**
     * Copia los criterios del bloque 1 a los bloques 2 y/o 3 ($destinos, por ejemplo [2, 3]).
     * - El bloque 1 debe tener suma 10 (así la copia también la tiene).
     * - No sobrescribe un bloque bloqueado: si algún destino lo está, no se copia a ninguno.
     * - Si un destino ya tiene criterios, solo se reemplaza con $reemplazar = true (la pantalla pide confirmación antes).
     * Devuelve los bloques a los que se copió.
     */
    public function copiarDelBloque1(Docente $docente, int $idMateria, int $idPeriodo, array $destinos, bool $reemplazar): array
    {
        $destinos = array_values(array_unique(array_map('intval', $destinos)));

        if ($destinos === [] || array_diff($destinos, [2, 3]) !== []) {
            throw ValidationException::withMessages(['destinos' => 'Elige el bloque 2, el bloque 3 o los dos.']);
        }

        return DB::transaction(function () use ($docente, $idMateria, $idPeriodo, $destinos, $reemplazar) {
            $this->bloquearDocente($docente->id_docente);

            $origen = $this->criterios($docente->id_docente, $idMateria, $idPeriodo, 1);
            if (! $this->bloqueDefinido($origen)) {
                throw ValidationException::withMessages(['destinos' => 'Primero define los criterios del bloque 1 (deben sumar 10).']);
            }

            foreach ($destinos as $destino) {
                $this->exigirBloqueEditable($docente->id_docente, $idMateria, $idPeriodo, $destino);
            }

            if (! $reemplazar && $this->destinosConCriterios($docente->id_docente, $idMateria, $idPeriodo, $destinos) !== []) {
                throw ValidationException::withMessages(['destinos' => 'Hay bloques que ya tienen criterios. Confirma que se reemplazarán.']);
            }

            foreach ($destinos as $destino) {
                CriterioEvaluacion::where('id_docente', $docente->id_docente)
                    ->where('id_materia', $idMateria)
                    ->where('id_periodo', $idPeriodo)
                    ->where('bloque', $destino)
                    ->delete();

                foreach ($origen as $criterio) {
                    CriterioEvaluacion::create([
                        'id_docente' => $docente->id_docente,
                        'id_materia' => $idMateria,
                        'id_periodo' => $idPeriodo,
                        'bloque' => $destino,
                        'nombre' => $criterio->nombre,
                        'puntaje' => $criterio->puntaje,
                    ]);
                }
            }

            return $destinos;
        });
    }

    /**
     * Revisa los criterios que llegan del formulario y los devuelve limpios ([['nombre' => 'Examen', 'puntaje' => 5], ...]).
     * Reglas: de 1 a 5 criterios; nombre sin espacios sobrantes, no vacío, de máximo 60 letras y sin repetirse
     * (sin importar mayúsculas: "Examen" y "examen" son el mismo);
     * puntaje entero de 1 a 10 (sin decimales); y suma exactamente 10.
     */
    public function validar(array $criterios): array
    {
        $errores = [];
        $limpios = [];
        $vistos = [];
        $criterios = array_values($criterios);

        foreach ($criterios as $posicion => $criterio) {
            $nombre = trim(preg_replace('/\s+/u', ' ', (string) ($criterio['nombre'] ?? '')));
            $crudo = $criterio['puntaje'] ?? null;
            $puntaje = null;

            if ($nombre === '') {
                $errores["criterios.{$posicion}.nombre"] = 'Escribe el nombre del criterio.';
            } elseif (mb_strlen($nombre) > self::MAXIMO_NOMBRE) {
                $errores["criterios.{$posicion}.nombre"] = 'El nombre admite máximo ' . self::MAXIMO_NOMBRE . ' caracteres.';
            } elseif (isset($vistos[mb_strtolower($nombre)])) {
                $errores["criterios.{$posicion}.nombre"] = "El nombre «{$nombre}» está repetido.";
            } else {
                $vistos[mb_strtolower($nombre)] = true;
            }

            if (is_int($crudo) || (is_string($crudo) && preg_match('/^\d+$/', trim($crudo)))) {
                $puntaje = (int) $crudo;
                if ($puntaje < self::PUNTAJE_MINIMO || $puntaje > self::PUNTAJE_MAXIMO) {
                    $errores["criterios.{$posicion}.puntaje"] = 'El puntaje debe estar entre ' . self::PUNTAJE_MINIMO . ' y ' . self::PUNTAJE_MAXIMO . '.';
                    $puntaje = null;
                }
            } elseif ($crudo === null || $crudo === '') {
                $errores["criterios.{$posicion}.puntaje"] = 'Escribe el puntaje.';
            } else {
                $errores["criterios.{$posicion}.puntaje"] = 'El puntaje debe ser un número entero, sin decimales.';
            }

            $limpios[] = ['nombre' => $nombre, 'puntaje' => $puntaje];
        }

        if ($criterios === []) {
            $errores['criterios'] = 'Agrega al menos un criterio.';
        } elseif (count($criterios) > self::MAXIMO_CRITERIOS) {
            $errores['criterios'] = 'Cada bloque admite máximo ' . self::MAXIMO_CRITERIOS . ' criterios.';
        } elseif ($errores === []) {
            $suma = array_sum(array_column($limpios, 'puntaje'));
            if ($suma !== self::SUMA_BLOQUE) {
                $errores['criterios'] = $suma > self::SUMA_BLOQUE
                    ? 'Te pasas por ' . ($suma - self::SUMA_BLOQUE) . ($suma - self::SUMA_BLOQUE === 1 ? ' punto' : ' puntos') . '. Los criterios deben sumar exactamente ' . self::SUMA_BLOQUE . '.'
                    : 'Faltan ' . (self::SUMA_BLOQUE - $suma) . (self::SUMA_BLOQUE - $suma === 1 ? ' punto' : ' puntos') . '. Los criterios deben sumar exactamente ' . self::SUMA_BLOQUE . '.';
            }
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return $limpios;
    }

    // Si el bloque ya tiene calificaciones, no se puede modificar ni borrar nada de él
    public function exigirBloqueEditable(int $idDocente, int $idMateria, int $idPeriodo, int $bloque): void
    {
        if ($this->bloqueBloqueado($idDocente, $idMateria, $idPeriodo, $bloque)) {
            throw ValidationException::withMessages([
                'criterios' => "Los criterios del bloque {$bloque} ya no se pueden modificar porque ese bloque tiene calificaciones capturadas.",
            ]);
        }
    }

    // Candado por docente dentro de una transacción: evita que se edite un bloque justo mientras otro guardado captura su primera calificación
    // (CapturaCalificacionesService usa el mismo candado). Dura hasta que termina la transacción.
    public function bloquearDocente(int $idDocente): void
    {
        DB::table('docente')->where('id_docente', $idDocente)->lockForUpdate()->first();
    }
}
