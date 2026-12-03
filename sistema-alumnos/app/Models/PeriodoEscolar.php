<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

// Clase para representar el PeriodoEscolar dentro del sistema y el acceso a datos del Docker
// Periodo escolar: cada semestre del ciclo (por ejemplo, Enero 2026 - Junio 2026). Los grupos y los horarios pertenecen a un periodo.
// Los periodos no se eliminan: solo se registran y se editan.
class PeriodoEscolar extends Model
{
    // Constante para los meses del año y abarcar periodos descriptivos (Enero 2026 - Junio 2026)
    public const MESES = [
        'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
        'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
    ];

    protected $table = 'periodo_escolar'; // Tabla de la base de datos donde se guardan los periodos

    // Esta tabla no guarda fecha de registro ni de modificación
    public $timestamps = false;

    // Datos que se pueden llenar al registrar o modificar un periodo: el nombre y las fechas de inicio y de fin.
    // El número de identificación (id) lo asigna la base de datos. La base exige que la fecha de fin sea posterior a la de inicio y que el nombre no se repita.
    protected $fillable = ['nombre', 'fecha_inicio', 'fecha_fin'];

    // Las fechas se leen como fechas (no como texto), para poder compararlas y darles formato
    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
        ];
    }

    // Formato que debe tener el nombre del periodo: "Mes Año - Mes Año", por ejemplo "Enero 2026 - Junio 2026".
    // Los meses deben escribirse con la inicial en mayúscula (se distinguen mayúsculas y minúsculas).
    public static function regexNombre(): string
    {
        // Junta los meses en una lista de opciones (Enero o Febrero o Marzo...) para armar el formato permitido
        $meses = implode('|', self::MESES);

        // Formato completo: un mes, un año de 4 números, un guion, otro mes y otro año de 4 números
        return "/^(?:{$meses}) [0-9]{4} - (?:{$meses}) [0-9]{4}$/";
    }

    // Rango corto para encabezados: "Ago 2026 – Ene 2027"
    public function getRangoCortoAttribute(): string
    {
        // Tres primeras letras del mes + año
        $corto = fn ($fecha) => mb_substr(self::MESES[$fecha->month - 1], 0, 3) . ' ' . $fecha->year;

        return $corto($this->fecha_inicio) . ' – ' . $corto($this->fecha_fin);
    }

    // Periodo vigente: el que contiene la fecha de hoy. Si no hay (p. ej. entre
    // periodos), el de fecha de inicio más reciente, que puede ser uno futuro
    public static function vigente(): ?self
    {
        // Fecha de hoy
        $hoy = now()->toDateString();

        // Primero busca el periodo que incluye la fecha de hoy.
        // Si no hay ninguno, toma el que empezó más recientemente (que podría ser uno que todavía no comienza).
        return self::where('fecha_inicio', '<=', $hoy)
            ->where('fecha_fin', '>=', $hoy)
            ->first()
            ?? self::orderByDesc('fecha_inicio')->first();
    }

    // Filtro para encontrar los periodos que se cruzan con un rango de fechas (comparten al menos un día, contando el primero y el último).
    // Sirve para no permitir dos periodos que se empalmen. Se usa así: PeriodoEscolar::traslapados($inicio, $fin)
    public function scopeTraslapados(Builder $consulta, string $inicio, string $fin): Builder
    {
        // Dos rangos se cruzan cuando cada uno empieza antes de que el otro termine
        return $consulta->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $inicio);
    }
}
