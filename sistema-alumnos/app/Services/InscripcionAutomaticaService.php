<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\AlumnoMateria;
use App\Models\OfertaMateria;
use App\Models\OpcionCaFl;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Inscripción automática en las ofertas de CA/FL (Plan 13, RN-CAFL-05 y 06).
 * Al abrir una oferta, inscribe a todos los alumnos activos del semestre de su materia que tienen esa opción.
 * No se rechaza por cupo (solo se avisa en el listado de ofertas) y se puede repetir sin duplicar (ON CONFLICT DO NOTHING).
 */
class InscripcionAutomaticaService
{
    // Inscribe en la oferta a los alumnos que le corresponden. Devuelve cuántos se inscribieron en esta llamada.
    public function inscribirEnOferta(OfertaMateria $oferta): int
    {
        $materia = $oferta->materia;

        // La opción del alumno se lee de la columna de su tipo: id_opcion_ca (CA) o id_opcion_fl (FL)
        $columnaOpcion = $materia->tipo === OpcionCaFl::TIPO_CA ? 'a.id_opcion_ca' : 'a.id_opcion_fl';

        $alumnos = DB::table('alumno as a')
            ->join('usuario as u', 'u.id', '=', 'a.id_alumno')
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->where('a.semestre', $materia->semestre)
            ->where($columnaOpcion, $materia->id_opcion)
            ->select('a.id_alumno', DB::raw((int) $oferta->id_periodo), DB::raw((int) $oferta->id_materia));

        return DB::table('alumno_materia')->insertOrIgnoreUsing(['id_alumno', 'id_periodo', 'id_materia'], $alumnos);
    }

    /**
     * Inscribe a un solo alumno en la oferta de su opción (CA o FL) del periodo, si existe para su semestre.
     * La usa la corrección del administrador. Devuelve la oferta en la que quedó inscrito, o null si no tiene
     * opción de ese tipo o su opción no tiene oferta abierta en ese periodo. Se puede repetir sin duplicar.
     */
    public function inscribirAlumno(Alumno $alumno, int $tipo, int $idPeriodo): ?OfertaMateria
    {
        $idOpcion = $tipo === OpcionCaFl::TIPO_CA ? $alumno->id_opcion_ca : $alumno->id_opcion_fl;

        if ($idOpcion === null) {
            return null;
        }

        $oferta = OfertaMateria::delPeriodo($idPeriodo)
            ->whereHas('materia', fn ($q) => $q->where('id_opcion', $idOpcion)->where('semestre', $alumno->semestre))
            ->first();

        if ($oferta) {
            AlumnoMateria::firstOrCreate(['id_alumno' => $alumno->id_alumno, 'id_periodo' => $idPeriodo, 'id_materia' => $oferta->id_materia]);
        }

        return $oferta;
    }
}
