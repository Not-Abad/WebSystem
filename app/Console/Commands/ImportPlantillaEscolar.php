<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class ImportPlantillaEscolar extends Command
{
    protected $signature = 'import:plantilla-escolar
        {--path=database/data/plantilla_escolar : Carpeta con los CSV de la plantilla}
        {--fresh : Elimina datos previos importados (conserva los 5 usuarios base) antes de cargar}';

    protected $description = 'Importa la plantilla escolar (docentes, alumnos, grupos, materias, horarios y APA/CAPA) al sistema.';

    /** @var array<string, string> */
    private array $baseUsernames = [
        'superadmin',
        'admin.escolar',
        'docente.historia',
        'alumno.prueba',
        'tutor.prueba',
    ];

    public function handle(): int
    {
        $dir = $this->resolverRuta((string) $this->option('path'));
        if (! is_dir($dir)) {
            $this->error("No existe la carpeta: {$dir}");
            return self::FAILURE;
        }

        $archivos = [
            'horas' => '01_horas_clase.csv',
            'plan' => '02_plan_estudios.csv',
            'actividades' => '03_actividades_apa_capa.csv',
            'salones' => '04_salones.csv',
            'grupos' => '05_grupos.csv',
            'docentes' => '06_docentes.csv',
            'asignacion' => '07_asignacion_docente_grupo.csv',
            'alumnos' => '08_alumnos.csv',
            'horarios' => '09_horarios_grupos.csv',
            'secciones' => '10_secciones_apa_capa.csv',
            'horarios_secciones' => '11_horarios_secciones_apa_capa.csv',
            'horarios_docentes' => '12_horarios_docentes.csv',
        ];

        foreach ($archivos as $key => $nombre) {
            if (! is_file($dir.DIRECTORY_SEPARATOR.$nombre)) {
                $this->error("Falta el archivo requerido: {$nombre}");
                return self::FAILURE;
            }
        }

        $this->info('Leyendo CSV...');
        $plan = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['plan']);
        $actividades = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['actividades']);
        $salonesCsv = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['salones']);
        $gruposCsv = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['grupos']);
        $docentesCsv = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['docentes']);
        $asignaciones = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['asignacion']);
        $alumnosCsv = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['alumnos']);
        $horariosCsv = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['horarios']);
        $secciones = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['secciones']);
        $horariosSecciones = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['horarios_secciones']);
        $horariosDocentes = $this->leerCsv($dir.DIRECTORY_SEPARATOR.$archivos['horarios_docentes']);

        $this->info('Importando...');

        $inicio = microtime(true);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::transaction(function () use (
                $plan, $actividades, $salonesCsv, $gruposCsv, $docentesCsv, $asignaciones,
                $alumnosCsv, $horariosCsv, $secciones, $horariosSecciones, $horariosDocentes
            ) {
                $this->limpiarDatosPrevios();
                $ctx = $this->importarCatalogos($plan, $actividades, $salonesCsv, $gruposCsv);
                $ctx = array_merge($ctx, $this->importarDocentes($docentesCsv, $ctx));
                $ctx = array_merge($ctx, $this->importarAlumnos($alumnosCsv, $ctx, $secciones));
                $this->importarClasesYHorarios($asignaciones, $horariosCsv, $ctx);
                $this->importarMateriaDocente($docentesCsv, $asignaciones, $ctx);
                $this->importarHorariosTrabajoDocente($horariosDocentes, $ctx);
                $this->resumen($ctx);
            });
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $seg = round(microtime(true) - $inicio, 1);
        $this->info("Importación completada en {$seg}s.");

        return self::SUCCESS;
    }

    private function resolverRuta(string $path): string
    {
        if (preg_match('/^[A-Za-z]:\\\\|^\//', $path) === 1) {
            return $path;
        }
        return base_path($path);
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function leerCsv(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException("No se pudo leer {$path}");
        }
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $enc = mb_detect_encoding($raw, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true) ?: 'Windows-1252';
        if ($enc !== 'UTF-8') {
            $raw = mb_convert_encoding($raw, 'UTF-8', $enc);
        }
        $lineas = preg_split('/\r\n|\n|\r/', trim($raw));
        if (! $lineas || count($lineas) < 2) {
            return [];
        }
        $cabecera = array_map('trim', str_getcsv((string) array_shift($lineas)));
        $filas = [];
        foreach ($lineas as $linea) {
            if (trim($linea) === '') {
                continue;
            }
            $valores = str_getcsv($linea);
            $fila = [];
            foreach ($cabecera as $i => $nombre) {
                $fila[$nombre] = trim((string) ($valores[$i] ?? ''));
            }
            $filas[] = $fila;
        }
        return $filas;
    }

    private function limpiarDatosPrevios(): void
    {
        $this->line(' - Limpiando datos previos (conservando usuarios base)...');

        $tablasMovimiento = [
            'calificaciones', 'aceptaciones_criterios', 'criterios_evaluacion', 'evaluaciones',
            'asistencias', 'kardex_materias', 'recursamientos', 'reinco_exportaciones',
            'horarios', 'clases', 'materia_docente', 'horarios_trabajo_docente',
            'inscripciones_grupo', 'plantillas_horario',
        ];
        foreach ($tablasMovimiento as $tabla) {
            if (Schema::hasTable($tabla)) {
                DB::table($tabla)->delete();
            }
        }

        // Eliminar alumnos/tutores/docentes importados (todos menos los vinculados a usuarios base).
        $idsBase = DB::table('usuarios')->whereIn('username', $this->baseUsernames)->pluck('id_usuario')->all();
        $idsAlumnosBase = Schema::hasTable('alumnos')
            ? DB::table('alumnos')->whereIn('id_usuario', $idsBase)->pluck('id_alumno')->all()
            : [];

        if (Schema::hasTable('alumno_tutores')) {
            $q = DB::table('alumno_tutores');
            if ($idsAlumnosBase !== []) {
                $q->whereNotIn('id_alumno', $idsAlumnosBase);
            }
            $q->delete();
        }

        if (Schema::hasTable('alumnos')) {
            DB::table('alumnos')->whereNotIn('id_usuario', $idsBase)->delete();
        }
        if (Schema::hasTable('tutores')) {
            DB::table('tutores')->whereNotIn('id_usuario', $idsBase)->delete();
        }
        if (Schema::hasTable('docentes')) {
            DB::table('docentes')->whereNotIn('id_usuario', $idsBase)->delete();
        }
        if (Schema::hasTable('administradores')) {
            DB::table('administradores')->whereNotIn('id_usuario', $idsBase)->delete();
        }

        DB::table('usuarios')->whereNotIn('username', $this->baseUsernames)->delete();

        // Limpiar catálogos que se reimportan.
        DB::table('grupos')->delete();
        DB::table('materias')->delete();
        DB::table('salones')->delete();
        // capacitaciones/areas se actualizan por nombre.
    }

    /**
     * @param  array<int,array<string,string>>  $plan
     * @param  array<int,array<string,string>>  $actividades
     * @param  array<int,array<string,string>>  $salonesCsv
     * @param  array<int,array<string,string>>  $gruposCsv
     * @return array<string,mixed>
     */
    private function importarCatalogos(array $plan, array $actividades, array $salonesCsv, array $gruposCsv): array
    {
        $this->line(' - Catálogos...');

        // Áreas: alinear con CSV. Conservamos 5 ids estables.
        $areasDeseadas = [
            1 => 'Físico-Matemática',
            2 => 'Humanidades y Ciencias Sociales',
            3 => 'Ciencias Sociales',
            4 => 'Químico-Biológica',
            5 => 'Económico-Administrativa',
        ];
        foreach ($areasDeseadas as $id => $nombre) {
            DB::table('areas_propedeuticas')->updateOrInsert(
                ['id_area_propedeutica' => $id],
                ['nombre' => $nombre, 'is_active' => true]
            );
        }
        // Desactivar la 3 (Ciencias Sociales separada) para evitar confusión; la 2 es la combinada del CSV.
        DB::table('areas_propedeuticas')->where('id_area_propedeutica', 3)->update(['is_active' => false]);

        $areaPorNombre = $this->mapearAreas();

        // Capacitaciones: las 18 del CSV (CAPA) + ninguna extra.
        $capacitaciones = [];
        foreach ($actividades as $act) {
            if (($act['tipo'] ?? '') !== 'CAPA') {
                continue;
            }
            $nombre = $this->normalizarNombre($act['nombre'] ?? '');
            if ($nombre !== '' && ! in_array($nombre, $capacitaciones, true)) {
                $capacitaciones[] = $nombre;
            }
        }
        // Desactivar capacitaciones existentes que no estén en el CSV.
        DB::table('capacitaciones')->update(['is_active' => false]);
        $capacitacionIdPorNombre = [];
        $nextCapId = (int) (DB::table('capacitaciones')->max('id_capacitacion') ?? 0);
        foreach ($capacitaciones as $nombre) {
            $existente = DB::table('capacitaciones')->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();
            if ($existente) {
                DB::table('capacitaciones')->where('id_capacitacion', $existente->id_capacitacion)->update(['nombre' => $nombre, 'is_active' => true]);
                $capacitacionIdPorNombre[$this->claveNombre($nombre)] = (int) $existente->id_capacitacion;
            } else {
                $nextCapId++;
                DB::table('capacitaciones')->insert(['id_capacitacion' => $nextCapId, 'nombre' => $nombre, 'is_active' => true]);
                $capacitacionIdPorNombre[$this->claveNombre($nombre)] = $nextCapId;
            }
        }

        // Plan y periodos se conservan.
        $idPlan = (int) (DB::table('planes_estudio')->where('is_active', true)->value('id_plan') ?? 1);
        $periodos = DB::table('periodos_academicos')->get()->keyBy('temporada');
        $fechaFinAgoEne = $periodos->has('AGO_ENE') ? (string) $periodos['AGO_ENE']->fecha_fin : '2026-12-18';
        $fechaFinFebJul = $periodos->has('FEB_JUL') ? (string) $periodos['FEB_JUL']->fecha_fin : '2027-06-30';

        // Salones.
        $salonIdPorClave = [];
        $idSalon = 0;
        $loteSalones = [];
        $clavesUsadas = [];
        foreach ($salonesCsv as $s) {
            $nombreSalon = $this->normalizarNombre($s['salon'] ?? '');
            if ($nombreSalon === '') {
                continue;
            }
            $tipo = $s['tipo'] ?? 'Aula de grupo';
            $capacidad = match ($tipo) {
                'Aula de grupo' => 30,
                'Laboratorio de cómputo' => 35,
                default => 40,
            };
            $idSalon++;
            $clave = $this->claveSalon($nombreSalon, $tipo, $idSalon, $clavesUsadas);
            $clavesUsadas[$clave] = true;
            $loteSalones[] = [
                'id_salon' => $idSalon,
                'clave' => $clave,
                'nombre' => mb_substr($nombreSalon, 0, 100),
                'capacidad' => $capacidad,
                'edificio' => $this->edificioSalon($nombreSalon, $tipo),
                'is_active' => true,
            ];
            // Mapear por nombre original y por clave generada.
            $salonIdPorClave[$this->claveNombre($nombreSalon)] = $idSalon;
            $salonIdPorClave[$this->claveNombre($clave)] = $idSalon;
        }
        foreach (array_chunk($loteSalones, 200) as $chunk) {
            DB::table('salones')->insert($chunk);
        }

        // Materias.
        $materiaIdPorNombre = [];
        $materiaPorNombre = [];
        $idMateria = 0;
        $loteMaterias = [];
        foreach ($plan as $m) {
            $nombre = $this->normalizarNombre($m['materia'] ?? '');
            if ($nombre === '') {
                continue;
            }
            $idMateria++;
            $semestre = (int) ($m['semestre'] ?? 0);
            $tipoCsv = trim((string) ($m['tipo'] ?? ''));
            $tipo = match ($tipoCsv) {
                'Propedéutica' => 'Propedeutica',
                'Paraescolar' => 'Paraescolar',
                default => 'Basica',
            };
            $esTronco = $tipoCsv === 'Tronco común';
            $areaNombre = $this->normalizarNombre($m['area_propedeutica'] ?? '');
            $idArea = $this->resolverArea($areaNombre, $areaPorNombre);
            // Las materias propedéuticas del CSV no marcan tronco común.
            $loteMaterias[] = [
                'id_materia' => $idMateria,
                'id_plan' => $idPlan,
                'id_semestre' => $semestre,
                'id_capacitacion' => null,
                'id_area_propedeutica' => $idArea,
                'clave' => mb_substr($m['id_materia'] ?? ('MAT-'.$idMateria), 0, 25),
                'nombre' => mb_substr($nombre, 0, 120),
                'tipo_materia' => $tipo,
                'es_tronco_comun' => $esTronco || ($tipo === 'Basica' && $semestre <= 4),
                'horas_semana' => max(1, (int) ($m['horas_semana'] ?? 1)),
                'descripcion' => 'Materia importada del plan institucional.',
                'objetivo' => null,
                'programa_pdf_ruta' => null,
                'is_active' => true,
            ];
            $materiaIdPorNombre[$this->claveNombre($nombre)] = $idMateria;
            $materiaPorNombre[$this->claveNombre($nombre)] = $loteMaterias[array_key_last($loteMaterias)];
        }
        foreach (array_chunk($loteMaterias, 200) as $chunk) {
            DB::table('materias')->insert($chunk);
        }

        // Grupos.
        $grupoIdPorNombre = [];
        $grupoPorNombre = [];
        $idGrupo = 0;
        $loteGrupos = [];
        foreach ($gruposCsv as $g) {
            $nombre = trim((string) ($g['id_grupo'] ?? ''));
            if ($nombre === '') {
                continue;
            }
            $idGrupo++;
            $semestre = (int) ($g['semestre'] ?? 0);
            $areaNombre = $this->normalizarNombre($g['area_propedeutica'] ?? '');
            $idArea = $this->resolverArea($areaNombre, $areaPorNombre);
            $fechaFin = in_array($semestre, [1, 3, 5], true) ? $fechaFinAgoEne : $fechaFinFebJul;
            $fila = [
                'id_grupo' => $idGrupo,
                'id_semestre' => $semestre,
                'id_area_propedeutica' => $idArea,
                'id_plan' => $idPlan,
                'nombre' => mb_substr($nombre, 0, 15),
                'cupo_maximo' => max(1, (int) ($g['num_alumnos'] ?? 30)),
                'fecha_conclusion' => $fechaFin,
                'habilitado' => true,
                'vencimiento_procesado_at' => null,
            ];
            $loteGrupos[] = $fila;
            $grupoIdPorNombre[$nombre] = $idGrupo;
            $grupoPorNombre[$nombre] = $fila;
        }
        foreach (array_chunk($loteGrupos, 200) as $chunk) {
            DB::table('grupos')->insert($chunk);
        }

        $this->line('   áreas='.count($areasDeseadas).' capacitaciones='.count($capacitacionIdPorNombre).' salones='.count($salonIdPorClave).' materias='.count($materiaIdPorNombre).' grupos='.count($grupoIdPorNombre));

        return [
            'idPlan' => $idPlan,
            'areaPorNombre' => $areaPorNombre,
            'capacitacionIdPorNombre' => $capacitacionIdPorNombre,
            'salonIdPorClave' => $salonIdPorClave,
            'materiaIdPorNombre' => $materiaIdPorNombre,
            'materiaPorNombre' => $materiaPorNombre,
            'grupoIdPorNombre' => $grupoIdPorNombre,
            'grupoPorNombre' => $grupoPorNombre,
            'actividades' => $actividades,
        ];
    }

    /**
     * @param  array<int,array<string,string>>  $docentesCsv
     * @param  array<string,mixed>  $ctx
     * @return array<string,mixed>
     */
    private function importarDocentes(array $docentesCsv, array $ctx): array
    {
        $this->line(' - Docentes...');
        $ahora = now();
        $docenteIdPorCodigo = [];
        $docenteIdPorNombre = [];
        $loteUsuarios = [];
        $loteDocentes = [];

        // Obtener siguiente id_usuario disponible.
        $maxUsuario = (int) (DB::table('usuarios')->max('id_usuario') ?? 0);
        $maxDocente = (int) (DB::table('docentes')->max('id_docente') ?? 0);

        foreach ($docentesCsv as $i => $d) {
            $codigo = trim((string) ($d['id_docente'] ?? ''));
            $username = trim((string) ($d['usuario'] ?? ''));
            if ($codigo === '' || $username === '') {
                continue;
            }
            $maxUsuario++;
            $maxDocente++;

            $password = (string) ($d['contrasena'] ?? 'Prueba123!');
            $loteUsuarios[] = [
                'id_usuario' => $maxUsuario,
                'id_rol' => 3,
                'username' => mb_substr($username, 0, 60),
                'password_hash' => Hash::make($password, ['rounds' => 4]),
                'is_active' => true,
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
                'ultimo_acceso' => null,
                'two_factor_hash' => null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];

            $areaNombre = $this->normalizarNombre($d['area_propedeutica'] ?? '');
            $idArea = $this->resolverArea($areaNombre, $ctx['areaPorNombre']);
            $capNombre = $this->normalizarNombre($d['area_capacitacion'] ?? '');
            $idCap = $this->resolverCapacitacion($capNombre, $ctx['capacitacionIdPorNombre']);

            $correo = trim((string) ($d['correo_institucional'] ?? ''));
            if ($correo === '') {
                $correo = $username.'@plantel.edu.mx';
            }

            $rfc = strtoupper(trim((string) ($d['rfc'] ?? '')));
            $curp = strtoupper(trim((string) ($d['curp'] ?? '')));
            $matriculaRfc = $rfc !== '' ? $rfc : ($codigo);

            $loteDocentes[] = [
                'id_docente' => $maxDocente,
                'id_usuario' => $maxUsuario,
                'id_capacitacion' => $idCap,
                'id_area_propedeutica' => $idArea,
                'nombre' => mb_substr($this->normalizarNombre($d['nombre'] ?? ''), 0, 60),
                'apellido_paterno' => mb_substr($this->normalizarNombre($d['apellido_paterno'] ?? ''), 0, 60),
                'apellido_materno' => $this->nuloVacio(mb_substr($this->normalizarNombre($d['apellido_materno'] ?? ''), 0, 60)),
                'curp' => $curp !== '' ? mb_substr($curp, 0, 18) : null,
                'rfc' => $rfc !== '' ? mb_substr($rfc, 0, 20) : null,
                'matricula_rfc' => mb_substr($matriculaRfc, 0, 20),
                'correo_institucional' => mb_substr($correo, 0, 120),
                'horas_semanales' => max(1, (int) ($d['horas_semana'] ?? 18)),
                'licenciatura' => $this->nuloVacio(mb_substr($this->normalizarNombre($d['licenciatura'] ?? ''), 0, 120)),
                'especialidad' => $this->nuloVacio(mb_substr($this->normalizarNombre($d['especialidad'] ?? ''), 0, 120)),
                'maestria' => $this->nuloVacio(mb_substr($this->normalizarNombre($d['maestria'] ?? ''), 0, 120)),
                'doctorado' => $this->nuloVacio(mb_substr($this->normalizarNombre($d['doctorado'] ?? ''), 0, 120)),
                'numero_personal_sep' => $this->nuloVacio(mb_substr(trim((string) ($d['numero_personal_sep'] ?? '')), 0, 30)),
                'contacto' => $this->nuloVacio(mb_substr(trim((string) ($d['telefono'] ?? '')), 0, 60)),
                'nombramiento' => $this->nuloVacio(mb_substr($this->normalizarNombre($d['nombramiento'] ?? ''), 0, 100)),
                'categoria' => $this->nuloVacio(mb_substr($this->normalizarNombre($d['categoria'] ?? ''), 0, 100)),
                'plaza' => $this->nuloVacio(mb_substr(trim((string) ($d['plaza'] ?? '')), 0, 60)),
                'sindicato' => $this->nuloVacio(mb_substr($this->normalizarNombre($d['sindicato'] ?? ''), 0, 100)),
                'titulo' => $this->nuloVacio(mb_substr($this->normalizarNombre($d['titulo'] ?? ''), 0, 120)),
                'cedula_profesional' => $this->nuloVacio(mb_substr(trim((string) ($d['cedula_profesional'] ?? '')), 0, 40)),
                'foto_perfil_ruta' => null,
                'is_active' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];

            $docenteIdPorCodigo[$codigo] = $maxDocente;
            $nombreCompleto = $this->nombreCompleto($d['nombre'] ?? '', $d['apellido_paterno'] ?? '', $d['apellido_materno'] ?? '');
            $docenteIdPorNombre[$this->claveNombre($nombreCompleto)] = $maxDocente;
        }

        foreach (array_chunk($loteUsuarios, 500) as $chunk) {
            DB::table('usuarios')->insert($chunk);
        }
        foreach (array_chunk($loteDocentes, 500) as $chunk) {
            DB::table('docentes')->insert($chunk);
        }

        $this->line('   docentes='.count($loteDocentes));

        return [
            'docenteIdPorCodigo' => $docenteIdPorCodigo,
            'docenteIdPorNombre' => $docenteIdPorNombre,
        ];
    }

    /**
     * @param  array<int,array<string,string>>  $alumnosCsv
     * @param  array<string,mixed>  $ctx
     * @param  array<int,array<string,string>>  $secciones
     * @return array<string,mixed>
     */
    private function importarAlumnos(array $alumnosCsv, array $ctx, array $secciones): array
    {
        $this->line(' - Alumnos...');
        $ahora = now();

        // Mapa sección -> actividad/capacitación.
        $seccionInfo = [];
        foreach ($secciones as $s) {
            $seccionInfo[trim((string) ($s['id_seccion'] ?? ''))] = $s;
        }

        $maxUsuario = (int) (DB::table('usuarios')->max('id_usuario') ?? 0);
        $maxAlumno = (int) (DB::table('alumnos')->max('id_alumno') ?? 0);
        $loteUsuarios = [];
        $loteAlumnos = [];

        foreach ($alumnosCsv as $a) {
            $username = trim((string) ($a['usuario'] ?? ''));
            $matricula = trim((string) ($a['matricula'] ?? ''));
            if ($username === '' || $matricula === '') {
                continue;
            }
            $maxUsuario++;
            $maxAlumno++;

            $password = (string) ($a['contrasena'] ?? 'Prueba123!');
            $loteUsuarios[] = [
                'id_usuario' => $maxUsuario,
                'id_rol' => 4,
                'username' => mb_substr($username, 0, 60),
                'password_hash' => Hash::make($password, ['rounds' => 4]),
                'is_active' => true,
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
                'ultimo_acceso' => null,
                'two_factor_hash' => null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];

            $grupoNombre = trim((string) ($a['grupo'] ?? ''));
            $idGrupo = $ctx['grupoIdPorNombre'][$grupoNombre] ?? null;
            $semestre = (int) ($a['semestre'] ?? 0);
            $areaNombre = $this->normalizarNombre($a['area_propedeutica'] ?? '');
            $idArea = $this->resolverArea($areaNombre, $ctx['areaPorNombre']);

            $apaSeccion = trim((string) ($a['apa_seccion'] ?? ''));
            $capaSeccion = trim((string) ($a['capa_seccion'] ?? ''));

            $actividadApa = null;
            if ($apaSeccion !== '' && isset($seccionInfo[$apaSeccion])) {
                $actividadApa = $this->normalizarNombre($seccionInfo[$apaSeccion]['actividad'] ?? $apaSeccion);
            } elseif ($apaSeccion !== '') {
                $actividadApa = $apaSeccion;
            }

            $idCapacitacion = null;
            if ($capaSeccion !== '' && isset($seccionInfo[$capaSeccion])) {
                $nombreCap = $this->normalizarNombre($seccionInfo[$capaSeccion]['actividad'] ?? '');
                $idCapacitacion = $this->resolverCapacitacion($nombreCap, $ctx['capacitacionIdPorNombre']);
            }

            $curp = strtoupper(trim((string) ($a['curp'] ?? '')));
            $correo = $this->generarCorreoAlumno($username, $matricula);

            $loteAlumnos[] = [
                'id_alumno' => $maxAlumno,
                'id_usuario' => $maxUsuario,
                'id_tutor' => null,
                'id_grupo' => $idGrupo,
                'id_estado_alumno' => 2, // activo
                'id_plan' => (int) $ctx['idPlan'],
                'id_semestre' => $semestre,
                'id_capacitacion' => $idCapacitacion,
                'id_area_propedeutica' => $idArea,
                'actividad_escolar_apa' => $actividadApa ? mb_substr($actividadApa, 0, 120) : null,
                'nombre' => mb_substr($this->normalizarNombre($a['nombre'] ?? ''), 0, 60),
                'apellido_paterno' => mb_substr($this->normalizarNombre($a['apellido_paterno'] ?? ''), 0, 60),
                'apellido_materno' => $this->nuloVacio(mb_substr($this->normalizarNombre($a['apellido_materno'] ?? ''), 0, 60)),
                'curp' => $curp !== '' ? mb_substr($curp, 0, 18) : null,
                'acta_nacimiento_ruta' => null,
                'boleta_secundaria_ruta' => null,
                'correo' => $correo,
                'promedio_general' => is_numeric($a['promedio_general'] ?? null) ? (float) $a['promedio_general'] : 0,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];

            if (count($loteUsuarios) >= 500) {
                DB::table('usuarios')->insert($loteUsuarios);
                DB::table('alumnos')->insert($loteAlumnos);
                $loteUsuarios = [];
                $loteAlumnos = [];
            }
        }

        if ($loteUsuarios !== []) {
            DB::table('usuarios')->insert($loteUsuarios);
            DB::table('alumnos')->insert($loteAlumnos);
        }

        $total = (int) DB::table('alumnos')->count();
        $this->line('   alumnos='.$total);

        return [];
    }    /**
     * @param  array<int,array<string,string>>  $asignaciones
     * @param  array<int,array<string,string>>  $horariosCsv
     * @param  array<string,mixed>  $ctx
     */
    private function importarClasesYHorarios(array $asignaciones, array $horariosCsv, array $ctx): void
    {
        $this->line(' - Clases y horarios...');
        $ahora = now();
        $claseIdPorKey = [];
        $loteClases = [];
        $idClase = 0;

        foreach ($asignaciones as $a) {
            $grupoNombre = trim((string) ($a['id_grupo'] ?? ''));
            $materiaNombre = $this->normalizarNombre($a['materia'] ?? '');
            $docCodigo = trim((string) ($a['id_docente'] ?? ''));

            $idGrupo = $ctx['grupoIdPorNombre'][$grupoNombre] ?? null;
            $idMateria = $ctx['materiaIdPorNombre'][$this->claveNombre($materiaNombre)] ?? null;
            $idDocente = $ctx['docenteIdPorCodigo'][$docCodigo] ?? null;
            if (! $idGrupo || ! $idMateria || ! $idDocente) {
                continue;
            }

            $key = $idMateria.'|'.$idDocente.'|'.$idGrupo;
            if (isset($claseIdPorKey[$key])) {
                continue;
            }
            $idClase++;
            $claseIdPorKey[$key] = $idClase;
            $loteClases[] = [
                'id_clase' => $idClase,
                'id_materia' => $idMateria,
                'id_docente' => $idDocente,
                'id_grupo' => $idGrupo,
                'is_active' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }
        foreach (array_chunk($loteClases, 500) as $chunk) {
            DB::table('clases')->insert($chunk);
        }

        // Horarios (solo filas Clase).
        $loteHorarios = [];
        $idHorario = 0;
        $vistos = [];
        foreach ($horariosCsv as $h) {
            if (trim((string) ($h['tipo'] ?? '')) !== 'Clase') {
                continue; // APA/CAPA placeholders se manejan por sección/alumno.
            }
            $grupoNombre = trim((string) ($h['grupo'] ?? ''));
            $materiaNombre = $this->normalizarNombre($h['materia'] ?? '');
            $docCodigo = trim((string) ($h['id_docente'] ?? ''));
            $dia = $this->normalizarDia($h['dia'] ?? '');
            $inicio = $this->normalizarHora($h['hora_inicio'] ?? '');
            $fin = $this->normalizarHora($h['hora_fin'] ?? '');
            $salonNombre = $this->normalizarNombre($h['salon'] ?? '');

            $idGrupo = $ctx['grupoIdPorNombre'][$grupoNombre] ?? null;
            $idMateria = $ctx['materiaIdPorNombre'][$this->claveNombre($materiaNombre)] ?? null;
            $idDocente = $ctx['docenteIdPorCodigo'][$docCodigo] ?? null;
            if (! $idGrupo || ! $idMateria || ! $idDocente || $dia === '' || $inicio === '' || $fin === '') {
                continue;
            }
            $keyClase = $idMateria.'|'.$idDocente.'|'.$idGrupo;
            $idClaseHorario = $claseIdPorKey[$keyClase] ?? null;
            if (! $idClaseHorario) {
                continue;
            }

            $idSalon = $ctx['salonIdPorClave'][$this->claveNombre($salonNombre)] ?? null;
            $aula = $idSalon ? mb_substr($salonNombre, 0, 30) : ($salonNombre !== '' ? mb_substr($salonNombre, 0, 30) : null);

            $dedupe = $idClaseHorario.'|'.$dia.'|'.$inicio.'|'.$fin;
            if (isset($vistos[$dedupe])) {
                continue;
            }
            $vistos[$dedupe] = true;

            $idHorario++;
            $loteHorarios[] = [
                'id_horario' => $idHorario,
                'id_clase' => $idClaseHorario,
                'dia_semana' => $dia,
                'hora_inicio' => $inicio,
                'hora_fin' => $fin,
                'aula' => $aula,
                'id_salon' => $idSalon,
            ];

            if (count($loteHorarios) >= 1000) {
                DB::table('horarios')->insert($loteHorarios);
                $loteHorarios = [];
            }
        }
        if ($loteHorarios !== []) {
            DB::table('horarios')->insert($loteHorarios);
        }

        $this->line('   clases='.count($claseIdPorKey).' horarios='.$idHorario);
    }

    /**
     * @param  array<int,array<string,string>>  $docentesCsv
     * @param  array<int,array<string,string>>  $asignaciones
     * @param  array<string,mixed>  $ctx
     */
    private function importarMateriaDocente(array $docentesCsv, array $asignaciones, array $ctx): void
    {
        $this->line(' - Relación materia-docente...');
        $pares = [];

        // Desde asignaciones reales.
        foreach ($asignaciones as $a) {
            $idMateria = $ctx['materiaIdPorNombre'][$this->claveNombre($this->normalizarNombre($a['materia'] ?? ''))] ?? null;
            $idDocente = $ctx['docenteIdPorCodigo'][trim((string) ($a['id_docente'] ?? ''))] ?? null;
            if ($idMateria && $idDocente) {
                $pares[$idMateria.'|'.$idDocente] = ['id_materia' => $idMateria, 'id_docente' => $idDocente];
            }
        }

        // Desde "materias_que_puede_impartir" del CSV de docentes.
        foreach ($docentesCsv as $d) {
            $idDocente = $ctx['docenteIdPorCodigo'][trim((string) ($d['id_docente'] ?? ''))] ?? null;
            if (! $idDocente) {
                continue;
            }
            $lista = (string) ($d['materias_que_puede_impartir'] ?? '');
            foreach (preg_split('/\s*;\s*/', $lista) ?: [] as $nombre) {
                $nombre = $this->normalizarNombre($nombre);
                if ($nombre === '') {
                    continue;
                }
                // Las entradas APA:/CAPA: no corresponden a materias del plan.
                if (str_starts_with($nombre, 'APA:') || str_starts_with($nombre, 'CAPA:')) {
                    continue;
                }
                $idMateria = $ctx['materiaIdPorNombre'][$this->claveNombre($nombre)] ?? null;
                if ($idMateria) {
                    $pares[$idMateria.'|'.$idDocente] = ['id_materia' => $idMateria, 'id_docente' => $idDocente];
                }
            }
        }

        $filas = array_values($pares);
        foreach (array_chunk($filas, 1000) as $chunk) {
            DB::table('materia_docente')->insert($chunk);
        }
        $this->line('   materia_docente='.count($filas));
    }

    /**
     * @param  array<int,array<string,string>>  $horariosDocentes
     * @param  array<string,mixed>  $ctx
     */
    private function importarHorariosTrabajoDocente(array $horariosDocentes, array $ctx): void
    {
        $this->line(' - Horarios de trabajo docente...');
        $ahora = now();
        $vistos = [];
        $lote = [];
        foreach ($horariosDocentes as $h) {
            $idDocente = $ctx['docenteIdPorCodigo'][trim((string) ($h['id_docente'] ?? ''))] ?? null;
            $dia = $this->normalizarDia($h['dia'] ?? '');
            $inicio = $this->normalizarHora($h['hora_inicio'] ?? '');
            $fin = $this->normalizarHora($h['hora_fin'] ?? '');
            if (! $idDocente || $dia === '' || $inicio === '' || $fin === '') {
                continue;
            }
            $key = $idDocente.'|'.$dia.'|'.$inicio;
            if (isset($vistos[$key])) {
                continue;
            }
            $vistos[$key] = true;
            $lote[] = [
                'id_docente' => $idDocente,
                'dia_semana' => $dia,
                'hora_inicio' => $inicio,
                'hora_fin' => $fin,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
            if (count($lote) >= 1000) {
                DB::table('horarios_trabajo_docente')->insert($lote);
                $lote = [];
            }
        }
        if ($lote !== []) {
            DB::table('horarios_trabajo_docente')->insert($lote);
        }
        $this->line('   horarios_trabajo_docente='.count($vistos));
    }

    /**
     * @param  array<string,mixed>  $ctx
     */
    private function resumen(array $ctx): void
    {
        $this->line(' - Resumen:');
        $this->line('   usuarios='.DB::table('usuarios')->count());
        $this->line('   docentes='.DB::table('docentes')->count());
        $this->line('   alumnos='.DB::table('alumnos')->count());
        $this->line('   grupos='.DB::table('grupos')->count());
        $this->line('   materias='.DB::table('materias')->count());
        $this->line('   salones='.DB::table('salones')->count());
        $this->line('   clases='.DB::table('clases')->count());
        $this->line('   horarios='.DB::table('horarios')->count());
        $this->line('   materia_docente='.DB::table('materia_docente')->count());
        $this->line('   horarios_trabajo_docente='.DB::table('horarios_trabajo_docente')->count());
    }

    private function normalizarDia(string $dia): string
    {
        $dia = $this->normalizarNombre($dia);
        $map = [
            'Lunes' => 'Lunes',
            'Martes' => 'Martes',
            'Miercoles' => 'Miercoles',
            'Miércoles' => 'Miercoles',
            'Jueves' => 'Jueves',
            'Viernes' => 'Viernes',
        ];
        return $map[$dia] ?? $dia;
    }

    private function normalizarHora(string $hora): string
    {
        $hora = trim($hora);
        if ($hora === '') {
            return '';
        }
        if (preg_match('/^\d{1,2}:\d{2}$/', $hora)) {
            return str_pad($hora, 5, '0', STR_PAD_LEFT).':00';
        }
        if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $hora)) {
            return str_pad($hora, 8, '0', STR_PAD_LEFT);
        }
        return $hora;
    }

    private function normalizarNombre(string $valor): string
    {
        $valor = preg_replace('/\s+/u', ' ', trim($valor)) ?? trim($valor);
        return $valor;
    }

    private function claveNombre(string $valor): string
    {
        return mb_strtolower($this->normalizarNombre($valor));
    }

    private function nuloVacio(?string $valor): ?string
    {
        $valor = trim((string) $valor);
        return $valor === '' ? null : $valor;
    }

    private function nombreCompleto(string $nombre, string $apPaterno, string $apMaterno): string
    {
        return trim($this->normalizarNombre($nombre).' '.$this->normalizarNombre($apPaterno).' '.$this->normalizarNombre($apMaterno));
    }

    private function generarCorreoAlumno(string $username, string $matricula): string
    {
        $base = preg_replace('/[^a-z0-9._-]/i', '', $username);
        if ($base === '') {
            $base = 'alumno'.$matricula;
        }
        return mb_substr(strtolower($base), 0, 100).'@alumnos.plantel.edu.mx';
    }

    /**
     * @return array<string,int|null>
     */
    private function mapearAreas(): array
    {
        $map = [];
        foreach (DB::table('areas_propedeuticas')->get() as $area) {
            $map[$this->claveNombre($area->nombre)] = (int) $area->id_area_propedeutica;
        }
        // Alias del CSV.
        $alias = [
            'tronco común' => null,
            'tronco comun' => null,
            'tronco común (sin área)' => null,
            'tronco comun (sin area)' => null,
            'ninguna (solo tronco común / formación básica)' => null,
            'ninguna (solo tronco comun / formacion basica)' => null,
            'ninguna' => null,
            'no aplica' => null,
            'físico-matemática' => $map[$this->claveNombre('Físico-Matemática')] ?? 1,
            'fisico-matematica' => $map[$this->claveNombre('Físico-Matemática')] ?? 1,
            'químico-biológica' => $map[$this->claveNombre('Químico-Biológica')] ?? 4,
            'quimico-biologica' => $map[$this->claveNombre('Químico-Biológica')] ?? 4,
            'económico-administrativa' => $map[$this->claveNombre('Económico-Administrativa')] ?? 5,
            'economico-administrativa' => $map[$this->claveNombre('Económico-Administrativa')] ?? 5,
            'humanidades y ciencias sociales' => $map[$this->claveNombre('Humanidades y Ciencias Sociales')] ?? 2,
            'humanidades' => $map[$this->claveNombre('Humanidades y Ciencias Sociales')] ?? 2,
            'ciencias sociales' => $map[$this->claveNombre('Humanidades y Ciencias Sociales')] ?? 2,
        ];
        return array_merge($map, $alias);
    }

    /**
     * @param array<string,int|null> $map
     */
    private function resolverArea(string $nombre, array $map): ?int
    {
        $clave = $this->claveNombre($nombre);
        if ($clave === '' || str_contains($clave, 'tronco')) {
            return null;
        }
        if (array_key_exists($clave, $map)) {
            return $map[$clave] !== null ? (int) $map[$clave] : null;
        }
        // Búsqueda laxa.
        foreach ($map as $k => $v) {
            if ($k !== '' && (str_contains($clave, $k) || str_contains($k, $clave))) {
                return $v !== null ? (int) $v : null;
            }
        }
        return null;
    }

    /**
     * @param array<string,int> $map
     */
    private function resolverCapacitacion(string $nombre, array $map): ?int
    {
        $clave = $this->claveNombre($nombre);
        if ($clave === '' || in_array($clave, ['ninguna', 'no aplica', 'n/a'], true)) {
            return null;
        }
        if (isset($map[$clave])) {
            return (int) $map[$clave];
        }
        // Puede venir como lista "A; B".
        $partes = preg_split('/\s*;\s*/', $nombre) ?: [];
        foreach ($partes as $parte) {
            $k = $this->claveNombre($parte);
            if (isset($map[$k])) {
                return (int) $map[$k];
            }
        }
        return null;
    }

    /**
     * @param array<string,bool> $usadas
     */
    private function claveSalon(string $nombre, string $tipo, int $id, array $usadas): string
    {
        $base = $nombre;
        if ($tipo === 'Laboratorio de cómputo') {
            if (preg_match('/(\d+)/', $nombre, $m)) {
                $base = 'LAB-COMP-'.$m[1];
            } else {
                $base = 'LAB-'.$id;
            }
        } elseif ($tipo === 'Espacio APA') {
            $base = 'APA-'.$id;
        } elseif ($tipo === 'Espacio CAPA') {
            // Intenta extraer código corto del nombre "Taller CAPA - X".
            $nombreCorto = trim((string) preg_replace('/^Taller\s+CAPA\s*-\s*/iu', '', $nombre));
            $siglas = $this->siglas($nombreCorto);
            $base = 'CAPA-'.$siglas;
        }

        $base = mb_substr($base, 0, 20);
        $clave = $base;
        $n = 2;
        while (isset($usadas[$clave])) {
            $suf = '-'.$n;
            $clave = mb_substr($base, 0, 20 - strlen($suf)).$suf;
            $n++;
        }
        return $clave;
    }

    private function siglas(string $texto): string
    {
        $texto = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto) ?: $texto;
        $partes = preg_split('/[^A-Za-z0-9]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $ignorar = ['de', 'del', 'la', 'las', 'el', 'los', 'y', 'e', 'en', 'para'];
        $siglas = '';
        foreach ($partes as $p) {
            if (in_array(mb_strtolower($p), $ignorar, true)) {
                continue;
            }
            $siglas .= mb_strtoupper(mb_substr($p, 0, 1));
        }
        if ($siglas === '') {
            $siglas = 'X';
        }
        return mb_substr($siglas, 0, 12);
    }

    private function edificioSalon(string $clave, string $tipo): ?string
    {
        if ($tipo === 'Laboratorio de cómputo') {
            return 'Laboratorios';
        }
        if (str_starts_with($clave, 'A-')) return 'Edificio A';
        if (str_starts_with($clave, 'B-')) return 'Edificio B';
        if (str_starts_with($clave, 'C-')) return 'Edificio C';
        if (str_starts_with($clave, 'D-')) return 'Edificio D';
        if ($tipo === 'Espacio APA') return 'Áreas deportivas/culturales';
        if ($tipo === 'Espacio CAPA') return 'Talleres CAPA';
        return null;
    }
}
