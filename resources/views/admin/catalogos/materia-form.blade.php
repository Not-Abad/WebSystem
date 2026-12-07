@extends('layouts.modulo')

@section('content')
    <a href="{{ route('admin.catalogos.materias.plan', $plan) }}" class="btn-volver">
        <i class="fas fa-arrow-left"></i> Volver a materias del plan
    </a>

    @include('admin.catalogos._tabs')

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas {{ isset($materia) ? 'fa-pen' : 'fa-book-bookmark' }}"></i> Datos de la materia</h2>
            </div>
        </div>

        <form method="POST" action="{{ isset($materia) ? route('admin.catalogos.materias.actualizar', $materia) : route('admin.catalogos.materias.guardar', $plan) }}">
            @csrf
            @if (isset($materia))
                @method('PUT')
            @endif

            <div class="form-grid">
                <div class="form-campo">
                    <label for="clave">Clave <span style="color:#0066ff;">*</span></label>
                    <input type="text" id="clave" name="clave" value="{{ old('clave', $materia->clave ?? '') }}"
                           required maxlength="25" pattern="[A-Za-z0-9\-]+" placeholder="Ej. MAT-101">
                </div>

                <div class="form-campo">
                    <label for="id_semestre">Semestre <span style="color:#0066ff;">*</span></label>
                    <select id="id_semestre" name="id_semestre" required>
                        @foreach ($semestres as $id => $nombre)
                            <option value="{{ $id }}" @selected(old('id_semestre', $materia->id_semestre ?? '') == $id)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-campo form-campo-ancho">
                    <label for="nombre">Nombre de la materia <span style="color:#0066ff;">*</span></label>
                    <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $materia->nombre ?? '') }}"
                           required maxlength="120">
                </div>

                <div class="form-campo">
                    <label for="tipo_materia">Tipo de materia <span style="color:#0066ff;">*</span></label>
                    <select id="tipo_materia" name="tipo_materia" required>
                        @foreach ($tipos as $tipo)
                            <option value="{{ $tipo }}" @selected(old('tipo_materia', $materia->tipo_materia ?? 'Basica') === $tipo)>{{ $tipo }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-campo">
                    <label for="horas_semana">Horas por semana <span style="color:#0066ff;">*</span></label>
                    <input type="number" id="horas_semana" name="horas_semana"
                           value="{{ old('horas_semana', $materia->horas_semana ?? 5) }}" required min="1" max="40">
                    <small>Límite máximo de bloques de esta materia en el horario.</small>
                </div>

                <div class="form-campo" style="grid-column: 1 / -1;">
                    <input type="hidden" name="es_tronco_comun" value="0">
                    <label class="form-campo-check">
                        <input type="checkbox" id="es_tronco_comun" name="es_tronco_comun" value="1"
                               @checked(old('es_tronco_comun', $materia->es_tronco_comun ?? false))>
                        Materia de tronco común (visible para todas las áreas desde 5º semestre)
                    </label>
                </div>

                <div id="campo-capacitacion" class="form-campo">
                    <label for="id_capacitacion">Capacitación <span style="color:#0066ff;">*</span></label>
                    <select id="id_capacitacion" name="id_capacitacion">
                        <option value="">Selecciona la capacitación</option>
                        @foreach ($capacitaciones as $id => $nombre)
                            <option value="{{ $id }}" @selected(old('id_capacitacion', $materia->id_capacitacion ?? '') == $id)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="campo-area" class="form-campo">
                    <label for="id_area_propedeutica">Área propedéutica <span style="color:#0066ff;">*</span></label>
                    <select id="id_area_propedeutica" name="id_area_propedeutica">
                        <option value="">Selecciona el área</option>
                        @foreach ($areas as $id => $nombre)
                            <option value="{{ $id }}" @selected(old('id_area_propedeutica', $materia->id_area_propedeutica ?? '') == $id)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>

                @php
                    $seleccion = collect(old('docentes_calificados', $docentesSeleccionados ?? []))
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    $docentesDetalle = $docentesDetalle ?? [];
                @endphp

                <div class="form-campo form-campo-ancho">
                    <label>Docentes calificados para esta materia</label>
                    <small class="selector-docentes-ayuda">
                        Selecciona los maestros que pueden impartirla. Al crear el horario solo aparecerán estos
                        docentes para esta materia. Si no seleccionas ninguno, se mostrarán todos los docentes
                        activos (compatibilidad).
                    </small>

                    @if (count($docentesDetalle) === 0)
                        <p class="texto-sutil">No hay docentes activos registrados.</p>
                    @else
                        <div class="selector-docentes" data-selector-docentes>
                            <div class="selector-docentes-barra">
                                <div class="selector-docentes-buscar">
                                    <i class="fas fa-magnifying-glass"></i>
                                    <input type="search" data-docente-buscar
                                           placeholder="Buscar por nombre, correo o formación…"
                                           autocomplete="off" aria-label="Buscar docente">
                                </div>
                                <div class="selector-docentes-filtro">
                                    <i class="fas fa-filter"></i>
                                    <select data-docente-filtro aria-label="Filtrar por formación académica">
                                        <option value="">Toda la formación</option>
                                        <option value="licenciatura">Licenciatura</option>
                                        <option value="especialidad">Especialidad</option>
                                        <option value="maestria">Maestría</option>
                                        <option value="doctorado">Doctorado</option>
                                    </select>
                                </div>
                            </div>

                            <div class="selector-docentes-cuerpo">
                                <div class="selector-docentes-lista" data-docente-lista>
                                    @foreach ($docentesDetalle as $docente)
                                        @php($marcado = in_array($docente['id'], $seleccion, true))
                                        <label class="docente-opcion {{ $marcado ? 'seleccionado' : '' }}"
                                               data-docente="{{ $docente['id'] }}"
                                               data-busqueda="{{ $docente['busqueda'] }}"
                                               data-licenciatura="{{ filled($docente['licenciatura']) ? 1 : 0 }}"
                                               data-especialidad="{{ filled($docente['especialidad']) ? 1 : 0 }}"
                                               data-maestria="{{ filled($docente['maestria']) ? 1 : 0 }}"
                                               data-doctorado="{{ filled($docente['doctorado']) ? 1 : 0 }}">
                                            <input type="checkbox" name="docentes_calificados[]"
                                                   value="{{ $docente['id'] }}" @checked($marcado)>
                                            <span class="docente-opcion-avatar">
                                                @if ($docente['foto'])
                                                    <img src="{{ $docente['foto'] }}" alt="">
                                                @else
                                                    {{ $docente['iniciales'] }}
                                                @endif
                                            </span>
                                            <span class="docente-opcion-datos">
                                                <strong>{{ $docente['nombre'] }}</strong>
                                                <small>{{ $docente['nivel'] }}</small>
                                            </span>
                                            <span class="docente-opcion-check" aria-hidden="true">
                                                <i class="fas fa-check"></i>
                                            </span>
                                        </label>
                                    @endforeach
                                    <p class="selector-docentes-vacio" data-docente-vacio hidden>
                                        <i class="fas fa-user-slash"></i>
                                        No se encontraron docentes con ese criterio.
                                    </p>
                                </div>

                                <aside class="selector-docentes-preview" data-docente-preview>
                                    <div class="preview-vacio" data-docente-preview-vacio>
                                        <i class="fas fa-user-graduate"></i>
                                        <p>Selecciona un docente para ver su perfil académico.</p>
                                    </div>
                                    <div class="preview-contenido" data-docente-preview-contenido hidden>
                                        <div class="preview-cabecera">
                                            <span class="preview-avatar" data-preview-avatar></span>
                                            <div>
                                                <strong data-preview-nombre></strong>
                                                <small data-preview-nivel></small>
                                            </div>
                                        </div>
                                        <dl class="preview-grados" data-preview-grados></dl>
                                        <p class="preview-correo" data-preview-correo></p>
                                    </div>
                                </aside>
                            </div>

                            <div class="selector-docentes-pie">
                                <span>
                                    <i class="fas fa-user-check"></i>
                                    <strong data-docente-contador>{{ count($seleccion) }}</strong>
                                    docente(s) seleccionado(s)
                                </span>
                                <button type="button" class="btn-modulo btn-secundario btn-mini" data-docente-limpiar>
                                    Limpiar selección
                                </button>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="form-campo form-campo-ancho">
                    <label for="descripcion">Descripción</label>
                    <textarea id="descripcion" name="descripcion" rows="3">{{ old('descripcion', $materia->descripcion ?? '') }}</textarea>
                </div>

                <div class="form-campo form-campo-ancho">
                    <label for="objetivo">Objetivo</label>
                    <textarea id="objetivo" name="objetivo" rows="3">{{ old('objetivo', $materia->objetivo ?? '') }}</textarea>
                </div>

                <div class="form-campo-ancho">
                    @include('components.ruta-archivo', [
                        'id' => 'programa_pdf_ruta',
                        'name' => 'programa_pdf_ruta',
                        'etiqueta' => 'Programa (PDF)',
                        'valor' => old('programa_pdf_ruta', $materia->programa_pdf_ruta ?? ''),
                        'placeholder' => 'programas/materia.pdf',
                    ])
                </div>

                @if (isset($materia))
                    <input type="hidden" name="is_active" value="0">
                    <div class="form-campo" style="grid-column: 1 / -1;">
                        <label class="form-campo-check">
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $materia->is_active))>
                            Materia activa
                        </label>
                    </div>
                @endif
            </div>

            <div class="form-acciones">
                <button type="submit" class="btn-modulo btn-primario">
                    <i class="fas fa-floppy-disk"></i> {{ isset($materia) ? 'Actualizar materia' : 'Guardar materia' }}
                </button>
                <a href="{{ route('admin.catalogos.materias.plan', $plan) }}" class="btn-modulo btn-secundario">Cancelar</a>
            </div>
        </form>
    </section>

    <script>
        (function () {
            const raiz = document.querySelector('[data-selector-docentes]');
            if (! raiz) {
                return;
            }

            const docentes = @json($docentesDetalle ?? []);
            const indice = new Map(docentes.map((docente) => [String(docente.id), docente]));
            const opciones = Array.from(raiz.querySelectorAll('.docente-opcion'));
            const buscar = raiz.querySelector('[data-docente-buscar]');
            const filtro = raiz.querySelector('[data-docente-filtro]');
            const vacio = raiz.querySelector('[data-docente-vacio]');
            const contador = raiz.querySelector('[data-docente-contador]');
            const limpiar = raiz.querySelector('[data-docente-limpiar]');
            const previewVacio = raiz.querySelector('[data-docente-preview-vacio]');
            const previewContenido = raiz.querySelector('[data-docente-preview-contenido]');
            const previewAvatar = raiz.querySelector('[data-preview-avatar]');
            const previewNombre = raiz.querySelector('[data-preview-nombre]');
            const previewNivel = raiz.querySelector('[data-preview-nivel]');
            const previewGrados = raiz.querySelector('[data-preview-grados]');
            const previewCorreo = raiz.querySelector('[data-preview-correo]');

            const etiquetas = {
                licenciatura: 'Licenciatura',
                especialidad: 'Especialidad',
                maestria: 'Maestría',
                doctorado: 'Doctorado',
            };

            const busquedas = new Map(opciones.map((opcion) => [
                opcion,
                normalizar(opcion.dataset.busqueda),
            ]));

            function normalizar(texto) {
                return String(texto || '')
                    .toLowerCase()
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '');
            }

            function actualizarContador() {
                const total = opciones.filter((opcion) => opcion.querySelector('input').checked).length;
                contador.textContent = total;
            }

            function mostrarPreview(id) {
                const docente = indice.get(String(id));

                if (! docente) {
                    previewVacio.hidden = false;
                    previewContenido.hidden = true;
                    return;
                }

                previewVacio.hidden = true;
                previewContenido.hidden = false;
                previewNombre.textContent = docente.nombre;
                previewNivel.textContent = docente.nivel;
                previewCorreo.textContent = docente.correo || 'Sin correo institucional registrado';

                previewAvatar.innerHTML = '';
                if (docente.foto) {
                    const img = document.createElement('img');
                    img.src = docente.foto;
                    img.alt = '';
                    previewAvatar.appendChild(img);
                } else {
                    previewAvatar.textContent = docente.iniciales;
                }

                previewGrados.innerHTML = '';
                let agregados = 0;

                Object.keys(etiquetas).forEach((campo) => {
                    if (! docente[campo]) {
                        return;
                    }

                    const termino = document.createElement('dt');
                    termino.textContent = etiquetas[campo];
                    const valor = document.createElement('dd');
                    valor.textContent = docente[campo];
                    previewGrados.append(termino, valor);
                    agregados++;
                });

                if (agregados === 0) {
                    const aviso = document.createElement('dd');
                    aviso.className = 'preview-sin-formacion';
                    aviso.textContent = 'Sin formación académica registrada.';
                    previewGrados.appendChild(aviso);
                }
            }

            function filtrar() {
                const termino = normalizar(buscar.value.trim());
                const criterio = filtro.value;
                let visibles = 0;

                opciones.forEach((opcion) => {
                    const coincideTexto = termino === '' || busquedas.get(opcion).includes(termino);
                    const coincideCriterio = criterio === '' || opcion.dataset[criterio] === '1';
                    const visible = coincideTexto && coincideCriterio;
                    opcion.style.display = visible ? '' : 'none';
                    if (visible) {
                        visibles++;
                    }
                });

                vacio.hidden = visibles > 0;
            }

            opciones.forEach((opcion) => {
                const checkbox = opcion.querySelector('input');

                checkbox.addEventListener('change', () => {
                    opcion.classList.toggle('seleccionado', checkbox.checked);
                    actualizarContador();
                    mostrarPreview(opcion.dataset.docente);
                });

                opcion.addEventListener('mouseenter', () => mostrarPreview(opcion.dataset.docente));
                opcion.addEventListener('focusin', () => mostrarPreview(opcion.dataset.docente));
            });

            buscar.addEventListener('input', filtrar);
            filtro.addEventListener('change', filtrar);

            limpiar.addEventListener('click', () => {
                opciones.forEach((opcion) => {
                    const checkbox = opcion.querySelector('input');
                    checkbox.checked = false;
                    opcion.classList.remove('seleccionado');
                });
                actualizarContador();
                previewVacio.hidden = false;
                previewContenido.hidden = true;
            });

            actualizarContador();
            const primero = opciones.find((opcion) => opcion.querySelector('input').checked);
            if (primero) {
                mostrarPreview(primero.dataset.docente);
            }
        })();
    </script>

    <script>
        (function () {
            const tipo = document.getElementById('tipo_materia');
            const semestre = document.getElementById('id_semestre');
            const tronco = document.getElementById('es_tronco_comun');
            const campoCapacitacion = document.getElementById('campo-capacitacion');
            const campoArea = document.getElementById('campo-area');
            const capacitacion = document.getElementById('id_capacitacion');
            const area = document.getElementById('id_area_propedeutica');
            const semestresArea = @json($semestresArea);

            function alternar() {
                const conCapacitacion = tipo.value === 'Capacitacion';
                campoCapacitacion.style.display = conCapacitacion ? '' : 'none';
                capacitacion.disabled = !conCapacitacion;
                if (conCapacitacion) {
                    capacitacion.setAttribute('required', 'required');
                } else {
                    capacitacion.removeAttribute('required');
                    capacitacion.value = '';
                }

                const conArea = semestresArea.includes(Number(semestre.value)) && ! tronco.checked;
                campoArea.style.display = conArea ? '' : 'none';
                area.disabled = !conArea;
                if (conArea) {
                    area.setAttribute('required', 'required');
                } else {
                    area.removeAttribute('required');
                    area.value = '';
                }
            }

            tipo.addEventListener('change', alternar);
            semestre.addEventListener('change', alternar);
            tronco.addEventListener('change', alternar);
            alternar();
        })();
    </script>
@endsection
