<div>
    <label for="{{ $diagonalInputId }}" class="mb-1 block text-sm font-semibold text-gray-700">
        Diagonal (búsqueda prioritaria)
    </label>
    <div class="relative">
        <input id="{{ $diagonalInputId }}" name="detalles[diagonal]"
            value="{{ old('detalles.diagonal', $details['diagonal'] ?? '') }}"
            placeholder="Escribe la diagonal" maxlength="100"
            role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false"
            aria-controls="{{ $diagonalSuggestionsId }}" autocomplete="off"
            data-plaza-catalog-diagonal data-diagonal-suggestions class="{{ $controlClasses }}">
        <div id="{{ $diagonalSuggestionsId }}" data-plaza-suggestions-panel role="listbox"
            aria-label="Sugerencias de diagonales disponibles"
            class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg"
            hidden></div>
    </div>
    <p class="mt-1 text-xs text-gray-500">
        Al seleccionar una diagonal se cargan los datos de la plaza. Si la borras o la cambias, también se limpiarán la clave y los datos asociados.
    </p>
</div>
