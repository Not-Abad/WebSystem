@php
    $diasHorario = \App\Support\HorariosPortal::DIAS;
    $bloquesHorario = \App\Support\HorariosPortal::BLOQUES;
    $maximoHorario = \App\Support\HorariosPortal::horasMaximas();
    $seleccionadosHorario = array_flip(
        $docente->horarioTrabajo->map(fn ($bloque) => $bloque->clave())->all()
    );
@endphp

<section class="perfil-seccion perfil-horario-trabajo">
    <h3><i class="fas fa-calendar-week"></i> Horario laboral</h3>
    <p class="perfil-nota">
        Disponibilidad semanal registrada por la administración. El horario de grupos solo puede
        asignarte clases dentro de estos bloques.
    </p>

    <div class="perfil-horario-resumen">
        <strong>{{ count($seleccionadosHorario) }}</strong>
        <span>de {{ $maximoHorario }} bloques disponibles</span>
    </div>

    @if (count($seleccionadosHorario) === 0)
        <p class="perfil-nota">
            <i class="fas fa-circle-info"></i>
            Aún no tienes un horario laboral registrado. Solicítalo a la administración.
        </p>
    @endif

    <div class="tabla-wrap">
        <table class="tabla-horario tabla-horario-trabajo tabla-horario-lectura">
            <thead>
                <tr>
                    <th class="col-hora">Hora</th>
                    @foreach ($diasHorario as $dia)
                        <th>{{ $dia === 'Miercoles' ? 'Miércoles' : $dia }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($bloquesHorario as $bloque)
                    @php
                        $rango = substr($bloque['inicio'], 0, 5).' - '.substr($bloque['fin'], 0, 5);
                        $rangoCorto = substr($bloque['inicio'], 0, 5).' a '.substr($bloque['fin'], 0, 5);
                    @endphp

                    @if ($bloque['tipo'] === 'receso')
                        <tr class="fila-receso fila-receso-trabajo">
                            <td class="hora-bloque hora-receso">
                                <span class="hora-rango">{{ $rango }}</span>
                            </td>
                            <td colspan="{{ count($diasHorario) }}">
                                <span class="receso-pill"><i class="fas fa-mug-hot"></i> {{ $bloque['etiqueta'] }}</span>
                            </td>
                        </tr>
                    @else
                        <tr>
                            <td class="hora-bloque">
                                <span class="hora-rango">{{ $rango }}</span>
                            </td>
                            @foreach ($diasHorario as $dia)
                                @php
                                    $clave = \App\Support\HorariosPortal::claveCelda($dia, $bloque['inicio'], $bloque['fin']);
                                    $etiquetaDia = $dia === 'Miercoles' ? 'Miércoles' : $dia;
                                    $marcado = isset($seleccionadosHorario[$clave]);
                                @endphp
                                <td class="celda-horario-trabajo {{ $marcado ? 'seleccionada' : '' }}">
                                    @if ($marcado)
                                        <span class="horario-check" title="{{ $etiquetaDia }} {{ $rangoCorto }}: disponible">
                                            <span class="horario-check-ui" aria-hidden="true"><i class="fas fa-check"></i></span>
                                            <span class="horario-check-texto">Disponible</span>
                                        </span>
                                    @else
                                        <span class="horario-check-vacio" title="{{ $etiquetaDia }} {{ $rangoCorto }}: no disponible">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
</section>
