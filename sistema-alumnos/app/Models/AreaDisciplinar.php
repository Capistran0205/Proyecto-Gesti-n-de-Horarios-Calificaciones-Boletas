<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Área a la que pertenece cada materia y de la que se derivan las áreas del docente
class AreaDisciplinar extends Model
{
    protected $table = 'area_disciplinar'; // Tabla de postgres

    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = null; // Ya que para el alcance de este proyecto registrar el area_disciplinar de una materia queda fuera de alcance de este proyecto

    protected $fillable = ['descripcion']; // Campo para mostrar la descripción del área disciplinar
}
