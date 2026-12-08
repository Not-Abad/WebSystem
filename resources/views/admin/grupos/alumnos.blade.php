@extends('layouts.modulo')

@section('content')
    <a href="{{ route('admin.grupos.semestre', [$periodo, $semestre]) }}" class="btn-volver">
        <i class="fas fa-arrow-left"></i> Volver a {{ $semestre->nombreCompleto() }}
    </a>

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-users"></i> {{ $grupo->etiqueta() }}</h2>
                <p>
                    {{ $semestre->nombreCompleto() }} ·
                    {{ $grupo->area?->nombre ?? 'Tronco común' }} ·
                    {{ $grupo->plan?->nombre ?? 'Sin plan' }}
                </p>
            </div>
            <span class="estado estado-activo">
                <i class="fas fa-user-check"></i> {{ $miembros->count() }} de {{ $grupo->cupo_maximo ?? 0 }} alumno(s)
            </span>
        </div>

        <div class="periodo-nota">
            <i class="fas fa-circle-info"></i>
            <span>
                Solo se pueden asignar alumnos preinscritos o activos, con cuenta activa, del
                {{ $semestre->nombreCompleto() }}. Un alumno no puede pertenecer a dos grupos ni a
                dos semestres diferentes. Quedan {{ $lugaresDisponibles }} lugar(es) disponible(s).
            </span>
        </div>

        <div class="tabla-wrap">
            <table class="tabla-modulo">
                <thead>
                    <tr>
                        <th>Alumno</th>
                        <th>Usuario</th>
                        <th>Promedio</th>
                        <th>Estatus</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($miembros as $alumno)
                        <tr>
                            <td>
                                <strong>{{ $alumno->nombreCompleto() }}</strong>
                            </td>
                            <td class="texto-sutil">{{ $alumno->usuario?->username ?? '—' }}</td>
                            <td>{{ number_format((float) $alumno->promedio_general, 1) }}</td>
                            <td>
                                <span class="estado estado-activo">{{ $alumno->estado?->nombre ?? '—' }}</span>
                            </td>
                            <td>
                                <div class="acciones">
                                    <form method="POST"
                                          action="{{ route('admin.grupos.grupo.alumnos.quitar', [$periodo, $semestre, $grupo, $alumno]) }}"
                                          onsubmit="return confirm('¿Quitar a {{ $alumno->nombre }} {{ $alumno->apellido_paterno }} de este grupo?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"><i class="fas fa-user-minus"></i> Quitar del grupo</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="vacio">Este grupo todavía no tiene alumnos asignados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-user-plus"></i> Asignar alumnos disponibles</h2>
                <p>Alumnos del {{ $semestre->nombreCompleto() }} que aún no tienen grupo.</p>
            </div>
            <span class="estado estado-inactivo">
                <i class="fas fa-list-check"></i> {{ $disponibles->count() }} disponible(s)
            </span>
        </div>

        <form method="GET" action="{{ route('admin.grupos.grupo.alumnos', [$periodo, $semestre, $grupo]) }}" class="filtros-modulo" style="margin-bottom: 1rem;">
            <div class="filtros-grid">
                <div class="form-campo">
                    <label for="q">Buscar alumno</label>
                    <input type="text" id="q" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="Nombre, apellido, CURP, usuario o correo">
                </div>
                <div class="form-campo">
                    <label for="promedio_min">Promedio mínimo</label>
                    <input type="number" id="promedio_min" name="promedio_min" min="0" max="10" step="0.1" value="{{ $filtros['promedio_min'] ?? '' }}" placeholder="Ej. 8.0">
                </div>
                <div class="form-campo">
                    <label for="promedio_max">Promedio máximo</label>
                    <input type="number" id="promedio_max" name="promedio_max" min="0" max="10" step="0.1" value="{{ $filtros['promedio_max'] ?? '' }}" placeholder="Ej. 10">
                </div>
            </div>
            <div class="filtros-acciones">
                <button type="submit" class="btn-modulo btn-primario">
                    <i class="fas fa-search"></i> Buscar
                </button>
                <a href="{{ route('admin.grupos.grupo.alumnos', [$periodo, $semestre, $grupo]) }}" class="btn-modulo btn-secundario">
                    <i class="fas fa-eraser"></i> Limpiar
                </a>
            </div>
        </form>

        @if ($disponibles->isEmpty())
            <p class="vacio">
                No hay alumnos disponibles con esos criterios. Solo se muestran alumnos del {{ $semestre->nombreCompleto() }} que estén preinscritos o activos, con cuenta activa y sin grupo.
            </p>
        @else
            <form method="POST" action="{{ route('admin.grupos.grupo.alumnos.asignar', [$periodo, $semestre, $grupo]) }}">
                @csrf

                <div class="alumnos-check-grid">
                    @foreach ($disponibles as $alumno)
                        <label class="form-campo-check">
                            <input type="checkbox" name="alumnos[]" value="{{ $alumno->id_alumno }}"
                                   @checked(in_array($alumno->id_alumno, (array) old('alumnos', []), false))>
                            <span>
                                {{ $alumno->nombreCompleto() }}
                                <small class="texto-sutil">
                                    {{ $alumno->usuario?->username ?? 'sin usuario' }} ·
                                    {{ $alumno->estado?->nombre ?? 'sin estatus' }} ·
                                    Promedio: {{ number_format((float) $alumno->promedio_general, 1) }}
                                </small>
                            </span>
                        </label>
                    @endforeach
                </div>

                <div class="form-acciones">
                    <button type="submit" class="btn-modulo btn-primario">
                        <i class="fas fa-user-plus"></i> Asignar seleccionados
                    </button>
                </div>
            </form>
        @endif
    </section>
@endsection
