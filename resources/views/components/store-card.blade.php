@props(['store', 'isFavorite' => false])
@php
    $rating = number_format((float) ($store['rating_avg'] ?? 5.0), 1);
    $reviewsCount = (int) ($store['reviews_count'] ?? 0);
    $feeMillimes = (int) ($store->zone?->delivery_fee_millimes ?? 3000);
    $distKm = $store->computed_distance_km ?? null;
@endphp
<a class="sc {{ $store['open'] ? 'glow-brand border-grad' : 'off' }}" href="{{ route('store', $store['id']) }}" style="--c1:{{ $store['c1'] }};--c2:{{ $store['c2'] }};position:relative">
    <div class="sc-i" aria-hidden="true">{{ $store['emoji'] }}</div>
    <div class="sc-b">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px">
            <h3 style="margin:0">{{ $store['name'] }}</h3>
            <span class="bd" style="font-size:11.5px;font-weight:700;background:#FFF7DF;color:#7B5300">
                ★ {{ $rating }}{{ $reviewsCount > 0 ? ' (' . $reviewsCount . ')' : '' }}
            </span>
        </div>
        <span class="mut" style="font-size:13px">
            {{ $store['kind'] }} · {{ $store->opening_time ?? '09:00' }}–{{ $store->closing_time ?? '23:30' }}
            @if($isFavorite) · ❤️ {{ __('Favori') }} @endif
        </span>
        <div class="row" style="margin-top:6px;flex-wrap:wrap;gap:6px">
            @if ($store['open'])
                <x-badge type="g" class="pulse">{{ __('Ouvert') }}</x-badge>
            @else
                <x-badge type="x">{{ __('Fermé · Programmable') }}</x-badge>
            @endif
            <span class="mut" style="font-size:12.5px">
                ≈ {{ $store['eta'] }} {{ __('min') }} · {{ __('Livr.') }} {{ \App\Support\Money::tnd($feeMillimes) }}
                @if($store['min'] > 0) · {{ __('Min.') }} {{ \App\Support\Money::tnd($store['min']) }}@endif
                @if($distKm !== null) · 📍 {{ $distKm }} km @endif
            </span>
        </div>
    </div>
</a>
