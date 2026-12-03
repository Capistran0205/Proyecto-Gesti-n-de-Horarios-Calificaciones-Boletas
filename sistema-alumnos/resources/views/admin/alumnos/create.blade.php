@extends('layouts.panel')

@section('titulo', 'Nuevo alumno')
@section('titulo-errores', 'No se pudo registrar al alumno')

@section('contenido')
{{-- Formulario para registrar un alumno nuevo. Al pulsar "Registrar" se crea su cuenta de acceso y sus datos de alumno. Los datos que lleva la pantalla (semestre, especialidad y contraseña) se explican dentro del bloque x-data --}}
<form method="POST" action="{{ route('admin.alumnos.store') }}" class="formulario-tarjeta" novalidate
      x-data="{
          // Semestre y especialidad elegidos; si el formulario tuvo errores, se recupera lo que la persona ya había escrito
          semestre: @js((string) old('semestre', '')),
          especialidad: @js((string) old('id_especialidad', '')),
          // Contraseña temporal que propone el sistema (se puede cambiar a mano o con el botón Generar otra)
          contrasena: @js($contrasenaTemporal),
          // La especialidad solo se pide desde 5.º semestre
          requiereEspecialidad() { return Number(this.semestre) >= 5; },
          // Botón Generar otra: pide una contraseña temporal nueva al sistema sin recargar la pantalla
          async generarOtra() {
              try {
                  const respuesta = await fetch(@js(route('admin.alumnos.contrasena')), { headers: { 'Accept': 'application/json' } });
                  this.contrasena = (await respuesta.json()).contrasena;
              } catch (error) {
                  // Si falla la consulta se conserva la contraseña actual
              }
          }
      }">
    @csrf
    <h1>Nuevo alumno</h1>

    {{-- Campos del formulario: nombre, matrícula, contraseña temporal, semestre, especialidad, correo, NSS y CURP (están en _form.blade.php) --}}
    @include('admin.alumnos._form', ['modo' => 'crear'])

    {{-- Recordatorios para quien registra: qué datos no pueden repetirse, que la matrícula no se cambia después y que registrar no inscribe al alumno en un grupo --}}
    <p class="ayuda">La matrícula, el correo y la CURP deben ser únicos: no pueden repetirse con los de otro alumno. El área de especialidad se asigna desde 5.º semestre.</p>
    <p class="ayuda">La matrícula será su acceso con la contraseña temporal y no se podrá modificar. Registrar al alumno no lo inscribe a un grupo.</p>

    {{-- Botones: "Cancelar" regresa al listado sin guardar; "Registrar" guarda al alumno --}}
    <div class="formulario-acciones">
        <a href="{{ route('admin.alumnos.index') }}" class="btn btn-borde">Cancelar</a>
        <button type="submit" class="btn btn-primario">Registrar</button>
    </div>
</form>
@endsection