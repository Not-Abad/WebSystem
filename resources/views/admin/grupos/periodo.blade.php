@extends('layouts.modulo')

@section('content')
    <a href="{{ route('admin.grupos.index') }}" class="btn-volver">
        <i class="fas fa-arrow-left"></i> Volver a periodos
    </a>

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-calendar-days"></i> {{ $periodo->nombre }}</h2>
                <p>{{ $periodo->etiquetaTemporada() }} · Del {{ $periodo->fecha_inicio->format('d/m/Y') }} al {{ $periodo->fecha_fin->format('d/m/Y') }}</p>
            </div>
            <span class="estado estado-activo">
                <i class="fas fa-lock-open"></i> Habilitado
            </span>
        </div>

        <div class="periodo-nota">
            <i class="fas fa-circle-info"></i>
            <span>Los grupos de cada semestre comparten el mismo plan de estudios. Entra a un semestre para revisar sus grupos y su horario.</span>
        </div>

        <div class="semestres-grid">
            @foreach ($semestres as $item)
                <article class="semestre-card">
                    <div class="semestre-card-top">
                        <span class="semestre-numero">{{ $item['semestre']->numero_semestre }}.º</span>
                        <i class="fas fa-users-rectangle"></i>
                    </div>

                    <h3>{{ $item['semestre']->nombre }}</h3>
                    <p class="semestre-plan">
                        <span>Plan de estudios</span>
                        <strong>{{ $item['plan'] ?? 'Sin definir' }}</strong>
                    </p>

                    <div class="semestre-metricas">
                        <div>
                            <span>Grupos base</span>
                            <strong>{{ $item['precargados'] }}</strong>
                        </div>
                        <div>
                            <span>Registrados</span>
                            <strong>{{ $item['grupos'] }}</strong>
                        </div>
                        <div>
                            <span>Con horario</span>
                            <strong>{{ $item['con_horario'] }}</strong>
                        </div>
                    </div>

                    <a href="{{ route('admin.grupos.semestre', [$periodo, $item['semestre']]) }}" class="btn-modulo btn-primario">
                        <i class="fas fa-magnifying-glass"></i> Inspeccionar semestre
                    </a>
                </article>
            @endforeach
        </div>
    </section>

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-copy"></i> Plantilla global del periodo</h2>
                <p>Guarda una plantilla de los 3 semestres del periodo con todos los horarios puestos hasta el momento.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.grupos.periodo.plantilla.guardar', $periodo) }}" class="form-plan-semestre" style="margin-bottom: 1rem;">
            @csrf
            <div class="filtros">
                <div class="filtro" style="flex:2;">
                    <p class="periodo-nota" style="margin:0;">
                        <i class="fas fa-circle-info"></i>
                        <span>Se guardarán los horarios actuales de todos los grupos de los 3 semestres de {{ $periodo->nombre }}. El nombre se asigna automáticamente (ej. "Plantilla {{ $periodo->nombre }} completa v1").</span>
                    </p>
                </div>
                <div class="filtro" style="align-self:flex-end;">
                    <button type="submit" class="btn-modulo btn-primario" style="width:100%;">
                        <i class="fas fa-save"></i> Guardar plantilla del periodo completo
                    </button>
                </div>
            </div>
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
