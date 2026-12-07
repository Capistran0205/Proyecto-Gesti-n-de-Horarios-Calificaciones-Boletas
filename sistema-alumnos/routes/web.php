<?php

use App\Http\Controllers\Admin\AlumnoController;
use App\Http\Controllers\Admin\AlumnoOpcionController;
use App\Http\Controllers\Admin\ClaseHorarioController;
use App\Http\Controllers\Admin\DisponibilidadDocenteController;
use App\Http\Controllers\Admin\DocenteController;
use App\Http\Controllers\Admin\GrupoAlumnoController;
use App\Http\Controllers\Admin\GrupoController;
use App\Http\Controllers\Admin\HorarioDocenteController;
use App\Http\Controllers\Admin\HorarioGrupoController;
use App\Http\Controllers\Admin\MateriaController;
use App\Http\Controllers\Admin\MateriaDocenteController;
use App\Http\Controllers\Admin\OfertaMateriaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Alumno\BoletaController;
use App\Http\Controllers\Alumno\MiCurriculoController;
use App\Http\Controllers\Alumno\MiHorarioController as MiHorarioAlumnoController;
use App\Http\Controllers\Alumno\MisCalificacionesController;
use App\Http\Controllers\CambioContrasenaController;
use App\Http\Controllers\Docente\CalificacionController;
use App\Http\Controllers\Docente\CriterioEvaluacionController;
use App\Http\Controllers\Docente\DisponibilidadController;
use App\Http\Controllers\Docente\MiHorarioController;
use App\Http\Controllers\Docente\PerfilAcademicoController;
use App\Http\Controllers\PasswordRecoveryController;
use App\Http\Controllers\SuperUsuario\AdministradorController;
use App\Http\Controllers\SuperUsuario\CapacidadGrupoController;
use App\Http\Controllers\SuperUsuario\OfertaCupoController;
use App\Http\Controllers\SuperUsuario\PeriodoEscolarController;
use App\Http\Controllers\SuperUsuario\SalonController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/panel');
// Interfaz de inicio de sesión (usuario no autenticado en el sistema)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'mostrarLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/recuperar', [PasswordRecoveryController::class, 'formulario'])->name('password.request');
    Route::post('/recuperar', [PasswordRecoveryController::class, 'enviar'])->name('password.email');
    Route::get('/restablecer/{token}', [PasswordRecoveryController::class, 'formularioRestablecer'])->name('password.reset');
    Route::post('/restablecer', [PasswordRecoveryController::class, 'restablecer'])->name('password.update');
});

