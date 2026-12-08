@php
    $legacyType = (string) ($details['tipo_alternativa'] ?? '');
    $legacyAlternative = (string) ($details['alternativa'] ?? '');
    $legacyAlternativeI = in_array($legacyType, ['1', '1,2'], true)
        ? $legacyAlternative
        : ($legacyType === '2' ? 'No aplica.' : '');
    $legacyAlternativeII = in_array($legacyType, ['2', '1,2'], true)
        ? $legacyAlternative
        : ($legacyType === '1' ? 'No aplica.' : '');
    $alternativeI = old('detalles.alternativa1', $details['alternativa1'] ?? $legacyAlternativeI);
    $alternativeII = old('detalles.alternativa2', $details['alternativa2'] ?? $legacyAlternativeII);
    $legacySelection = match ($legacyType) {
        '1' => ['1'],
        '2' => ['2'],
        '1,2' => ['1', '2'],
        default => [],
    };
    $selectedAlternatives = array_map(
        'strval',
        (array) old('detalles.alternativas_seleccionadas', $details['alternativas_seleccionadas'] ?? $legacySelection),
    );
@endphp

<fieldset class="grid grid-cols-1 gap-4 sm:grid-cols-2" data-teaching-alternatives>
    @foreach ([
        '1' => ['Alternativa 1', $alternativeI],
        '2' => ['Alternativa 2', $alternativeII],
    ] as $number => [$label, $value])
        <div class="space-y-2">
            <label for="{{ $fieldPrefix }}_alternativa_{{ $number }}" class="flex items-center gap-2 text-sm font-semibold text-gray-700">
                <input type="checkbox" name="detalles[alternativas_seleccionadas][]" value="{{ $number }}"
                    id="{{ $fieldPrefix }}_alternativa_{{ $number }}"
                    data-alternative-checkbox="{{ $number }}"
                    @checked(in_array($number, $selectedAlternatives, true))
                    class="rounded border-gray-300 text-rose-900 focus:ring-rose-900">
                <span>Aplicar {{ $label }}</span>
            </label>
            <label for="{{ $fieldPrefix }}_alternativa_{{ $number }}_texto" class="block text-xs font-medium text-gray-600">
                Texto de {{ strtolower($label) }}
            </label>
            <textarea id="{{ $fieldPrefix }}_alternativa_{{ $number }}_texto"
                name="detalles[alternativa{{ $number }}]" rows="2" maxlength="5000"
                data-alternative-value="{{ $number }}"
                @if (in_array($number, $selectedAlternatives, true)) required @endif
                class="{{ $controlClasses }}">{{ $value }}</textarea>
            @error('detalles.alternativa'.$number)
                <p class="text-sm text-red-700" role="alert">{{ $message }}</p>
            @enderror
        </div>
    @endforeach
</fieldset>
@error('detalles.alternativas_seleccionadas')
    <p class="text-sm text-red-700" role="alert">{{ $message }}</p>
@enderror
<input type="hidden" name="alternativas_seleccionadas_present" value="1">
