{{-- Layout mínimo para el gestor de archivos (picker). --}}
{{-- Se usa dentro del iframe del modal, por eso no incluye menú ni footer. --}}
{{-- Datos esperados: $titulo (opcional) y el contenido de la sección 'content'. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $titulo ?? 'Gestor de archivos' }} - Bachilleres Antonio MaRD</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Raleway:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/modulo.css') }}">
</head>
<body class="archivos-picker-body">
    {{-- Mensaje de éxito tras subir o crear un archivo desde el picker. --}}
    @if (session('status'))
        <div class="modulo-alerta modulo-alerta-ok" role="status">
            <i class="fas fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    {{-- Errores de validación del formulario de subida. --}}
    @if ($errors->any())
        <div class="modulo-alerta modulo-alerta-error" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Contenido del picker (migas, subida y listado de archivos). --}}
    @yield('content')
</body>
</html>
