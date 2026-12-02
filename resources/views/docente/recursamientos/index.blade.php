@extends('layouts.modulo')

@section('content')
<section class="modulo-card">
    <div class="docente-cabecera">
        <div>
            <h2>Recursamientos asignados</h2>
            <p class="docente-ayuda">Cada R tiene un solo examen y una sola calificación final. No se capturan criterios de evaluación.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('docente.recursamientos.index') }}" class="docente-filtros">
        <label for="q">Buscar</label>
        <input type="search" id="q" name="q" value="{{ $busqueda }}" placeholder="Semestre, alumno o grupo original">
        <label for="estatus">Estatus</label>
        <select id="estatus" name="estatus">
            <option value="{{ \App\Models\Recursamiento::PENDIENTE }}" @selected($estatus === \App\Models\Recursamiento::PENDIENTE)>Pendientes</option>
            <option value="{{ \App\Models\Recursamiento::APROBADA }}" @selected($estatus === \App\Models\Recursamiento::APROBADA)>Aprobadas</option>
            <option value="{{ \App\Models\Recursamiento::REPROBADA }}" @selected($estatus === \App\Models\Recursamiento::REPROBADA)>Reprobadas</option>
            <option value="{{ \App\Models\Recursamiento::BAJA_TEMPORAL }}" @selected($estatus === \App\Models\Recursamiento::BAJA_TEMPORAL)>Baja temporal</option>
            <option value="todos" @selected($estatus === '')>Todos</option>
        </select>
        <button type="submit" class="btn-modulo btn-primario">
            <i class="fas fa-magnifying-glass"></i> Buscar
        </button>
    </form>

    @if ($recursamientos->isEmpty())
        <div class="docente-vacio">
            <i class="fas fa-rotate-left"></i>
            <strong>No hay recursamientos con estos filtros.</strong>
        </div>
    @else
        <div class="tabla-wrap">
            <table class="tabla-docente-grid">
                <thead>
                    <tr>
                        <th>Ronda</th>
                        <th>Alumno</th>
                        <th>Materia</th>
                        <th>Semestre</th>
                        <th>Grupo original</th>
                        <th>Historial de R</th>
                        <th>Estatus</th>
                        <th>Calificación</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recursamientos as $recursamiento)
                        @php
                            $historial = $historiales
                                ->get($recursamiento->id_alumno.':'.$recursamiento->id_materia, collect())
                                ->filter(fn ($item) => $item->ronda < $recursamiento->ronda);
                        @endphp
                        <tr>
                            <td><span class="kardex-estado kardex-estado--r{{ $recursamiento->ronda }}">{{ $recursamiento->etiquetaRonda() }}</span></td>
                            <td>
                                <strong>{{ $recursamiento->alumno?->nombreCompleto() ?? '—' }}</strong>
                                <small>{{ $recursamiento->alumno?->usuario?->username }}</small>
                            </td>
                            <td>
                                <strong>{{ $recursamiento->materia?->nombre ?? '—' }}</strong>
                                <small>{{ $recursamiento->materia?->clave }}</small>
                            </td>
                            <td>{{ $recursamiento->semestre }}</td>
                            <td>{{ $recursamiento->grupoOriginal?->etiqueta() ?? '—' }}</td>
                            <td>
                                @forelse ($historial as $anterior)
                                    <span class="r-historial">
                                        {{ $anterior->etiquetaRonda() }} ({{ $anterior->calificacion_final !== null ? number_format($anterior->calificacion_final, 2) : '—' }})
                                    </span>
                                @empty
                                    <span class="docente-sin-historial">Sin rondas previas</span>
                                @endforelse
                            </td>
                            <td>{{ $recursamiento->etiquetaEstatus() }}</td>
                            <td>{{ $recursamiento->calificacion_final !== null ? number_format($recursamiento->calificacion_final, 2) : '—' }}</td>
                            <td>
                                <a href="{{ route('docente.recursamientos.show', $recursamiento) }}" class="btn-modulo btn-secundario">
                                    <i class="fas fa-eye"></i> Ver
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
