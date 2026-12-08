@extends('layouts.modulo')

@section('content')
    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-calendar-days"></i> Periodos académicos</h2>
                <p>Solo un periodo puede estar habilitado. Al habilitar uno, el otro se desactiva automáticamente.</p>
            </div>
            @if ($periodoHabilitado)
                <span class="estado estado-activo">
                    <i class="fas fa-lock-open"></i> Periodo activo: {{ $periodoHabilitado->nombre }}
                </span>
            @else
                <span class="estado estado-inactivo">
                    <i class="fas fa-lock"></i> Ningún periodo habilitado
                </span>
            @endif
        </div>

        @if ($periodos->isEmpty())
            <p class="vacio">No hay periodos registrados. Ejecuta las migraciones para cargar Agosto-Enero y Febrero-Julio.</p>
        @else
            <div class="periodos-grid">
                @foreach ($periodos as $periodo)
                    @php
                        $otro = $periodos->firstWhere('id_periodo', '!=', $periodo->id_periodo);
                        $aviso = $periodo->avisoFechaInicio();
                    @endphp
                    <article class="periodo-card {{ $periodo->habilitado ? 'periodo-card-activo' : '' }}">
                        <header class="periodo-card-header">
                            <div>
                                <span class="estado {{ $periodo->habilitado ? 'estado-activo' : 'estado-inactivo' }}">
                                    {{ $periodo->habilitado ? 'Habilitado' : 'Disponible' }}
                                </span>
                                <h3>{{ $periodo->nombre }}</h3>
                                <p>{{ $periodo->etiquetaTemporada() }}</p>
                            </div>
                            <i class="fas fa-calendar-alt periodo-icono"></i>
                        </header>

                        @php
                            $rango = $periodo->rangoFechasPermitido((int) now()->format('Y'));
                        @endphp
                        <form method="POST" action="{{ route('admin.grupos.periodo.actualizar', $periodo) }}" class="periodo-form-fechas">
                            @csrf
                            @method('PUT')

                            <div class="periodo-fechas">
                                <div class="form-campo">
                                    <label for="fecha_inicio_{{ $periodo->id_periodo }}">Inicio ({{ $rango['mes_inicio'] === 8 ? 'agosto' : 'febrero' }} {{ $rango['anio_inicio'] }})</label>
                                    <input type="date" id="fecha_inicio_{{ $periodo->id_periodo }}" name="fecha_inicio"
                                           value="{{ old('fecha_inicio', $periodo->fecha_inicio->format('Y-m-d')) }}"
                                           min="{{ $rango['inicio_min'] }}" max="{{ $rango['inicio_max'] }}" required>
                                </div>
                                <div class="form-campo">
                                    <label for="fecha_fin_{{ $periodo->id_periodo }}">Fin ({{ $rango['mes_fin'] === 1 ? 'enero' : 'julio' }} {{ $rango['anio_fin'] }})</label>
                                    <input type="date" id="fecha_fin_{{ $periodo->id_periodo }}" name="fecha_fin"
                                           value="{{ old('fecha_fin', $periodo->fecha_fin->format('Y-m-d')) }}"
                                           min="{{ $rango['fin_min'] }}" max="{{ $rango['fin_max'] }}" required>
                                </div>
                            </div>

                            <button type="submit" class="btn-modulo btn-secundario btn-fechas">
                                <i class="fas fa-floppy-disk"></i> Guardar fechas
                            </button>
                        </form>

                        @if ($aviso)
                            <div class="periodo-aviso">
                                <i class="fas fa-triangle-exclamation"></i>
                                <span>{{ $aviso }}</span>
                            </div>
                        @endif

                        <div class="periodo-acciones">
                            @if ($periodo->habilitado)
                                <a href="{{ route('admin.grupos.periodo', $periodo) }}" class="btn-modulo btn-primario">
                                    <i class="fas fa-door-open"></i> Entrar al periodo
                                </a>
                            @else
                                <form method="POST" action="{{ route('admin.grupos.periodo.habilitar', $periodo) }}"
                                      class="form-habilitar-periodo"
                                      data-nombre="{{ $periodo->nombre }}"
                                      data-otro="{{ $otro?->nombre ?? 'el otro periodo' }}"
                                      data-aviso="{{ $aviso }}">
                                    @csrf
                                    <button type="submit" class="btn-modulo btn-primario">
                                        <i class="fas fa-toggle-on"></i> Habilitar periodo
                                    </button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    <script>
        (function () {
            document.querySelectorAll('.form-habilitar-periodo').forEach(function (formulario) {
                formulario.addEventListener('submit', function (evento) {
                    const nombre = formulario.dataset.nombre || 'este periodo';
                    const otro = formulario.dataset.otro || 'el otro periodo';
                    const aviso = formulario.dataset.aviso;

                    let mensaje = '¿Habilitar el periodo "' + nombre + '"?';
                    if (aviso) {
                        mensaje += '\n\n' + aviso;
                    } else {
                        mensaje += '\n\nAl habilitarlo se deshabilitará el periodo "' + otro + '".';
                    }

                    if (!window.confirm(mensaje)) {
                        evento.preventDefault();
                    }
                });
            });
        })();
    </script>
@endsection
