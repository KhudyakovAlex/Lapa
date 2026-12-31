@php($regionBoundaries = 'address-map/regions/russia-ne-5.1.1.geojson')
@php($regionAreas = 'address-map/regions/russia-areas-ne-5.1.1.geojson')
@php($countryOutline = 'address-map/regions/russia-outline-ne-50m-v1.geojson')
@php($regionalOverview = 'address-map/regions/pilot-44-76-z6-v1.pmtiles')
<div data-pro-map role="region" aria-label="Карта"
    @if (is_file(public_path($regionBoundaries))) data-region-boundaries="/{{ $regionBoundaries }}" @endif
    @if (is_file(public_path($regionAreas))) data-region-areas="/{{ $regionAreas }}" @endif
    @if (is_file(public_path($countryOutline))) data-country-outline="/{{ $countryOutline }}" @endif
    @if (is_file(public_path($regionalOverview))) data-regional-overview="/{{ $regionalOverview }}" @endif
>Загрузка карты…</div>
