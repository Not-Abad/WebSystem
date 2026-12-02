@extends('layouts.modulo')

{-- Vista: resources/views/admin/docentes/create.blade.php. Muestra la interfaz de este m?dulo y sus datos asociados. --}
@section('content')
    <a href="{{ route('admin.docentes.index') }}" class="btn-volver">
        <i class="fas fa-arrow-left"></i> Volver a docentes
    </a>

    <section class="modulo-card">
        <div class="modulo-card-header">
            <div>
                <h2><i class="fas fa-user-plus"></i> Datos del nuevo docente</h2>
            </div>
        </div>

        @include('admin.docentes._form', [
            'action' => route('admin.docentes.store'),
        ])
    </section>
@endsection
