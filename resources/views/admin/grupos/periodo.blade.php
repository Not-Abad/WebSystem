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
@endsection
