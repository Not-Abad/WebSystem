@extends('layouts.modulo')

{-- Vista: resources/views/admin/alumnos/edit.blade.php. Muestra la interfaz de este m?dulo y sus datos asociados. --}
@section('content')
    {{-- Edición de alumno: reutiliza el formulario compartido con el alta. --}}
    <a href="{{ route('admin.alumnos.index') }}" class="btn-volver">
        <i class="fas fa-arrow-left"></i> Volver a alumnos
    </a>

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-user-pen"></i> Editar alumno</h2>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.alumnos.update', $alumno) }}">
            @csrf
            @method('PUT')
            {{-- Valor oculto que asegura el envío de "inactivo" cuando la casilla de cuenta activa no se marca. --}}
            <input type="hidden" name="is_active" value="0">

            @include('admin.alumnos._form')

            <div class="form-acciones">
                <button type="submit" class="btn-modulo btn-primario">
                    <i class="fas fa-floppy-disk"></i> Guardar cambios
                </button>
                <a href="{{ route('admin.alumnos.index') }}" class="btn-modulo btn-secundario">Cancelar</a>
            </div>
        </form>
    </section>
@endsection
