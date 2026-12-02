{-- Vista: resources/views/docente/clases/_fila-criterio.blade.php. Muestra la interfaz de este m?dulo y sus datos asociados. --}
<div class="criterio-opcion {{ $criterio ? 'seleccionado' : '' }}" data-criterio-opcion>
    <label class="criterio-seleccion">
        <input type="checkbox" class="criterio-check"
               name="criterios[{{ $indice }}][seleccionado]" value="1"
               {{ old('criterios.'.$indice.'.seleccionado', $criterio ? '1' : null) ? 'checked' : '' }}>
        <span>{{ $evidencia }}</span>
    </label>
    <input type="hidden" name="criterios[{{ $indice }}][tipo_evidencia]" value="{{ $evidencia }}">
    <input type="hidden" name="criterios[{{ $indice }}][nombre_rubro]" value="{{ $evidencia }}">
    <div class="criterio-campos">
        <label>
            Porcentaje
            <input type="number" class="criterio-porcentaje"
                   name="criterios[{{ $indice }}][porcentaje]"
                   value="{{ old('criterios.'.$indice.'.porcentaje', $criterio?->porcentaje) }}"
                   min="1" max="100" step="0.01" placeholder="%" {{ $criterio ? '' : 'disabled' }}>
        </label>
    </div>
</div>
