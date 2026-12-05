<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Opción de Currículum Ampliado (CA) o de Formación Laboral (FL): Básquetbol varonil, Diseño gráfico... (Plan 13).
 * El alumno elige una CA en 1.º y una FL en 3.º, y las conserva toda su estancia. Cada opción tiene una materia
 * por semestre en que se cursa (materia.id_opcion). El catálogo lo carga CatalogoCaFlSeeder.
 */
class OpcionCaFl extends Model
{
    // Mismos valores que materia.tipo
    public const TIPO_CA = Materia::TIPO_CURRICULUM_AMPLIADO;
    public const TIPO_FL = Materia::TIPO_FORMACION_LABORAL;

    public const TIPOS = [
        self::TIPO_CA => 'Currículum ampliado',
        self::TIPO_FL => 'Formación laboral',
    ];

    // Siglas para pantallas y mensajes
    public const SIGLAS = [
        self::TIPO_CA => 'CA',
        self::TIPO_FL => 'FL',
    ];

    // Semestres en que cada tipo tiene materia: la CA se elige en 1.º y se cursa en 1.º y 2.º; la FL de 3.º a 6.º
    public const SEMESTRES = [
        self::TIPO_CA => [1, 2],
        self::TIPO_FL => [3, 4, 5, 6],
    ];

    protected $table = 'opcion_ca_fl';

    // La tabla no guarda fechas
    public $timestamps = false;

    protected $fillable = ['tipo', 'nombre'];

    protected function casts(): array
    {
        return ['tipo' => 'integer'];
    }

    // Materias de la opción (una por semestre)
    public function materias(): HasMany
    {
        return $this->hasMany(Materia::class, 'id_opcion');
    }

    // Etiqueta legible: $opcion->tipo_texto ("Currículum ampliado") y $opcion->siglas ("CA")
    public function getTipoTextoAttribute(): string
    {
        return self::TIPOS[$this->tipo] ?? 'Sin tipo';
    }

    public function getSiglasAttribute(): string
    {
        return self::SIGLAS[$this->tipo] ?? '';
    }

    // Tipo de opción (CA o FL) que se cursa en un semestre; null si ninguno (no pasa: CA 1.º-2.º y FL 3.º-6.º)
    public static function tipoDelSemestre(int $semestre): ?int
    {
        foreach (self::SEMESTRES as $tipo => $semestres) {
            if (in_array($semestre, $semestres, true)) {
                return $tipo;
            }
        }

        return null;
    }

    // Filtro: opciones de un tipo (CA o FL), ordenadas por nombre
    public function scopeDelTipo(Builder $consulta, int $tipo): Builder
    {
        return $consulta->where('tipo', $tipo)->orderBy('nombre');
    }
}
