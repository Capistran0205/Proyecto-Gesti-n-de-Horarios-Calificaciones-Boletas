<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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

    // Filtro para el buscador de aulas: busca el texto en el nombre del aula o en el edificio, sin importar mayúsculas o minúsculas
    public function scopeBuscar(Builder $consulta, string $texto): Builder
    {
        return $consulta->where(fn ($q) => $q
            ->where('descripcion', 'ilike', "%{$texto}%")
            ->orWhere('edificio', 'ilike', "%{$texto}%"));
    }
}