// Panel correspondiente para usuarios autenticados
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Cambio obligatorio de la contraseña temporal (queda fuera de 'cambio.contrasena')
    Route::get('/cambiar-contrasena', [CambioContrasenaController::class, 'mostrar'])->name('contrasena.cambiar');
    Route::put('/cambiar-contrasena', [CambioContrasenaController::class, 'actualizar'])->name('contrasena.actualizar');

    // Todo lo demás exige haber cambiado la contraseña temporal
    Route::middleware('cambio.contrasena')->group(function () {
        Route::get('/panel', fn () => redirect()->route(auth()->user()->rutaPanel()))->name('panel');
        // Rutas asociadas a las funcionalidades para cada tipo de usuario
        // RN-17: cada ruta solo la ve su rol
        Route::get('/superusuario', fn () => view('panel.inicio'))->middleware('rol:0')->name('panel.superusuario');
        Route::get('/administrador', fn () => view('panel.inicio'))->middleware('rol:1')->name('panel.administrador');
        Route::get('/docente', fn () => view('panel.inicio'))->middleware('rol:2')->name('panel.docente');
        Route::get('/alumno', fn () => view('panel.inicio'))->middleware('rol:3')->name('panel.alumno');

        // HU-02: gestión de administradores (solo SuperUsuario)
        Route::middleware('rol:0')
            ->prefix('superusuario/administradores')
            ->name('superusuario.administradores.')
            ->controller(AdministradorController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('crear', 'create')->name('create');
                Route::get('contrasena-temporal', 'contrasena')->name('contrasena'); // antes de {usuario}
                Route::post('/', 'store')->name('store');
                Route::get('{usuario}', 'show')->whereNumber('usuario')->name('show');
                Route::get('{usuario}/editar', 'edit')->whereNumber('usuario')->name('edit');
                Route::put('{usuario}', 'update')->whereNumber('usuario')->name('update');
                Route::patch('{usuario}/baja', 'baja')->whereNumber('usuario')->name('baja');
                Route::patch('{usuario}/reactivar', 'reactivar')->whereNumber('usuario')->name('reactivar');
            });

        // HU-06: capacidad de los grupos (solo SuperUsuario)
        Route::middleware('rol:0')
            ->prefix('superusuario/grupos')
            ->name('superusuario.grupos.')
            ->controller(CapacidadGrupoController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{grupo}/capacidad', 'edit')->whereNumber('grupo')->name('capacidad.edit');
                Route::put('{grupo}/capacidad', 'update')->whereNumber('grupo')->name('capacidad.update');
            });

        // Módulo 2: aulas y periodos escolares (solo SuperUsuario). No se dan de baja ni se eliminan: solo se registran y se editan.
        Route::middleware('rol:0')->prefix('superusuario')->name('superusuario.')->group(function () {
            Route::prefix('aulas')->name('aulas.')->controller(SalonController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('crear', 'create')->name('create'); // antes de {salon}
                Route::post('/', 'store')->name('store');
                Route::get('{salon}/editar', 'edit')->whereNumber('salon')->name('edit');
                Route::put('{salon}', 'update')->whereNumber('salon')->name('update');
            });

            Route::prefix('periodos')->name('periodos.')->controller(PeriodoEscolarController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('crear', 'create')->name('create'); // antes de {periodo}
                Route::post('/', 'store')->name('store');
                Route::get('{periodo}/editar', 'edit')->whereNumber('periodo')->name('edit');
                Route::put('{periodo}', 'update')->whereNumber('periodo')->name('update');
            });

            // Plan 13: cupo de las ofertas de CA y FL (solo el SuperUsuario lo amplía)
            Route::prefix('ofertas')->name('ofertas.')->controller(OfertaCupoController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{oferta}/cupo', 'edit')->whereNumber('oferta')->name('cupo.edit');
                Route::put('{oferta}/cupo', 'update')->whereNumber('oferta')->name('cupo.update');
            });
        });

        Route::middleware('rol:1')->prefix('admin')->name('admin.')->group(function () {
            // Módulo 3: materias (HU-05)
            Route::prefix('materias')->name('materias.')->controller(MateriaController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('crear', 'create')->name('create'); // antes de {materia}
                Route::post('/', 'store')->name('store');
                Route::get('{materia}', 'show')->whereNumber('materia')->name('show');
                Route::get('{materia}/editar', 'edit')->whereNumber('materia')->name('edit');
                Route::put('{materia}', 'update')->whereNumber('materia')->name('update');
                Route::patch('{materia}/baja', 'baja')->whereNumber('materia')->name('baja');
                Route::patch('{materia}/reactivar', 'reactivar')->whereNumber('materia')->name('reactivar');
            });

            // Módulo 5: alumnos (HU-04)
            Route::prefix('alumnos')->name('alumnos.')->controller(AlumnoController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('crear', 'create')->name('create');
                Route::get('contrasena-temporal', 'contrasena')->name('contrasena'); // antes de {alumno}
                Route::post('/', 'store')->name('store');
                Route::get('{alumno}', 'show')->whereNumber('alumno')->name('show');
                Route::get('{alumno}/editar', 'edit')->whereNumber('alumno')->name('edit');
                Route::put('{alumno}', 'update')->whereNumber('alumno')->name('update');
                Route::patch('{alumno}/baja', 'baja')->whereNumber('alumno')->name('baja');
                Route::patch('{alumno}/reactivar', 'reactivar')->whereNumber('alumno')->name('reactivar');
            });

            // Plan 13: el administrador registra o corrige la CA y la FL de un alumno (mientras no tenga calificaciones en ellas)
            Route::controller(AlumnoOpcionController::class)->group(function () {
                Route::get('alumnos/{alumno}/opcion', 'edit')->whereNumber('alumno')->name('alumnos.opcion.edit');
                Route::put('alumnos/{alumno}/opcion', 'update')->whereNumber('alumno')->name('alumnos.opcion.update');
            });

            // Módulo 6: grupos (HU-06) y asignación de alumnos
            Route::prefix('grupos')->name('grupos.')->group(function () {
                Route::controller(GrupoController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('crear', 'create')->name('create'); // antes de {grupo}
                    Route::post('/', 'store')->name('store');
                    Route::get('{grupo}', 'show')->whereNumber('grupo')->name('show');
                    Route::get('{grupo}/editar', 'edit')->whereNumber('grupo')->name('edit');
                    Route::put('{grupo}', 'update')->whereNumber('grupo')->name('update');
                });

                Route::controller(GrupoAlumnoController::class)->group(function () {
                    Route::get('{grupo}/alumnos/asignar', 'create')->whereNumber('grupo')->name('alumnos.create');
                    Route::post('{grupo}/alumnos', 'store')->whereNumber('grupo')->name('alumnos.store');
                    Route::delete('{grupo}/alumnos/{alumno}', 'destroy')->whereNumber(['grupo', 'alumno'])->name('alumnos.destroy');
                });
            });

            // Módulo 7: horarios de los grupos (HU-07 y HU-08) y horario del docente
            Route::prefix('horarios')->name('horarios.')->group(function () {
                Route::get('/', [HorarioGrupoController::class, 'index'])->name('index');
                // Rutas fijas antes de {grupo}
                Route::get('docentes-disponibles', [HorarioDocenteController::class, 'disponibles'])->name('docentes-disponibles');
                Route::get('docentes', [HorarioDocenteController::class, 'index'])->name('docentes.index');
                Route::get('docentes/{docente}', [HorarioDocenteController::class, 'show'])->whereNumber('docente')->name('docentes.show');

                Route::get('{grupo}', [HorarioGrupoController::class, 'edit'])->whereNumber('grupo')->name('edit');
                Route::get('{grupo}/alumno', [HorarioGrupoController::class, 'alumno'])->whereNumber('grupo')->name('alumno');
                // Generación automática del horario (solo grupos de 1.º a 4.º semestre)
                Route::post('{grupo}/generar', [HorarioGrupoController::class, 'generar'])->whereNumber('grupo')->name('generar');
                Route::controller(ClaseHorarioController::class)->group(function () {
                    Route::post('{grupo}/clases', 'store')->whereNumber('grupo')->name('clases.store');
                    Route::put('{grupo}/clases/{clase}', 'update')->whereNumber(['grupo', 'clase'])->name('clases.update');
                    Route::delete('{grupo}/clases/{clase}', 'destroy')->whereNumber(['grupo', 'clase'])->name('clases.destroy');
                });
            });

            // Plan 13: ofertas de Currículum Ampliado y Formación Laboral del periodo (docente, cupo y horario)
            Route::prefix('ofertas')->name('ofertas.')->controller(OfertaMateriaController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('crear', 'create')->name('create'); // antes de {oferta}
                Route::post('/', 'store')->name('store');
                Route::put('{oferta}/docente', 'cambiarDocente')->whereNumber('oferta')->name('docente');
                Route::get('{oferta}/horario', 'horario')->whereNumber('oferta')->name('horario');
                Route::put('{oferta}/horario', 'guardarHorario')->whereNumber('oferta')->name('horario.update');
            });

            // Módulo 4: docentes (HU-03) y su disponibilidad
            Route::prefix('docentes')->name('docentes.')->group(function () {
                Route::controller(DocenteController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('crear', 'create')->name('create');
                    Route::get('contrasena-temporal', 'contrasena')->name('contrasena'); // antes de {docente}
                    Route::post('/', 'store')->name('store');
                    Route::get('{docente}', 'show')->whereNumber('docente')->name('show');
                    Route::get('{docente}/editar', 'edit')->whereNumber('docente')->name('edit');
                    Route::put('{docente}', 'update')->whereNumber('docente')->name('update');
                    Route::patch('{docente}/baja', 'baja')->whereNumber('docente')->name('baja');
                    Route::patch('{docente}/reactivar', 'reactivar')->whereNumber('docente')->name('reactivar');
                });

                Route::controller(DisponibilidadDocenteController::class)->group(function () {
                    Route::get('{docente}/disponibilidad', 'edit')->whereNumber('docente')->name('disponibilidad.edit');
                    Route::put('{docente}/disponibilidad', 'update')->whereNumber('docente')->name('disponibilidad.update');
                });

                // Materias que imparte el docente, elegidas por el administrador cuando haga falta (baja lógica, sin aprobación del docente)
                Route::controller(MateriaDocenteController::class)->group(function () {
                    Route::get('{docente}/materias', 'edit')->whereNumber('docente')->name('materias.edit');
                    Route::put('{docente}/materias', 'update')->whereNumber('docente')->name('materias.update');
                });
            });
        });

        // Módulo 8: consultas del docente (HU-09), solo lectura. Sus grupos y alumnos (HU-10) se integran con el Plan 09
        Route::middleware('rol:2')->prefix('docente')->name('docente.')->group(function () {
            Route::get('horario', [MiHorarioController::class, 'index'])->name('horario.index');

            // Mi perfil académico: el docente elige las materias que puede impartir (sin aprobación)
            Route::get('perfil-academico', [PerfilAcademicoController::class, 'index'])->name('perfil.index');
            Route::put('perfil-academico', [PerfilAcademicoController::class, 'update'])->name('perfil.update');

            // Mi disponibilidad: el docente registra o modifica sus días y horas disponibles (se bloquea si ya tiene clases en el periodo vigente)
            Route::get('disponibilidad', [DisponibilidadController::class, 'edit'])->name('disponibilidad.edit');
            Route::put('disponibilidad', [DisponibilidadController::class, 'update'])->name('disponibilidad.update');

            // Módulo 9: carga y edición de calificaciones por bloque (HU-11)
            // Criterios de evaluación por materia y bloque (Plan 09): se definen antes de calificar
            Route::prefix('calificaciones/criterios')->name('calificaciones.criterios.')->controller(CriterioEvaluacionController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('{materia}/copiar', 'copiar')->whereNumber('materia')->name('copiar');
                Route::get('{materia}/{bloque}', 'edit')->whereNumber('materia')->where('bloque', '[1-3]')->name('edit');
                Route::put('{materia}/{bloque}', 'update')->whereNumber('materia')->where('bloque', '[1-3]')->name('update');
            });

            Route::prefix('calificaciones')->name('calificaciones.')->controller(CalificacionController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                // Captura de una oferta de CA/FL (sin grupo, Plan 13)
                Route::get('oferta/{oferta}/{bloque}', 'editOferta')->whereNumber('oferta')->where('bloque', '[1-3]')->name('oferta.edit');
                Route::put('oferta/{oferta}/{bloque}', 'updateOferta')->whereNumber('oferta')->where('bloque', '[1-3]')->name('oferta.update');
                Route::get('{grupo}/{materia}/{bloque}', 'edit')->whereNumber(['grupo', 'materia'])->where('bloque', '[1-3]')->name('edit');
                Route::put('{grupo}/{materia}/{bloque}', 'update')->whereNumber(['grupo', 'materia'])->where('bloque', '[1-3]')->name('update');
            });
        });

        // Módulo 10: consultas del alumno (HU-12), solo lectura
        Route::middleware('rol:3')->prefix('alumno')->name('alumno.')->group(function () {
            Route::get('horario', [MiHorarioAlumnoController::class, 'index'])->name('horario.index');
            Route::get('calificaciones', [MisCalificacionesController::class, 'index'])->name('calificaciones.index'); // HU-13

            // Plan 13: el alumno elige su currículum ampliado (1.º) o su formación laboral (3.º) y consulta lo que ya tiene
            Route::get('curriculo', [MiCurriculoController::class, 'index'])->name('curriculo.index');
            Route::post('curriculo', [MiCurriculoController::class, 'store'])->name('curriculo.store');

            // Módulo 11: boleta final de semestre en PDF (HU-14)
            Route::get('boleta', [BoletaController::class, 'index'])->name('boleta.index');
            Route::get('boleta/descargar', [BoletaController::class, 'descargar'])->name('boleta.descargar');
        });
    });
});