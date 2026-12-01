<x-entity-picker :name="'elements['.$index.'][location_id]'" :id="'scene-location-'.$index" legend="Ort auswählen" :hide-legend="true" :options="$choices['options']" :value="$selected" input-class="composer-scene-place" />
@if($choices['matches']->currentPage() > 1 || $choices['matches']->hasMorePages())
<nav class="composer-location-pages" aria-label="Orte durchsuchen">
    @if($choices['matches']->currentPage() > 1)<x-icon-action type="submit" icon="chevron-left" label="Vorherige Orte" formnovalidate name="intent" value="location_search:{{ $index }}:{{ $choices['matches']->currentPage() - 1 }}" x-on:click.prevent="search({{ $choices['matches']->currentPage() - 1 }})" />@endif
    @if($choices['matches']->hasMorePages())<x-icon-action type="submit" icon="chevron-right" label="Weitere Orte" formnovalidate name="intent" value="location_search:{{ $index }}:{{ $choices['matches']->currentPage() + 1 }}" x-on:click.prevent="search({{ $choices['matches']->currentPage() + 1 }})" />@endif
</nav>
@endif
