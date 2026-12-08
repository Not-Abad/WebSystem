@extends('layouts.modulo')

@section('content')
    {{-- Vista de construcción del horario semanal de un grupo: plan, materias, docentes y salones. --}}
    @php
        // Indica si ya se eligió un grupo; sin grupo no se puede editar el horario.
        $hayGrupo = (bool) $grupo;
    @endphp

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-filter"></i> Selecciona el grupo</h2>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.horarios.index') }}" class="filtros" id="formulario-horario">
            {{-- Filtros: el plan filtra los grupos y el grupo detiene la carga de materias del semestre. --}}
            <div class="filtro">
                <label for="id_plan">Plan de estudios</label>
                <select id="id_plan" name="id_plan" onchange="document.getElementById('id_grupo').value=''; this.form.submit();">
                    <option value="">Selecciona el plan</option>
                    @foreach ($planes as $id => $nombre)
                        <option value="{{ $id }}" @selected(($filtros['id_plan'] ?? '') == $id)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>

            <div class="filtro">
                <label for="id_grupo">Grupo</label>
                <select id="id_grupo" name="id_grupo" onchange="this.form.submit();" @disabled(! $hayGrupo && empty($grupos))>
                    <option value="">Selecciona el grupo</option>
                    @foreach ($grupos as $id => $nombre)
                        <option value="{{ $id }}" @selected(($filtros['id_grupo'] ?? '') == $id)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>

            <div class="filtro">
                <button type="submit" class="btn-modulo btn-primario" style="width: 100%;">
                    <i class="fas fa-magnifying-glass"></i> Cargar horario
                </button>
            </div>
        </form>

        @if (! $periodo)
            <div class="modulo-alerta modulo-alerta-error" role="alert" style="margin-top: 10px;">
                <i class="fas fa-circle-exclamation"></i>
                No hay un periodo académico habilitado. Habilita uno en
                <a href="{{ route('admin.grupos.index') }}">Grupos y clases</a>
                para que aparezcan sus grupos.
            </div>
        @else
            <p class="periodo-nota" style="margin-top: 10px;">
                <i class="fas fa-circle-info"></i>
                <span>
                    Periodo habilitado: <strong>{{ $periodo->nombre }}</strong>.
                    Solo se listan los grupos de
                    {{ collect($periodo->numerosSemestre())->map(fn ($numero) => $numero.'º')->join(', ', ' y ') }}
                    semestre.
                </span>
            </p>
        @endif

        @if ($hayGrupo)
            {{-- Resumen del grupo elegido; los alumnos activos se usan como referencia. --}}
            <div class="detalle-lista" style="margin-top: 8px;">
                <div class="detalle-item">
                    <span>Plan</span>
                    <strong>{{ $grupo->plan?->clave ?? '—' }}</strong>
                </div>
                <div class="detalle-item">
                    <span>Grupo</span>
                    <strong>{{ $grupo->nombre }}</strong>
                </div>
                <div class="detalle-item">
                    <span>Semestre</span>
                    <strong>{{ $grupo->semestre?->numero_semestre ?? '—' }}</strong>
                </div>
                <div class="detalle-item">
                    <span>Alumnos activos</span>
                    <strong>{{ $alumnos_grupo }}</strong>
                </div>
                @if ($grupo->area)
                    <div class="detalle-item">
                        <span>Área propedéutica</span>
                        <strong>{{ $grupo->area->nombre }}</strong>
                    </div>
                @endif
            </div>
        @endif
    </section>

    <div class="horario-layout">
        {{-- Panel 1: materias del plan para el semestre y área del grupo. Cada una limita sus horas semanales. --}}
        <section class="modulo-card selector-panel {{ $hayGrupo ? '' : 'panel-bloqueado' }}">
            <div class="modulo-card-header">
                <div>
                    <h2><i class="fas fa-book-bookmark"></i> Materia</h2>
                </div>
            </div>

            @if ($hayGrupo)
                <input type="search" id="buscar-materia" placeholder="Buscar materia por nombre" autocomplete="off">
                <div class="selector-lista" id="lista-materias">
                    @forelse ($materias as $materia)
                        <button type="button" class="selector-item materia-item"
                                data-id="{{ $materia->id_materia }}"
                                data-horas="{{ $materia->horas_semana }}"
                                data-nombre="{{ $materia->nombre }}"
                                data-clave="{{ $materia->clave }}">
                            <strong>{{ $materia->nombre }}</strong>
                            <small>{{ $materia->clave }} · máximo {{ $materia->horas_semana }} h</small>
                            <small class="materia-contador">0 / {{ $materia->horas_semana }} h</small>
                        </button>
                    @empty
                        <p class="vacio">El plan no tiene materias disponibles para este semestre y área. Agrégalas en Catálogos.</p>
                    @endforelse
                </div>
            @else
                <p class="vacio">Selecciona un grupo para ver sus materias.</p>
            @endif
        </section>

        {{-- Panel 2: docentes activos con su formación y carga actual frente al tope semanal. --}}
        <section class="modulo-card selector-panel panel-bloqueado" id="panel-docente">
            <div class="modulo-card-header">
                <div>
                    <h2><i class="fas fa-chalkboard-user"></i> Docente</h2>
                </div>
            </div>

            @if ($hayGrupo)
                <input type="search" id="buscar-docente" placeholder="Buscar docente por nombre" autocomplete="off" disabled>
                <div class="selector-lista" id="lista-docentes">
                    @forelse ($docentes as $docente)
                        <button type="button" class="selector-item docente-item" disabled
                                data-id="{{ $docente['id'] }}"
                                data-nombre="{{ $docente['nombre'] }}"
                                data-formacion="{{ $docente['formacion'] }}"
                                data-carga="{{ $docente['carga'] }}"
                                data-limite="{{ $docente['horas_semanales'] }}">
                            <strong>{{ $docente['nombre'] }}</strong>
                            <small class="selector-detalle">{{ $docente['formacion'] }}</small>
                            <small class="selector-carga">Carga actual: {{ $docente['carga'] }} / {{ $docente['horas_semanales'] }} h</small>
                        </button>
                    @empty
                        <p class="vacio">No hay docentes activos registrados.</p>
                    @endforelse
                </div>
            @else
                <p class="vacio">Selecciona una materia primero.</p>
            @endif
        </section>

        {{-- Panel 3: salones activos; se habilita al elegir docente. --}}
        <section class="modulo-card selector-panel panel-bloqueado" id="panel-salon">
            <div class="modulo-card-header">
                <div>
                    <h2><i class="fas fa-door-open"></i> Salón</h2>
                </div>
            </div>

            @if ($hayGrupo)
                <input type="search" id="buscar-salon" placeholder="Buscar salón por clave o nombre" autocomplete="off" disabled>
                <div class="selector-lista" id="lista-salones">
                    @forelse ($salones as $salon)
                        <button type="button" class="selector-item salon-item" disabled
                                data-id="{{ $salon['id'] }}"
                                data-nombre="{{ $salon['nombre'] }}">
                            <strong>{{ $salon['nombre'] }}</strong>
                            <small>{{ $salon['referencia'] }}</small>
                        </button>
                    @empty
                        <p class="vacio">No hay salones activos. Agrégalos en el módulo Salones.</p>
                    @endforelse
                </div>
            @else
                <p class="vacio">Selecciona un docente primero.</p>
            @endif
        </section>
    </div>

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-calendar-day"></i> Horario semanal</h2>
            </div>
        </div>

        <div class="horario-resumen" id="horario-resumen">
            <span>Sin selección</span>
        </div>
        <div id="acciones-horario" style="margin: 0 0 12px 0; display: none;">
            <button type="button" class="btn-modulo btn-secundario" id="btn-cambiar-docente">
                <i class="fas fa-user-pen"></i> Cambiar docente de la materia
            </button>
            <small id="ayuda-cambiar-docente" class="texto-sutil" style="display:none; margin-left: 10px;">
                Selecciona el nuevo docente en el panel de docentes; se actualizarán todas las horas de esta materia.
            </small>
        </div>

        <div class="tabla-wrap">
            <table class="tabla-horario" id="tabla-horario">
                {{-- La tabla lista los bloques del día; los recesos se muestran como fila completa. --}}
                <thead>
                    <tr>
                        <th>Hora</th>
                        @foreach ($dias as $dia)
                            <th>{{ $dia === 'Miercoles' ? 'Miércoles' : $dia }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($bloques as $bloque)
                        @php
                            // Rango horario abreviado a HH:MM para mostrar en la primera columna.
                            $rango = substr($bloque['inicio'], 0, 5).' a '.substr($bloque['fin'], 0, 5);
                        @endphp
                        @if ($bloque['tipo'] === 'receso')
                            <tr class="fila-receso">
                                <td>{{ $rango }}</td>
                                <td colspan="{{ count($dias) }}"><i class="fas fa-mug-hot"></i> {{ $bloque['etiqueta'] }}</td>
                            </tr>
                        @else
                            <tr>
                                <td class="hora-bloque">{{ $rango }}</td>
                                @foreach ($dias as $dia)
                                    <td class="celda-horario"
                                        data-dia="{{ $dia }}"
                                        data-inicio="{{ $bloque['inicio'] }}"
                                        data-fin="{{ $bloque['fin'] }}">
                                        <span class="celda-vacia">—</span>
                                    </td>
                                @endforeach
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>


        @if ($hayGrupo)
            {{-- Al guardar se envían las celdas como campos ocultos generados por JavaScript. --}}
            <form method="POST" action="{{ route('admin.horarios.guardar') }}" id="formulario-guardar" style="margin-top: 22px;">
                @csrf
                <input type="hidden" name="id_plan" value="{{ $grupo->id_plan }}">
                <input type="hidden" name="id_grupo" value="{{ $grupo->id_grupo }}">
                <div id="celdas-container"></div>
                <div class="form-acciones" style="flex-wrap:wrap;gap:10px;">
                    <button type="submit" class="btn-modulo btn-primario">
                        <i class="fas fa-floppy-disk"></i> Guardar horario
                    </button>
                    <button type="submit" class="btn-modulo btn-secundario" formaction="{{ route('admin.horarios.plantilla') }}" formmethod="POST">
                        <i class="fas fa-bookmark"></i> Guardar como plantilla para precargar
                    </button>
                    <button type="button" class="btn-modulo btn-peligro" id="boton-limpiar-horario">
                        <i class="fas fa-eraser"></i> Limpiar horario
                    </button>
                    <a href="{{ route('admin.grupos.index') }}" class="btn-modulo btn-secundario">Volver a grupos</a>
                </div>
            </form>
        @endif
    </section>

    {{-- Plantillas guardadas: se pueden revisar y cargar en el grupo seleccionado. --}}
    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-bookmark"></i> Plantillas guardadas</h2>
                <p>
                    @if ($grupo)
                        Plantillas del plan, semestre y especialidad del grupo seleccionado.
                    @else
                        Selecciona un grupo para filtrar sus plantillas y poder cargarlas.
                    @endif
                </p>
            </div>
        </div>

        @if (empty($plantillas))
            <p class="vacio">Todavía no hay plantillas guardadas para este plan.</p>
        @else
            <div class="plantillas-lista">
                @foreach ($plantillas as $plantilla)
                    <details class="plantilla-item">
                        <summary>
                            <span>
                                <strong>{{ $plantilla['nombre'] }}</strong>
                                <small class="plantilla-meta">
                                    Plan {{ $plantilla['plan'] }}
                                    · Semestre {{ $plantilla['semestre'] ?? '—' }}
                                    · {{ $plantilla['area'] }}
                                    · {{ $plantilla['celdas_count'] }} bloque(s)
                                    · Actualizada {{ $plantilla['actualizada'] }}
                                </small>
                            </span>
                            <span class="estado {{ $plantilla['compatible'] ? 'estado-activo' : 'estado-inactivo' }}">
                                <i class="fas {{ $plantilla['compatible'] ? 'fa-circle-check' : 'fa-circle-minus' }}"></i>
                                {{ $plantilla['compatible'] ? 'Compatible' : 'No compatible' }}
                            </span>
                        </summary>

                        <div class="tabla-wrap" style="margin-top: 10px;">
                            <table class="tabla-modulo">
                                <thead>
                                    <tr>
                                        <th>Día</th>
                                        <th>Horario</th>
                                        <th>Materia</th>
                                        <th>Docente</th>
                                        <th>Salón</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($plantilla['celdas'] as $celda)
                                        <tr>
                                            <td>{{ $celda['dia'] }}</td>
                                            <td>{{ $celda['horario'] }}</td>
                                            <td>{{ $celda['materia'] }}</td>
                                            <td>{{ $celda['docente'] }}</td>
                                            <td>{{ $celda['salon'] }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="vacio">La plantilla no tiene celdas válidas.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @if ($hayGrupo)
                            @if ($plantilla['compatible'])
                                <form method="POST"
                                      action="{{ route('admin.horarios.plantilla.aplicar', $plantilla['id']) }}"
                                      style="margin-top: 10px;">
                                    @csrf
                                    <input type="hidden" name="id_grupo" value="{{ $grupo->id_grupo }}">
                                    <button type="submit" class="btn-modulo btn-primario">
                                        <i class="fas fa-upload"></i> Cargar en este grupo
                                    </button>
                                </form>
                            @else
                                <p class="texto-sutil" style="margin-top: 10px;">
                                    La plantilla no coincide con el plan, semestre o especialidad del grupo.
                                </p>
                            @endif
                        @endif
                    </details>
                @endforeach
            </div>
        @endif
    </section>

    <script>
        (function () {
            // Datos enviados desde el controlador: grupo seleccionado, celdas ya asignadas y ocupaciones de docentes/salones.
            const hayGrupo = @json($hayGrupo);
            const asignaciones = @json($asignaciones);
            const ocupacionesDocentes = @json($ocupaciones_docentes);
            const ocupacionesSalones = @json($ocupaciones_salones);
            const disponibilidadDocentes = @json($disponibilidad_docentes ?? []);
            const docentesPorMateria = @json($docentesPorMateria ?? []);
            const container = document.getElementById('celdas-container');
            const resumen = document.getElementById('horario-resumen');
            const panelDocente = document.getElementById('panel-docente');
            const panelSalon = document.getElementById('panel-salon');
            const buscadorDocente = document.getElementById('buscar-docente');
            const buscadorSalon = document.getElementById('buscar-salon');
            const seleccion = { materia: null, docente: null, salon: null };
            const btnCambiarDocente = document.getElementById('btn-cambiar-docente');
            const ayudaCambiarDocente = document.getElementById('ayuda-cambiar-docente');
            const accionesHorario = document.getElementById('acciones-horario');
            let cambiandoDocente = false;

            function escapar(texto) {
                const contenedor = document.createElement('div');
                contenedor.textContent = texto == null ? '' : String(texto);
                return contenedor.innerHTML;
            }

            function claveCelda(dia, inicio, fin) {
                return dia + '|' + inicio + '|' + fin;
            }

            function horasUsadas(idMateria) {
                return Object.values(asignaciones).filter(function (asignacion) {
                    return Number(asignacion.id_materia) === Number(idMateria);
                }).length;
            }

            function docenteDeMateria(idMateria) {
                const asignacion = Object.values(asignaciones).find(function (item) {
                    return Number(item.id_materia) === Number(idMateria);
                });

                return asignacion ? Number(asignacion.id_docente) : null;
            }

            function celdasOcupadas(mapa, id) {
                if (!id) return [];
                return mapa[String(id)] || [];
            }

            function motivoBloqueo(celda) {
                // Regla: una celda se bloquea si el docente o el salón ya tienen clase en ese día y hora.
                const clave = claveCelda(celda.dataset.dia, celda.dataset.inicio, celda.dataset.fin);

                if (seleccion.docente) {
                    const disponibles = disponibilidadDocentes[String(seleccion.docente.dataset.id)] || [];
                    if (Array.isArray(disponibles) && disponibles.length > 0 && !disponibles.includes(clave)) {
                        return 'El docente no tiene disponibilidad en ese día y hora según su horario de trabajo.';
                    }
                }

                if (seleccion.docente && celdasOcupadas(ocupacionesDocentes, seleccion.docente.dataset.id).includes(clave)) {
                    return 'El docente ya tiene clase en ese día y hora en otro horario.';
                }

                if (seleccion.salon && celdasOcupadas(ocupacionesSalones, seleccion.salon.dataset.id).includes(clave)) {
                    return 'El salón ya está ocupado en ese día y hora en otro horario.';
                }

                return null;
            }

            function actualizarDisponibilidadSelector() {
                // Deshabilita docentes agotados, docentes distintos al ya asignado a la materia y salones sin cupo.
                const total = document.querySelectorAll('.celda-horario').length;
                const docenteAsignado = seleccion.materia
                    ? docenteDeMateria(seleccion.materia.dataset.id)
                    : null;
                const permitidos = seleccion.materia ? docentesPermitidosParaMateria(seleccion.materia.dataset.id) : [];

                document.querySelectorAll('.docente-item').forEach(function (item) {
                    const id = Number(item.dataset.id);
                    const permitido = permitidos.includes(id);
                    const agotado = celdasOcupadas(ocupacionesDocentes, item.dataset.id).length >= total;
                    const otroDocente = docenteAsignado !== null && id !== docenteAsignado && !cambiandoDocente;
                    item.style.display = permitido ? '' : 'none';
                    item.classList.toggle('selector-oculto', !permitido);
                    item.disabled = !permitido || agotado || otroDocente;
                    item.classList.toggle('selector-agotado', permitido && (agotado || otroDocente));
                    if (!permitido) {
                        item.title = permitidos.length === 0
                            ? 'Esta materia no tiene docentes calificados en el catalogo del plan de estudios.'
                            : 'Este docente no esta asignado a la materia seleccionada.';
                    } else if (otroDocente) {
                        item.title = 'Esta materia ya tiene un docente asignado en este horario. Usa "Cambiar docente de la materia" para reasignarla.';
                    } else if (agotado) {
                        item.title = 'Este docente ya no tiene bloques disponibles.';
                    } else if (cambiandoDocente && docenteAsignado !== null && id !== docenteAsignado) {
                        item.title = 'Selecciona este docente para reasignar todas las horas de la materia.';
                    } else {
                        item.title = '';
                    }
                });

                document.querySelectorAll('.salon-item').forEach(function (item) {
                    const agotado = celdasOcupadas(ocupacionesSalones, item.dataset.id).length >= total;
                    item.disabled = agotado;
                    item.classList.toggle('selector-agotado', agotado);
                });
            }

            function actualizarContadores() {
                // Cada materia muestra cuántas horas lleva usadas respecto a su máximo semanal.
                document.querySelectorAll('.materia-item').forEach(function (item) {
                    const id = item.dataset.id;
                    const limite = Number(item.dataset.horas);
                    const usadas = horasUsadas(id);
                    const contador = item.querySelector('.materia-contador');

                    if (contador) {
                        contador.textContent = usadas + ' / ' + limite + ' h';
                    }
                    item.classList.toggle('materia-agotada', usadas >= limite);
                });
            }

            function actualizarResumen() {
                const materia = seleccion.materia ? seleccion.materia.dataset.nombre : 'Sin materia';
                const docente = seleccion.docente ? seleccion.docente.dataset.nombre : 'Sin docente';
                const salon = seleccion.salon ? seleccion.salon.dataset.nombre : 'Sin salón';
                const horas = seleccion.materia
                    ? horasUsadas(seleccion.materia.dataset.id) + ' / ' + seleccion.materia.dataset.horas + ' h'
                    : '—';

                const formacion = seleccion.docente ? seleccion.docente.dataset.formacion : '';
                const carga = seleccion.docente
                    ? seleccion.docente.dataset.carga + ' / ' + seleccion.docente.dataset.limite + ' h'
                    : '—';

                resumen.innerHTML = '<span><strong>Materia:</strong> ' + escapar(materia) + '</span>' +
                    '<span><strong>Docente:</strong> ' + escapar(docente) + '</span>' +
                    '<span><strong>Salón:</strong> ' + escapar(salon) + '</span>' +
                    '<span><strong>Horas materia:</strong> ' + escapar(horas) + '</span>' +
                    '<span><strong>Carga docente:</strong> ' + escapar(carga) + '</span>' +
                    (formacion
                        ? '<span class="resumen-formacion"><strong>Formación:</strong> ' + escapar(formacion) + '</span>'
                        : '');
            }

            function renderCeldas() {
                // Pinta las asignaciones actuales y marca como ocupadas las celdas bloqueadas por docente o salón.
                document.querySelectorAll('.celda-horario').forEach(function (celda) {
                    const clave = claveCelda(celda.dataset.dia, celda.dataset.inicio, celda.dataset.fin);
                    const asignacion = asignaciones[clave];

                    celda.classList.remove('celda-bloqueada');
                    delete celda.dataset.bloqueada;
                    celda.title = '';

                    if (!asignacion) {
                        const motivo = motivoBloqueo(celda);
                        celda.classList.remove('celda-asignada');

                        if (motivo) {
                            celda.classList.add('celda-bloqueada');
                            celda.dataset.bloqueada = '1';
                            celda.title = motivo;
                            celda.innerHTML = '<span class="celda-bloqueo"><i class="fas fa-lock"></i> Ocupado</span>';
                        } else {
                            celda.innerHTML = '<span class="celda-vacia">—</span>';
                        }
                        return;
                    }

                    celda.classList.add('celda-asignada');
                    celda.innerHTML = '<strong>' + escapar(asignacion.materia) + '</strong>' +
                        '<small>' + escapar(asignacion.docente) + ' · ' + escapar(asignacion.salon) + '</small>' +
                        '<button type="button" class="celda-quitar" title="Quitar asignación">×</button>';
                });
            }

            function renderOcultos() {
                // Sincroniza las celdas con los campos ocultos que se envían al guardar el horario.
                if (!container) return;
                container.innerHTML = '';
                let indice = 0;

                Object.entries(asignaciones).forEach(function ([clave, asignacion]) {
                    const partes = clave.split('|');
                    const valores = {
                        dia: partes[0],
                        inicio: partes[1],
                        fin: partes[2],
                        id_materia: asignacion.id_materia,
                        id_docente: asignacion.id_docente,
                        id_salon: asignacion.id_salon
                    };

                    Object.entries(valores).forEach(function ([campo, valor]) {
                        const entrada = document.createElement('input');
                        entrada.type = 'hidden';
                        entrada.name = 'celdas[' + indice + '][' + campo + ']';
                        entrada.value = valor;
                        container.appendChild(entrada);
                    });

                    indice++;
                });
            }

            function actualizarAccionesHorario() {
                if (!accionesHorario || !btnCambiarDocente) return;
                const idMateria = seleccion.materia ? Number(seleccion.materia.dataset.id) : null;
                const tieneAsignacion = idMateria !== null && docenteDeMateria(idMateria) !== null;
                accionesHorario.style.display = tieneAsignacion ? '' : 'none';
                btnCambiarDocente.disabled = !tieneAsignacion;
                if (ayudaCambiarDocente) {
                    ayudaCambiarDocente.style.display = cambiandoDocente ? '' : 'none';
                }
                btnCambiarDocente.innerHTML = cambiandoDocente
                    ? '<i class="fas fa-xmark"></i> Cancelar cambio de docente'
                    : '<i class="fas fa-user-pen"></i> Cambiar docente de la materia';
            }

            function reasignarDocenteMateria(idMateria, docenteItem) {
                const nuevoId = Number(docenteItem.dataset.id);
                const nuevoNombre = docenteItem.dataset.nombre;
                const clavesMateria = Object.keys(asignaciones).filter(function (clave) {
                    return Number(asignaciones[clave].id_materia) === Number(idMateria);
                });

                const conflictos = [];
                clavesMateria.forEach(function (clave) {
                    const partes = clave.split('|');
                    const dia = partes[0];
                    const inicio = (partes[1] || '').substr(0, 5);
                    const fin = (partes[2] || '').substr(0, 5);
                    const etiqueta = dia + ' ' + inicio + '-' + fin;
                    const disponibles = disponibilidadDocentes[String(nuevoId)] || [];
                    if (Array.isArray(disponibles) && disponibles.length > 0 && !disponibles.includes(clave)) {
                        conflictos.push(etiqueta + ': el docente no tiene disponibilidad en ese horario.');
                        return;
                    }
                    const ocupadasDoc = celdasOcupadas(ocupacionesDocentes, String(nuevoId));
                    if (ocupadasDoc.includes(clave)) {
                        conflictos.push(etiqueta + ': el docente ya tiene clase en otro horario.');
                        return;
                    }
                    const idSalon = asignaciones[clave].id_salon;
                    const ocupadasSalon = celdasOcupadas(ocupacionesSalones, String(idSalon));
                    if (ocupadasSalon.includes(clave)) {
                        conflictos.push(etiqueta + ': el salón ya está ocupado en otro horario.');
                    }
                });

                if (conflictos.length > 0) {
                    cambiandoDocente = false;
                    actualizarAccionesHorario();
                    actualizarDisponibilidadSelector();
                    renderCeldas();
                    actualizarResumen();
                    const lista = '<ul style="margin:6px 0 0 18px;">' + conflictos.map(function (c) {
                        return '<li>' + escapar(c) + '</li>';
                    }).join('') + '</ul>';
                    resumen.innerHTML = '<span class="resumen-alerta"><strong>No se pudo cambiar el docente.</strong> Hay horas ocupadas/conflictivas:' + lista + '</span>';
                    return;
                }

                Object.keys(asignaciones).forEach(function (clave) {
                    if (Number(asignaciones[clave].id_materia) === Number(idMateria)) {
                        asignaciones[clave].id_docente = nuevoId;
                        asignaciones[clave].docente = nuevoNombre;
                    }
                });
                cambiandoDocente = false;
                seleccion.docente = docenteItem;
                document.querySelectorAll('.docente-item').forEach(function (otro) {
                    otro.classList.remove('seleccion-activo');
                });
                docenteItem.classList.add('seleccion-activo');
                renderCeldas();
                renderOcultos();
                actualizarContadores();
                actualizarDisponibilidadSelector();
                actualizarResumen();
                actualizarAccionesHorario();
                resumen.innerHTML += '<span class="resumen-formacion"><strong>Docente reasignado:</strong> ' + escapar(nuevoNombre) + ' (se mantuvieron materias y horas).</span>';
            }

            function configurarBuscador(id, selector) {
                const buscador = document.getElementById(id);
                if (!buscador) return;

                buscador.addEventListener('input', function () {
                    const texto = buscador.value.toLowerCase().trim();
                    document.querySelectorAll(selector).forEach(function (item) {
                        const ocultoPorFiltro = item.classList.contains('selector-oculto');
                        item.hidden = ocultoPorFiltro || !item.textContent.toLowerCase().includes(texto);
                    });
                });
            }

            function docentesPermitidosParaMateria(idMateria) {
                // Solo los docentes asignados a la materia en el catalogo del plan.
                // Una lista vacia significa que la materia no tiene docentes y no se puede asignar.
                const lista = docentesPorMateria[String(idMateria)] || docentesPorMateria[idMateria];
                return Array.isArray(lista) ? lista.map(function (id) { return Number(id); }) : [];
            }

            function habilitarDocentes() {
                if (buscadorDocente) buscadorDocente.disabled = false;
                panelDocente.classList.remove('panel-bloqueado');
                const permitidos = seleccion.materia ? docentesPermitidosParaMateria(seleccion.materia.dataset.id) : [];
                document.querySelectorAll('.docente-item').forEach(function (item) {
                    const id = Number(item.dataset.id);
                    const permitido = permitidos.includes(id);
                    item.disabled = !permitido;
                    item.classList.toggle('selector-oculto', !permitido);
                    item.style.display = permitido ? '' : 'none';
                    if (!permitido) {
                        item.classList.remove('seleccion-activo');
                        item.title = permitidos.length === 0
                            ? 'Esta materia no tiene docentes calificados en el catalogo del plan de estudios.'
                            : 'Este docente no esta asignado a la materia seleccionada.';
                    }
                });
                if (seleccion.docente && seleccion.docente.style.display === 'none') {
                    seleccion.docente = null;
                }
                actualizarDisponibilidadSelector();
            }

            function habilitarSalones() {
                if (buscadorSalon) buscadorSalon.disabled = false;
                panelSalon.classList.remove('panel-bloqueado');
                document.querySelectorAll('.salon-item').forEach(function (item) {
                    item.disabled = false;
                });
                actualizarDisponibilidadSelector();
            }

            function seleccionarDocente(item) {
                if (item.disabled || !seleccion.materia) return false;

                document.querySelectorAll('.docente-item').forEach(function (otro) {
                    otro.classList.remove('seleccion-activo');
                });
                item.classList.add('seleccion-activo');
                seleccion.docente = item;
                actualizarDisponibilidadSelector();
                habilitarSalones();
                renderCeldas();
                actualizarResumen();

                return true;
            }

            function bloquearSalones() {
                if (buscadorSalon) {
                    buscadorSalon.disabled = true;
                    buscadorSalon.value = '';
                }
                panelSalon.classList.add('panel-bloqueado');
                document.querySelectorAll('.salon-item').forEach(function (item) {
                    item.disabled = true;
                    item.classList.remove('seleccion-activo');
                });
                seleccion.salon = null;
            }

            if (hayGrupo) {
                // Se activan buscadores y eventos solo cuando existe un grupo cargado.
                configurarBuscador('buscar-materia', '.materia-item');
                configurarBuscador('buscar-docente', '.docente-item');
                configurarBuscador('buscar-salon', '.salon-item');

                if (btnCambiarDocente) {
                    btnCambiarDocente.addEventListener('click', function () {
                        if (!seleccion.materia) return;
                        const idDocenteAsignado = docenteDeMateria(seleccion.materia.dataset.id);
                        if (idDocenteAsignado === null) return;
                        cambiandoDocente = !cambiandoDocente;
                        actualizarDisponibilidadSelector();
                        actualizarAccionesHorario();
                        if (cambiandoDocente) {
                            resumen.innerHTML = '<span class="resumen-alerta">Modo cambio de docente: selecciona otro docente permitido para reasignar todas las horas de esta materia.</span>';
                        } else {
                            actualizarResumen();
                        }
                    });
                }

                const botonLimpiar = document.getElementById('boton-limpiar-horario');
                if (botonLimpiar) {
                    botonLimpiar.addEventListener('click', function () {
                        if (Object.keys(asignaciones).length === 0) {
                            resumen.innerHTML = '<span class="resumen-alerta">El horario ya está vacío.</span>';
                            return;
                        }

                        const confirmado = window.confirm(
                            '¿Quitar todas las asignaciones de este horario? Después deberás guardar para aplicar el cambio.'
                        );
                        if (!confirmado) {
                            return;
                        }

                        Object.keys(asignaciones).forEach(function (clave) {
                            delete asignaciones[clave];
                        });

                        document.querySelectorAll('.materia-item, .docente-item, .salon-item').forEach(function (item) {
                            item.classList.remove('seleccion-activo');
                        });
                        seleccion.materia = null;
                        seleccion.docente = null;
                        seleccion.salon = null;
                        cambiandoDocente = false;

                        renderCeldas();
                        renderOcultos();
                        actualizarContadores();
                        actualizarDisponibilidadSelector();
                        actualizarAccionesHorario();
                        resumen.innerHTML = '<span class="resumen-alerta">Horario limpio. Guarda el horario para confirmar los cambios.</span>';
                    });
                }

                document.querySelectorAll('.materia-item').forEach(function (item) {
                    item.addEventListener('click', function () {
                        const limite = Number(item.dataset.horas);
                        const materiaCompleta = horasUsadas(item.dataset.id) >= limite;

                        document.querySelectorAll('.materia-item').forEach(function (otro) {
                            otro.classList.remove('seleccion-activo');
                        });
                        item.classList.add('seleccion-activo');
                        seleccion.materia = item;
                        seleccion.docente = null;
                        cambiandoDocente = false;

                        document.querySelectorAll('.docente-item').forEach(function (docente) {
                            docente.disabled = false;
                            docente.classList.remove('seleccion-activo');
                        });
                        habilitarDocentes();
                        bloquearSalones();

                        const permitidos = docentesPermitidosParaMateria(item.dataset.id);
                        const hayDocentesPermitidos = permitidos.some(function(id){
                            const el = document.querySelector('.docente-item[data-id="' + id + '"]');
                            return !!el;
                        });
                        if (permitidos.length === 0 || !hayDocentesPermitidos) {
                            actualizarResumen();
                            resumen.innerHTML += '<span class="resumen-alerta">Esta materia no tiene docentes calificados asignados en el catálogo. Asigna docentes en Catálogos > Materias.</span>';
                        }

                        const idDocenteAsignado = docenteDeMateria(item.dataset.id);
                        if (idDocenteAsignado !== null) {
                            const docenteAsignado = document.querySelector(
                                '.docente-item[data-id="' + idDocenteAsignado + '"]'
                            );
                            if (docenteAsignado && seleccionarDocente(docenteAsignado)) {
                                resumen.innerHTML += '<span class="resumen-formacion"><strong>Docente fijo de la materia:</strong> '
                                    + escapar(seleccion.docente.dataset.nombre) + '</span>';
                            } else {
                                actualizarDisponibilidadSelector();
                                renderCeldas();
                                actualizarResumen();
                                resumen.innerHTML += '<span class="resumen-alerta">El docente asignado a esta materia no está disponible. Quita sus celdas para cambiarlo.</span>';
                            }
                        } else {
                            actualizarDisponibilidadSelector();
                            renderCeldas();
                            actualizarResumen();
                        }
                        actualizarAccionesHorario();
                        if (materiaCompleta) {
                            resumen.innerHTML += '<span class="resumen-alerta">Esta materia ya alcanzó su límite de ' + limite + ' horas. Puedes cambiar su docente o quitar una celda para reasignarla.</span>';
                        }
                    });
                });

                document.querySelectorAll('.docente-item').forEach(function (item) {
                    item.addEventListener('click', function () {
                        if (item.disabled || !seleccion.materia) return;

                        const idDocenteAsignado = docenteDeMateria(seleccion.materia.dataset.id);
                        if (idDocenteAsignado !== null && Number(item.dataset.id) !== idDocenteAsignado) {
                            if (cambiandoDocente) {
                                const idMateria = Number(seleccion.materia.dataset.id);
                                const confirmado = window.confirm('¿Cambiar el docente de esta materia en todas sus horas asignadas? Las materias y horas se mantendrán.');
                                if (!confirmado) return;
                                reasignarDocenteMateria(idMateria, item);
                                return;
                            }
                            resumen.innerHTML = '<span class="resumen-alerta">Esta materia ya tiene un docente asignado en este horario. Usa "Cambiar docente de la materia" para reasignarlo.</span>';
                            return;
                        }

                        seleccionarDocente(item);
                    });
                });

                document.querySelectorAll('.salon-item').forEach(function (item) {
                    item.addEventListener('click', function () {
                        if (item.disabled || !seleccion.docente) return;
                        document.querySelectorAll('.salon-item').forEach(function (otro) {
                            otro.classList.remove('seleccion-activo');
                        });
                        item.classList.add('seleccion-activo');
                        seleccion.salon = item;
                        renderCeldas();
                        actualizarResumen();
                    });
                });

                document.querySelectorAll('.celda-horario').forEach(function (celda) {
                    // Clic en la celda: quita la asignación o valida selección, cupo y límite de horas antes de asignar.
                    celda.addEventListener('click', function (evento) {
                        const clave = claveCelda(celda.dataset.dia, celda.dataset.inicio, celda.dataset.fin);

                        if (evento.target.classList.contains('celda-quitar')) {
                            delete asignaciones[clave];
                            renderCeldas();
                            renderOcultos();
                            actualizarContadores();
                            actualizarDisponibilidadSelector();
                            actualizarResumen();
                            return;
                        }

                        if (celda.classList.contains('celda-bloqueada')) {
                            resumen.innerHTML = '<span class="resumen-alerta">' + escapar(celda.title) + '</span>';
                            return;
                        }

                        if (!seleccion.materia || !seleccion.docente || !seleccion.salon) {
                            resumen.innerHTML = '<span class="resumen-alerta">Selecciona primero una materia, un docente y un salón.</span>';
                            return;
                        }

                        const idMateria = Number(seleccion.materia.dataset.id);
                        const limite = Number(seleccion.materia.dataset.horas);
                        const existente = asignaciones[clave];
                        const mismaMateria = existente && Number(existente.id_materia) === idMateria;

                        if (!mismaMateria && horasUsadas(idMateria) >= limite) {
                            resumen.innerHTML = '<span class="resumen-alerta">Esta materia ya alcanzó su límite de ' + limite + ' horas.</span>';
                            return;
                        }

                        asignaciones[clave] = {
                            id_materia: idMateria,
                            id_docente: Number(seleccion.docente.dataset.id),
                            id_salon: Number(seleccion.salon.dataset.id),
                            materia: seleccion.materia.dataset.nombre,
                            docente: seleccion.docente.dataset.nombre,
                            salon: seleccion.salon.dataset.nombre
                        };

                        renderCeldas();
                        renderOcultos();
                        actualizarContadores();
                        actualizarDisponibilidadSelector();
                        actualizarResumen();
                    });
                });
            }

            actualizarResumen();
            actualizarContadores();
            renderCeldas();
            renderOcultos();
        })();
    </script>
@endsection
