<?php

namespace App\Support;

/**
 * Reglas de las calificaciones: las usan la captura del docente, la consulta del alumno y la boleta.
 * Es una clase de apoyo: no se crea ningún objeto, se usa directo (por ejemplo, Calificacion::formato(8.1)).
 * Escala de 5 a 10 con un solo decimal; solo números (no se aceptan NP, "A" ni "N/A").
 *
 * Para evitar errores de redondeo con decimales, las cuentas se hacen en décimas (números enteros): 8.1 se maneja como 81.
 * La final y el promedio general se redondean a un decimal (si lo que sobra es la mitad o más, sube; si no, baja).
 */
class Calificacion
{
    // Calificación más baja que se puede capturar.
    public const MINIMA = 5;
    // Calificación más alta que se puede capturar.
    public const MAXIMA = 10;
    // Con 6 o más se aprueba; menos de 6 es no aprobatoria (se marca en rojo).
    public const MINIMO_APROBATORIO = 6;
    // Los tres parciales (bloques) de cada semestre.
    public const BLOQUES = [1, 2, 3];

    // Convierte la calificación a décimas enteras: 8.1 pasa a 81. Como lo capturado tiene un solo decimal, la conversión es exacta.
    private static function aDecimas(float|string|int $valor): int
    {
        return (int) round(((float) $valor) * 10);
    }

    // Regresa de décimas a calificación normal: 81 pasa a 8.1.
    private static function deDecimas(int $decimas): float
    {
        return $decimas / 10;
    }

    // Dice si la calificación aprueba (6.0 o más). Se revisa el valor con un decimal, que es el que ve la persona
    // (por ejemplo, 5.96 se ve como 6.0 y cuenta como aprobatoria).
    public static function esAprobatoria(float $valor): bool
    {
        return self::aDecimas($valor) >= self::MINIMO_APROBATORIO * 10;
    }

    // Escribe la calificación con un decimal ("8.1", o "8.0" si es entera); si no hay calificación (nula), devuelve "—".
    public static function formato(?float $valor): string
    {
        return $valor === null ? '—' : number_format(self::aDecimas($valor) / 10, 1, '.', '');
    }

    /**
     * Calificación de un bloque a partir de los puntos que el alumno obtuvo en cada criterio (Plan 09).
     * Recibe la lista de puntos (con un decimal). Devuelve [suma, calificación, piso]:
     * la suma tal cual; la calificación, que es la suma pero nunca menor a 5 (MINIMA); y si se aplicó el piso (suma menor a 5).
     * Ejemplo: 4.5 + 3.8 + 1 da suma 9.3 y calificación 9.3; 1.2 + 0.8 + 0 da suma 2.0, calificación 5.0 y piso verdadero.
     */
    public static function deCriterios(array $puntos): array
    {
        $sumaDecimas = array_sum(array_map(fn ($punto) => self::aDecimas($punto), $puntos));
        $piso = $sumaDecimas < self::MINIMA * 10;
        $calificacionDecimas = min(max($sumaDecimas, self::MINIMA * 10), self::MAXIMA * 10);

        return [
            'suma' => self::deDecimas($sumaDecimas),
            'calificacion' => self::deDecimas($calificacionDecimas),
            'piso' => $piso,
        ];
    }

    /**
     * Calificación final de la materia: el promedio de los tres parciales (la suma entre 3), redondeado a un decimal.
     * Solo se calcula si están los tres parciales; si falta alguno, devuelve null (vacío).
     * Recibe la lista [1 => parcial 1, 2 => parcial 2, 3 => parcial 3]; un parcial ausente o nulo cuenta como faltante.
     */
    public static function final(array $bloques): ?float
    {
        $sumaDecimas = 0;

        // Se suman los tres parciales (en décimas). Si falta alguno, no hay final.
        foreach (self::BLOQUES as $bloque) {
            if (! isset($bloques[$bloque])) {
                return null;
            }
            $sumaDecimas += self::aDecimas($bloques[$bloque]);
        }

        // Se divide entre 3 y se redondea al décimo más cercano (si lo que sobra es la mitad o más, sube).
        // Se hace solo con números enteros para no tener errores de decimales.
        return self::deDecimas(intdiv(2 * $sumaDecimas + 3, 6));
    }

    /**
     * Promedio general del alumno: el promedio de las finales de sus materias (ya redondeadas, tal como las ve la persona),
     * redondeado a un decimal. Una final vacía (null) se ignora; si no queda ninguna, devuelve null.
     * La boleta solo lo pide cuando todas las materias ya tienen final.
     */
    public static function promedioGeneral(array $finales): ?float
    {
        // Se quitan las finales vacías y el resto se pasa a décimas.
        $decimas = array_map(
            fn ($final) => self::aDecimas($final),
            array_filter($finales, fn ($final) => $final !== null)
        );

        // Cuántas materias entran en el promedio.
        $cantidad = count($decimas);

        // Sin ninguna final no hay promedio.
        if ($cantidad === 0) {
            return null;
        }

        // Suma entre la cantidad de materias, redondeado al décimo más cercano (si lo que sobra es la mitad o más, sube).
        return self::deDecimas(intdiv(2 * array_sum($decimas) + $cantidad, 2 * $cantidad));
    }
}
