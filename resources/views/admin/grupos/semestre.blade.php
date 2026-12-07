@extends('layouts.modulo')

@section('content')
    <a href="{{ route('admin.grupos.periodo', $periodo) }}" class="btn-volver">
        <i class="fas fa-arrow-left"></i> Volver a {{ $periodo->nombre }}
    </a>

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-users-rectangle"></i> {{ $semestre->nombreCompleto() }}</h2>
                <p>Define el plan de estudios compartido y administra el horario de los grupos precargados.</p>
            </div>
            <span class="estado estado-activo">
                <i class="fas fa-layer-group"></i> {{ $grupos->count() }} grupo(s)
            </span>
        </div>

        <form method="POST" action="{{ route('admin.grupos.semestre.plan', [$periodo, $semestre]) }}" class="form-plan-semestre">
            @csrf
            @method('PUT')

            <div class="filtros">
                <div class="filtro">
                    <label for="id_plan">Plan de estudios del semestre</label>
                    <select id="id_plan" name="id_plan" required>
                        <option value="">Selecciona el plan</option>
                        @foreach ($planes as $id => $nombre)
                            <option value="{{ $id }}" @selected((string) old('id_plan', $idPlanCompartido) === (string) $id)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="filtro">
                    <button type="submit" class="btn-modulo btn-primario" style="width: 100%;">
                        <i class="fas fa-floppy-disk"></i> Guardar plan del semestre
                    </button>
                </div>
            </div>

            <p class="periodo-nota">
                <i class="fas fa-circle-info"></i>
                <span>El plan seleccionado se aplica a todos los grupos del semestre. Los grupos, su nombre y su especialidad no se pueden modificar ni eliminar.</span>
            </p>
        </form>
    </section>

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-table-list"></i> Grupos precargados</h2>
                <p>Desde aquí puedes crear, cargar y guardar el horario de cada grupo.</p>
            </div>
        </div>

        <div class="tabla-wrap">
            <table class="tabla-modulo">
                <thead>
                    <tr>
                        <th>Grupo</th>
                        <th>Especialidad</th>
                        <th>Alumnos</th>
                        <th>Horario</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($grupos as $grupo)
                        <tr>
                            <td>
                                <strong>{{ $grupo->nombre }}{{ $grupo->area ? '-'.$grupo->area->nombre : '' }}</strong>
                            </td>
                            <td class="texto-sutil">
                                {{ $grupo->area?->nombre ?? 'Tronco común' }}
                            </td>
                            <td>{{ $grupo->alumnos_count }}</td>
                            <td>
                                @if ($grupo->clases_count > 0)
                                    <span class="estado estado-activo">{{ $grupo->clases_count }} clase(s)</span>
                                @else
                                    <span class="estado estado-inactivo">Sin horario</span>
                                @endif
                            </td>
                            <td>
                                <div class="acciones">
                                    <a href="{{ route('admin.horarios.index', ['id_plan' => $grupo->id_plan, 'id_grupo' => $grupo->id_grupo]) }}">
                                        <i class="fas fa-calendar-day"></i> Crear / cargar / guardar horario
                                    </a>

                                    @if ($plantillasPorGrupo[$grupo->id_grupo] ?? false)
                                        <form method="POST" action="{{ route('admin.grupos.grupo.plantilla', [$periodo, $semestre, $grupo]) }}">
                                            @csrf
                                            <button type="submit"><i class="fas fa-bookmark"></i> Cargar plantilla</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="vacio">No hay grupos en este semestre.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
