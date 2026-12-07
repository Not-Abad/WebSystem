@php
    $diasHorario = \App\Support\HorariosPortal::DIAS;
    $bloquesHorario = \App\Support\HorariosPortal::BLOQUES;
    $maximoHorario = \App\Support\HorariosPortal::horasMaximas();
    $seleccionadosHorario = array_flip($bloquesSeleccionados ?? []);
@endphp

<div class="form-campo horario-trabajo-wrap" style="grid-column: 1 / -1;">
    <div class="horario-trabajo-header">
        <div>
            <label>Horario de trabajo semanal</label>
            <small>
                Marca los bloques en los que el docente puede impartir clase. La carga semanal se calcula
                automáticamente y el horario de grupos solo permitirá asignarlo dentro de esta disponibilidad.
            </small>
        </div>
        <div class="horario-trabajo-resumen">
            <span class="horario-trabajo-resumen-numero" id="contador-horario-trabajo">{{ count($seleccionadosHorario) }}</span>
            <span class="horario-trabajo-resumen-texto">de {{ $maximoHorario }} bloques</span>
        </div>
    </div>

    <div class="horario-trabajo-toolbar">
        <span class="horario-trabajo-toolbar-label"><i class="fas fa-hand-pointer"></i> Selección rápida:</span>
        <button type="button" class="btn-horario-accion" data-accion="todo">
            <i class="fas fa-border-all"></i> Marcar todo
        </button>
        <button type="button" class="btn-horario-accion" data-accion="limpiar">
            <i class="fas fa-eraser"></i> Limpiar
        </button>
        <button type="button" class="btn-horario-accion" data-accion="invertir">
            <i class="fas fa-arrows-rotate"></i> Invertir selección
        </button>
    </div>

    <div class="tabla-wrap horario-trabajo-tabla-wrap">
        <table class="tabla-horario tabla-horario-trabajo" id="tabla-horario-trabajo">
            <thead>
                <tr>
                    <th class="col-hora">Hora</th>
                    @foreach ($diasHorario as $dia)
                        @php $etiquetaDia = $dia === 'Miercoles' ? 'Miércoles' : $dia; @endphp
                        <th>
                            <button type="button"
                                    class="btn-toggle-columna"
                                    data-dia="{{ $dia }}"
                                    title="Marcar o desmarcar {{ $etiquetaDia }}">
                                <span>{{ $etiquetaDia }}</span>
                                <small>seleccionar</small>
                            </button>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($bloquesHorario as $fila => $bloque)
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
                                <button type="button"
                                        class="btn-toggle-fila"
                                        data-fila="{{ $fila }}"
                                        title="Marcar o desmarcar el bloque {{ $rangoCorto }}">
                                    <span class="hora-rango">{{ $rango }}</span>
                                    <small>toda la fila</small>
                                </button>
                            </td>
                            @foreach ($diasHorario as $dia)
                                @php
                                    $clave = \App\Support\HorariosPortal::claveCelda($dia, $bloque['inicio'], $bloque['fin']);
                                    $etiquetaDia = $dia === 'Miercoles' ? 'Miércoles' : $dia;
                                    $marcado = isset($seleccionadosHorario[$clave]);
                                @endphp
                                <td class="celda-horario-trabajo {{ $marcado ? 'seleccionada' : '' }}" data-dia="{{ $dia }}" data-fila="{{ $fila }}">
                                    <label class="horario-check" title="{{ $etiquetaDia }} {{ $rangoCorto }}">
                                        <input type="checkbox"
                                               name="horario_trabajo[]"
                                               value="{{ $clave }}"
                                               @checked($marcado)>
                                        <span class="horario-check-ui" aria-hidden="true">
                                            <i class="fas fa-check"></i>
                                        </span>
                                        <span class="horario-check-texto">{{ $marcado ? 'Disponible' : 'No disponible' }}</span>
                                    </label>
                                </td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>

    <small class="horario-trabajo-ayuda">
        <i class="fas fa-circle-info"></i>
        Puedes usar <strong>Marcar todo</strong>, hacer clic en el nombre del día para seleccionar una columna,
        o en la hora para seleccionar una fila completa.
    </small>
</div>

<script>
    (function () {
        const contenedor = document.querySelector('.horario-trabajo-wrap');
        const tabla = document.getElementById('tabla-horario-trabajo');
        if (!contenedor || !tabla) {
            return;
        }

        const contador = document.getElementById('contador-horario-trabajo');
        const checks = () => Array.from(tabla.querySelectorAll('input[type="checkbox"]'));

        function actualizar() {
            checks().forEach(function (checkbox) {
                const celda = checkbox.closest('.celda-horario-trabajo');
                const texto = celda ? celda.querySelector('.horario-check-texto') : null;

                if (celda) {
                    celda.classList.toggle('seleccionada', checkbox.checked);
                }
                if (texto) {
                    texto.textContent = checkbox.checked ? 'Disponible' : 'No disponible';
                }
            });

            if (contador) {
                contador.textContent = checks().filter((checkbox) => checkbox.checked).length;
            }
        }

        function marcar(lista, valor) {
            lista.forEach(function (checkbox) {
                checkbox.checked = valor;
            });
            actualizar();
        }

        tabla.addEventListener('change', function (evento) {
            if (evento.target.matches('input[type="checkbox"]')) {
                actualizar();
            }
        });

        contenedor.querySelectorAll('[data-accion]').forEach(function (boton) {
            boton.addEventListener('click', function () {
                const accion = boton.dataset.accion;
                const lista = checks();

                if (accion === 'todo') {
                    marcar(lista, true);
                    return;
                }

                if (accion === 'limpiar') {
                    marcar(lista, false);
                    return;
                }

                if (accion === 'invertir') {
                    lista.forEach(function (checkbox) {
                        checkbox.checked = !checkbox.checked;
                    });
                    actualizar();
                }
            });
        });

        contenedor.querySelectorAll('.btn-toggle-columna').forEach(function (boton) {
            boton.addEventListener('click', function () {
                const dia = boton.dataset.dia;
                const lista = checks().filter((checkbox) => {
                    const celda = checkbox.closest('.celda-horario-trabajo');
                    return celda && celda.dataset.dia === dia;
                });
                const todosMarcados = lista.length > 0 && lista.every((checkbox) => checkbox.checked);
                marcar(lista, !todosMarcados);
            });
        });

        contenedor.querySelectorAll('.btn-toggle-fila').forEach(function (boton) {
            boton.addEventListener('click', function () {
                const fila = boton.dataset.fila;
                const lista = checks().filter((checkbox) => {
                    const celda = checkbox.closest('.celda-horario-trabajo');
                    return celda && celda.dataset.fila === fila;
                });
                const todosMarcados = lista.length > 0 && lista.every((checkbox) => checkbox.checked);
                marcar(lista, !todosMarcados);
            });
        });

        actualizar();
    })();
</script>
