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
                                    <a href="{{ route('admin.grupos.grupo.alumnos', [$periodo, $semestre, $grupo]) }}">
                                        <i class="fas fa-user-plus"></i> Asignar alumnos
                                    </a>

                                    <a href="{{ route('admin.horarios.index', ['id_plan' => $grupo->id_plan, 'id_grupo' => $grupo->id_grupo]) }}">
                                        <i class="fas fa-calendar-day"></i> Crear / cargar / guardar horario
                                    </a>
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

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-copy"></i> Plantilla semestral</h2>
                <p>Guarda una plantilla de este semestre ({{ $semestre->numero_semestre }}°) con todos los horarios puestos hasta el momento.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.grupos.semestre.plantilla.guardar', [$periodo, $semestre]) }}" class="form-plan-semestre" style="margin-bottom: 1rem;">
            @csrf
            <div class="filtros">
                <div class="filtro" style="flex:2;">
                    <p class="periodo-nota" style="margin:0;">
                        <i class="fas fa-circle-info"></i>
                        <span>Se guardarán los horarios actuales de todos los grupos de {{ $semestre->numero_semestre }}° semestre ({{ $periodo->nombre }}). El nombre se asigna automáticamente (ej. "Plantilla {{ $periodo->nombre }} {{ $semestre->numero_semestre }}° semestre v1").</span>
                    </p>
                </div>
                <div class="filtro" style="align-self:flex-end;">
                    <button type="submit" class="btn-modulo btn-primario" style="width:100%;">
                        <i class="fas fa-save"></i> Guardar plantilla del semestre
                    </button>
                </div>
            </div>
        </form>

        @if(($plantillasSemestre ?? collect())->isNotEmpty())
            <div class="tabla-wrap">
                <table class="tabla-modulo">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Actualizada</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($plantillasSemestre as $ps)
                            <tr>
                                <td><strong>{{ $ps->nombre }}</strong></td>
                                <td class="texto-sutil">{{ optional($ps->updated_at)->format('d/m/Y H:i') }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.grupos.semestre.plantilla.aplicar', [$periodo, $semestre, $ps]) }}" onsubmit="return confirm('¿Aplicar esta plantilla semestral? Se precargarán los horarios faltantes en los grupos coincidentes del semestre.');">
                                        @csrf
                                        <button type="submit" class="btn-modulo" style="padding:.35rem .7rem;">
                                            <i class="fas fa-upload"></i> Cargar en el semestre
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="texto-sutil" style="margin:0;">Aún no hay plantillas semestrales guardadas para este semestre.</p>
        @endif
    </section>
@endsection
