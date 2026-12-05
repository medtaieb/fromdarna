@foreach($couriers as $cr)
    @php $meta = $cr->courierAvailabilityMeta($storeZoneId ?? null); @endphp
    <option value="{{ $cr->id }}" {{ (int) ($selectedId ?? 0) === (int) $cr->id ? 'selected' : '' }}>
        {{ $meta['short'] }} · {{ $cr->name }}{{ $cr->phone ? ' (' . $cr->phone . ')' : '' }}
    </option>
@endforeach
