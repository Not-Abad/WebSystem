{{-- Layout base para los módulos internos del portal. --}}
{{-- A diferencia del sitio público, NO incluye footer: solo menú, encabezado y contenido. --}}
{{-- Datos opcionales esperados: $titulo, $subtitulo, $etiqueta e $icono. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $titulo ?? 'Portal') - Bachilleres Antonio MaRD</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Raleway:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
    <link rel="stylesheet" href="{{ asset('css/modulo.css') }}">
</head>
<body class="modulo-body">

    @include('partials.menu')

    {{-- Encabezado del módulo: badge con icono, título, subtítulo opcional y acciones por vista. --}}
    <header class="modulo-hero">
        <canvas id="modulo-particles"></canvas>

        <div class="modulo-hero-content">
            <span class="modulo-badge">
                {{-- Icono y etiqueta con valores por defecto si no se envían desde el controlador. --}}
                <i class="fas {{ $icono ?? 'fa-shield-halved' }}"></i>
                {{ $etiqueta ?? 'Portal institucional' }}
            </span>
            <h1>{{ $titulo ?? 'Módulo' }}</h1>

            {{-- Solo se muestra si la vista define el subtítulo. --}}
            @if (isset($subtitulo))
                <p class="modulo-subtitulo">{{ $subtitulo }}</p>
            @endif

            {{-- Espacio para botones propios de cada módulo (por ejemplo, acciones del hero). --}}
            @yield('hero-actions')
        </div>
    </header>

    <main class="modulo-main">
        {{-- Mensaje de éxito enviado en la sesión (session('status')). --}}
        @if (session('status'))
            <div class="modulo-alerta modulo-alerta-ok" role="status">
                <i class="fas fa-circle-check"></i> {{ session('status') }}
            </div>
        @endif

        {{-- Lista de errores de validación devueltos por Laravel. --}}
        @if ($errors->any())
            <div class="modulo-alerta modulo-alerta-error" role="alert">
                <i class="fas fa-circle-exclamation"></i>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Contenido específico de cada vista que extiende este layout. --}}
        @yield('content')
    </main>

    {{-- Animación decorativa de partículas del encabezado (canvas). --}}
    <script>
        (function () {
            const canvas = document.getElementById('modulo-particles');
            if (!canvas) return;

            const ctx = canvas.getContext('2d');
            const ajustar = () => {
                canvas.width = canvas.offsetWidth;
                canvas.height = canvas.offsetHeight;
            };
            ajustar();
            window.addEventListener('resize', ajustar);

            const particulas = Array.from({ length: 35 }, () => ({
                x: Math.random() * canvas.width,
                y: Math.random() * canvas.height,
                velocidad: 0.3 + Math.random() * 0.8,
                opacidad: 0.12 + Math.random() * 0.4
            }));

            function animar() {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                particulas.forEach(p => {
                    p.y += p.velocidad;
                    if (p.y > canvas.height) {
                        p.y = 0;
                        p.x = Math.random() * canvas.width;
                    }
                    ctx.fillStyle = `rgba(0, 102, 255, ${p.opacidad})`;
                    ctx.fillRect(p.x, p.y, 2, 2);
                });
                requestAnimationFrame(animar);
            }
            animar();
        })();
    </script>

    {{-- Modal del gestor de archivos reutilizable por los formularios de los módulos. --}}
    {{-- Se mantiene oculto hasta que una vista llama a abrirGestorArchivos(). --}}
    <div id="archivos-modal" class="archivos-modal" hidden>
        <div class="archivos-modal-panel" role="dialog" aria-modal="true" aria-label="Gestor de archivos">
            <div class="archivos-modal-head">
                <strong><i class="fas fa-folder-open"></i> Gestor de archivos</strong>
                <button type="button" onclick="window.cerrarGestorArchivos()" aria-label="Cerrar gestor de archivos">
                    <i class="fas fa-xmark"></i>
                </button>
            </div>
            <iframe id="archivos-modal-frame" title="Gestor de archivos"></iframe>
        </div>
    </div>

    {{-- Funciones globales para abrir/cerrar el gestor y asignar la ruta elegida al campo. --}}
    <script>
        // Abre el modal y, si el campo ya tiene una ruta, inicia en su carpeta contenedora.
        window.abrirGestorArchivos = function (campoId) {
            const campo = document.getElementById(campoId);
            const valor = campo ? campo.value.trim() : '';
            const indice = valor.lastIndexOf('/');
            const carpetaInicial = indice >= 0 ? valor.substring(0, indice) : '';
            const parametros = new URLSearchParams({ campo: campoId });

            if (carpetaInicial !== '') {
                parametros.set('ruta', carpetaInicial);
            }

            // Carga el picker dentro del iframe, enviando el campo destino y la ruta inicial.
            const marco = document.getElementById('archivos-modal-frame');
            marco.src = "{{ route('admin.archivos.picker') }}?" + parametros.toString();
            document.getElementById('archivos-modal').hidden = false;
        };

        // Oculta el modal y limpia el iframe para detener la carga del picker.
        window.cerrarGestorArchivos = function () {
            document.getElementById('archivos-modal').hidden = true;
            document.getElementById('archivos-modal-frame').src = 'about:blank';
        };

        // Recibe la ruta seleccionada desde el picker, la escribe en el campo y cierra el modal.
        window.seleccionarArchivo = function (campoId, ruta) {
            const campo = document.getElementById(campoId);
            if (campo) {
                campo.value = ruta;
                campo.dispatchEvent(new Event('change', { bubbles: true }));
            }
            window.cerrarGestorArchivos();
        };

        // Permite cerrar el gestor con la tecla Escape.
        document.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape' && ! document.getElementById('archivos-modal').hidden) {
                window.cerrarGestorArchivos();
            }
        });
    </script>

    @stack('scripts')

</body>
</html>
