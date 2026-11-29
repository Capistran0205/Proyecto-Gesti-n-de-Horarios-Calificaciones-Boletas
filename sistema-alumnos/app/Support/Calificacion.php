<?php

namespace App\Support;

/**
 * Reglas de calificaciones (Planes 09, 10 y 11). Clase estática y sin estado.
 * Escala 5 a 10 con un solo decimal; solo números (sin NP, "A" ni "N/A").
 *
 * Toda la aritmética se hace en décimas (enteros) para evitar errores de coma flotante:
 * 8.1 se maneja como 81. La final y el promedio general se redondean a un decimal (half up).
 */
class Calificacion
{
    public const MINIMA = 5;
    public const MAXIMA = 10;
    public const MINIMO_APROBATORIO = 6;
    public const BLOQUES = [1, 2, 3];

    // Valor a décimas enteras: 8.1 => 81. Lo capturado tiene un decimal, así que la conversión es exacta.
    private static function aDecimas(float|string|int $valor): int
    {
        return (int) round(((float) $valor) * 10);
    }

    private static function deDecimas(int $decimas): float
    {
        return $decimas / 10;
    }

    // Aprobatoria: 6.0 o más. Se evalúa sobre el valor a un decimal, que es el que ve la persona.
    public static function esAprobatoria(float $valor): bool
    {
        return self::aDecimas($valor) >= self::MINIMO_APROBATORIO * 10;
    }

    // Valor con un decimal ("8.1"); "—" si es nulo
    public static function formato(?float $valor): string
    {
        return $valor === null ? '—' : number_format(self::aDecimas($valor) / 10, 1, '.', '');
    }

    /**
     * Final = (b1 + b2 + b3) / 3, redondeada a un decimal (half up). Solo si están los tres bloques; si no, null.
     * Recibe [1 => x, 2 => y, 3 => z]; un bloque ausente o nulo cuenta como faltante.
     */
    public static function final(array $bloques): ?float
    {
        $sumaDecimas = 0;

        foreach (self::BLOQUES as $bloque) {
            if (! isset($bloques[$bloque])) {
                return null;
            }
            $sumaDecimas += self::aDecimas($bloques[$bloque]);
        }

        // round(sumaDecimas / 3) half up, solo con enteros
        return self::deDecimas(intdiv(2 * $sumaDecimas + 3, 6));
    }

    /**
     * Promedio general = promedio de las finales de las materias (las ya redondeadas, las que ve la persona),
     * redondeado a un decimal (half up). Una final nula se ignora; si no queda ninguna, null.
     * La boleta (Plan 11) solo lo pide cuando todas las materias tienen final.
     */
    public static function promedioGeneral(array $finales): ?float
    {
        $decimas = array_map(
            fn ($final) => self::aDecimas($final),
            array_filter($finales, fn ($final) => $final !== null)
        );

        $cantidad = count($decimas);

        if ($cantidad === 0) {
            return null;
        }

        return self::deDecimas(intdiv(2 * array_sum($decimas) + $cantidad, 2 * $cantidad));
    }
}
