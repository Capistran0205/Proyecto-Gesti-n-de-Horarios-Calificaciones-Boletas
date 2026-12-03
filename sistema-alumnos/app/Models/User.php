<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// Clase para representar los usuarios dentro del sistema y el acceso a datos del docker
class User extends Authenticatable
{
    use Notifiable;
    // Constantes para identificar a los 4 usuarios que maneja el sistema
    public const ROL_SUPERUSUARIO = 0;
    public const ROL_ADMINISTRADOR = 1;
    public const ROL_DOCENTE = 2;
    public const ROL_ALUMNO = 3; // Rol 3: estudiantes de la escuela

    // Nombre y apellidos: solo letras (con acentos) separadas por un espacio
    public const REGEX_NOMBRE_PERSONA = '/^[\p{L}\p{M}]+(?: [\p{L}\p{M}]+)*$/u';

    public const ESTADO_BAJA = 0;
    public const ESTADO_ACTIVO = 1;

    // Asociación de los números de roles con su descripción
    public const ROLES = [
        self::ROL_SUPERUSUARIO => 'SuperUsuario',
        self::ROL_ADMINISTRADOR => 'Administrador',
        self::ROL_DOCENTE => 'Docente',
        self::ROL_ALUMNO => 'Alumno',
    ];

    // Rutas de direccionamiento por cada rol
    private const RUTAS_PANEL = [
        0 => 'panel.superusuario',
        1 => 'panel.administrador',
        2 => 'panel.docente',
        3 => 'panel.alumno', // El alumno entra a su panel, donde consulta su horario
    ];

    protected $table = 'usuario'; // Tabla de postgre en el contenedor
    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';
    // Columnas de la tabla
    protected $fillable = [
        'nombre', 'apellido_pat', 'apellido_mat', 'rol',
        'usuario', 'correo_electronico', 'contrasena', 'estado', 'cambio_contrasena_ini',
    ];
    // Columna oculta
    protected $hidden = ['contrasena'];

    protected function casts(): array
    {
        return [
            'contrasena' => 'hashed', // Para que usar el método getAuthPassword()
            'estado' => 'integer',
            'cambio_contrasena_ini' => 'boolean',
        ];
    }

    public function nombreRol(): string
    {
        return self::ROLES[$this->rol] ?? 'Sin rol';
    }

    public function rutaPanel(): string
    {
        return self::RUTAS_PANEL[$this->rol];
    }
    // Construir el nombre completo
    public function nombreCompleto(): string
    {
        return trim("{$this->nombre} {$this->apellido_pat} {$this->apellido_mat}");
    }

    // Permite usar $usuario->nombre_completo
    public function getNombreCompletoAttribute(): string
    {
        return $this->nombreCompleto();
    }

    // Funciones para redirección de perfil con su respectiva tabla hija, administrador, docente y alumno
    public function administrador(): HasOne
    {
        return $this->hasOne(Administrador::class, 'id_admin'); // recibe el modelo relacionado y la llave foránea que está en la tabla hija
    }

    public function docente(): HasOne
    {
        return $this->hasOne(Docente::class, 'id_docente');
    }

    // Datos propios del alumno (CURP, NSS, semestre y especialidad), guardados en la tabla "alumno".
    // Solo existen si el usuario tiene rol de alumno
    public function alumno(): HasOne
    {
        return $this->hasOne(Alumno::class, 'id_alumno');
    }

    // Funciones para construir las consultas y aplicar la condición según el rol del usuario
    public function scopeAdministradores(Builder $consulta): Builder
    {
        return $consulta->where('rol', self::ROL_ADMINISTRADOR);
    }

    public function scopeDocentes(Builder $consulta): Builder
    {
        return $consulta->where('rol', self::ROL_DOCENTE);
    }

    // Filtro para obtener únicamente a los usuarios con rol de alumno (lo usa el listado de alumnos)
    public function scopeAlumnos(Builder $consulta): Builder
    {
        return $consulta->where('rol', self::ROL_ALUMNO);
    }
    // Función para construir la consulta con la condición de solo usuarios activar
    public function scopeActivos(Builder $consulta): Builder
    {
        return $consulta->where('estado', self::ESTADO_ACTIVO);
    }

    // Contraseña provisional que se le entrega al alumno al registrarlo (también se usa con docentes y administradores).
    // El alumno deberá cambiarla la primera vez que entre al sistema
    // Sin caracteres ambiguos (0 O o 1 l I). Se guarda hasheada por el cast 'hashed'.
    public static function generarContrasenaTemporal(int $longitud = 10): string
    {
        $caracteres = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $maximo = strlen($caracteres) - 1;
        $contrasena = '';

        for ($i = 0; $i < max($longitud, 8); $i++) {
            $contrasena .= $caracteres[random_int(0, $maximo)];
        }

        return $contrasena;
    }

    public function getAuthPassword()
    {
        return $this->contrasena;
    }

    public function getAuthPasswordName()
    {
        return 'contrasena'; // Columna de la tabla contraseña para iniciar sesión
    }

    public function getEmailForPasswordReset()
    {
        return $this->correo_electronico;
    }

    public function routeNotificationForMail()
    {
        return $this->correo_electronico;
    }

    public function getRememberTokenName()
    {
        return '';
    }
}