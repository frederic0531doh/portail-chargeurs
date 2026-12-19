{{-- Case de sélection d'une ligne de <x-admin.data-table>. `table` : id du tableau. --}}
@props(['value', 'label', 'table' => 'file'])
<td class="w-px"><input type="checkbox" class="checkbox checkbox-sm" name="selection[]" value="{{ $value }}" form="{{ $table }}-bulk" data-select-row aria-label="Sélectionner {{ $label }}"></td>
