<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Especialidad que el alumno cursa desde 5.º semestre
// También se usa en las materias de especialidad y en los grupos de 5.º y 6.º semestre
class Especialidad extends Model
{
    protected $table = 'especialidad'; // Tabla de la base de datos donde se guardan las especialidades

    // Solo se guarda la fecha en que se registró la especialidad (columna "fecha_registro")
    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = null;  // Sin fecha de modificación: las especialidades se cargan una sola vez (con un seeder) y no se editan desde el sistema

    protected $fillable = ['descripcion']; // Dato que se puede llenar: el nombre de la especialidad (por ejemplo, "Dibujo")
}
