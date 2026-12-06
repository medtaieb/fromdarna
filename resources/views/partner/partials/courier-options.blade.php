@foreach($couriers as $cr)
    @php
        $meta = $cr->courierAvailabilityMeta($storeZoneId ?? null);
        $distLabel = isset($cr->suggested_distance_km) && $cr->suggested_distance_km !== null
            ? ' · ~' . $cr->suggested_distance_km . ' km (~' . ($cr->suggested_eta_min ?? 5) . ' min)'
            : '';
        $prefix = !empty($cr->suggested_best) ? '⭐ Recommandé · ' : '';
    @endphp
    <option value="{{ $cr->id }}" {{ (int) ($selectedId ?? 0) === (int) $cr->id ? 'selected' : '' }}>
        {{ $prefix }}{{ $meta['short'] }} · {{ $cr->name }}{{ $cr->phone ? ' (' . $cr->phone . ')' : '' }}{{ $distLabel }}
    </option>
@endforeach
