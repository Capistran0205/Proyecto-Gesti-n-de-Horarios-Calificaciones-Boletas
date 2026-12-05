<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Aula (salón) de la escuela. Sirve para indicar dónde se da cada clase del horario.
// Las aulas no se eliminan ni se dan de baja: solo se registran y se editan.
class Salon extends Model
{
    // Tipos de aula: la normal sirve para cualquier clase; la especial es para laboratorios, talleres, salas de cómputo, etc.
    public const TIPO_NORMAL = 1;
    public const TIPO_ESPECIAL = 2; // laboratorio, taller, cómputo...

    // Nombre que se muestra en pantalla para cada tipo
    public const TIPOS = [
        self::TIPO_NORMAL => 'Aula normal',
        self::TIPO_ESPECIAL => 'Aula especial',
    ];

    // Nombre corto de cada tipo, para etiquetas y opciones ("Normal", "Especial")
    public const TIPOS_CORTOS = [
        self::TIPO_NORMAL => 'Normal',
        self::TIPO_ESPECIAL => 'Especial',
    ];

    // Tabla de la base de datos donde se guardan las aulas
    protected $table = 'salon';

    // De cada aula solo se guarda la fecha en que se registró (no hay fecha de modificación)
    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = null;

    // Datos que se pueden llenar al registrar o modificar un aula: su nombre o número (descripcion), el edificio y el tipo.
    // La base de datos no permite repetir el mismo nombre de aula dentro de un mismo edificio.
    protected $fillable = ['descripcion', 'edificio', 'tipo'];

    // Al leer el tipo de la base de datos, se convierte a número entero
    protected function casts(): array
    {
        return ['tipo' => 'integer'];
    }

    // Da el nombre del tipo en palabras ("Aula normal" o "Aula especial"). Se usa así: $salon->tipo_texto
    public function getTipoTextoAttribute(): string
    {
        return self::TIPOS[$this->tipo] ?? 'Sin tipo';
    }

    // Da el tipo en una sola palabra ("Normal" o "Especial"). Se usa en las etiquetas de las pantallas: $salon->tipo_corto
    public function getTipoCortoAttribute(): string
    {
        return self::TIPOS_CORTOS[$this->tipo] ?? 'Sin tipo';
    }

    // Clases de horario (de cualquier grupo y periodo) que usan esta aula
    public function clases(): HasMany
    {
        return $this->hasMany(DetalleHorarioGrupo::class, 'id_salon');
    }

    // Grupos que tienen esta aula como aula fija (uno por periodo)
    public function grupos(): HasMany
    {
        return $this->hasMany(Grupo::class, 'id_salon');
    }

    // Nombre completo del aula para mensajes y listas, por ejemplo "Edificio A · Aula 101". Se usa así: $salon->etiqueta
    public function getEtiquetaAttribute(): string
    {
        return "{$this->edificio} · {$this->descripcion}";
    }

    // Filtro: solo aulas normales (las que pueden ser el aula fija de un grupo)
    public function scopeNormales(Builder $consulta): Builder
    {
        return $consulta->where('tipo', self::TIPO_NORMAL);
    }

    // Aulas normales que todavía se pueden asignar a un grupo de un periodo: las que ningún grupo de ese periodo tiene como aula fija.
    // Al modificar un grupo se manda su número para que su propia aula siga apareciendo en la lista. Salen ordenadas por edificio y nombre.
    public static function libresParaPeriodo(int $idPeriodo, ?int $idGrupoActual = null): Builder
    {
        return self::normales()
            ->whereNotIn('id', fn ($q) => $q->select('id_salon')
                ->from('grupo')
                ->where('id_periodo', $idPeriodo)
                ->whereNotNull('id_salon')
                ->when($idGrupoActual, fn ($q2) => $q2->where('id', '!=', $idGrupoActual)))
            ->orderBy('edificio')
            ->orderBy('descripcion');
    }

    // Edificios o zonas que se pueden elegir en el formulario: los de config/edificios.php y, además, cualquiera que ya tenga aulas registradas
    // (así una aula existente en un edificio fuera de la lista no se queda sin poder editarse).
    public static function edificios(): array
    {
        $registrados = self::query()->distinct()->orderBy('edificio')->pluck('edificio')->all();

        return array_values(array_unique(array_merge(config('edificios', []), $registrados)));
    }

    // Filtro para el buscador de aulas: busca el texto en el nombre del aula o en el edificio, sin importar mayúsculas o minúsculas
    public function scopeBuscar(Builder $consulta, string $texto): Builder
    {
        return $consulta->where(fn ($q) => $q
            ->where('descripcion', 'ilike', "%{$texto}%")
            ->orWhere('edificio', 'ilike', "%{$texto}%"));
    }
}
