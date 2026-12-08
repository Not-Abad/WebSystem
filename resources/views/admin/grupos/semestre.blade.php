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

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-copy"></i> Plantilla global del periodo</h2>
                <p>Guarda una plantilla de los 3 semestres del periodo con todos los horarios puestos hasta el momento. Cada grupo conserva su propia plantilla por separado.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.grupos.periodo.plantilla.guardar', $periodo) }}" class="form-plan-semestre" style="margin-bottom: 1rem;">
            @csrf
            <div class="filtros">
                <div class="filtro" style="flex:2;">
                    <label for="nombre_plantilla_periodo">Nombre de la plantilla global</label>
                    <input type="text" id="nombre_plantilla_periodo" name="nombre_plantilla_periodo" maxlength="120" placeholder="Ej. Plantilla {{ $periodo->nombre }} completa">
                </div>
                <div class="filtro" style="align-self:flex-end;">
                    <button type="submit" class="btn-modulo btn-primario" style="width:100%;">
                        <i class="fas fa-save"></i> Guardar plantilla del periodo completo
                    </button>
                </div>
            </div>
            <p class="periodo-nota">
                <i class="fas fa-circle-info"></i>
                <span>Se guardarán los horarios actuales de todos los grupos de los 3 semestres de {{ $periodo->nombre }}.</span>
            </p>
        </form>

        @if(($plantillasPeriodo ?? collect())->isNotEmpty())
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
                        @foreach($plantillasPeriodo as $pp)
                            <tr>
                                <td><strong>{{ $pp->nombre }}</strong></td>
                                <td class="texto-sutil">{{ optional($pp->updated_at)->format('d/m/Y H:i') }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.grupos.periodo.plantilla.aplicar', [$periodo, $pp]) }}" onsubmit="return confirm('¿Aplicar esta plantilla global al periodo? Se precargarán los horarios faltantes en los grupos coincidentes.');">
                                        @csrf
                                        <button type="submit" class="btn-modulo" style="padding:.35rem .7rem;">
                                            <i class="fas fa-upload"></i> Cargar en el periodo
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="texto-sutil" style="margin:0;">Aún no hay plantillas globales guardadas para este periodo.</p>
        @endif
    </section>
@endsection
