@extends('layouts.site')
@section('title', 'Confirmer la commande')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<style>
    #checkout-map {
        height: 260px;
        width: 100%;
        border-radius: 16px;
        border: 1.5px solid var(--line);
        box-shadow: 0 4px 14px rgba(0,0,0,0.06);
        margin: 10px 0;
        z-index: 1;
    }
    .map-controls {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        margin-top: 6px;
        margin-bottom: 12px;
        flex-wrap: wrap;
    }
</style>
@endpush

@section('content')
<x-title title="Confirmer la commande" :sub="$store->name . ' · Horaires : ' . ($store->opening_time ?? '09:00') . '–' . ($store->closing_time ?? '23:30')" />

@if(session('warning'))<div class="flash warn" role="alert">{{ session('warning') }}</div>@endif
@if($errors->any())
    <div class="flash warn" role="alert">
        <ul style="margin:0;padding-left:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ route('orders.place') }}" class="cols">
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

    @php
        $initLat = old('delivery_lat', $savedAddress?->latitude ?? $store->latitude ?? 36.6191);
        $initLng = old('delivery_lng', $savedAddress?->longitude ?? $store->longitude ?? 10.5012);
    @endphp
    <input type="hidden" name="delivery_lat" id="delivery_lat" value="{{ $initLat }}">
    <input type="hidden" name="delivery_lng" id="delivery_lng" value="{{ $initLng }}">

    <div class="stack">
        {{-- 1. Mode de réception (Immédiat, Programmé, Takeaway) --}}
        <x-card>
            <h2>1. Mode de réception</h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin-top:8px">
                <label class="ck" style="padding:10px;border:1.5px solid var(--line);border-radius:10px;opacity:{{ $store->is_open ? '1' : '0.55' }}">
                    <input type="radio" name="fulfillment_type" value="immediate" {{ old('fulfillment_type', $store->is_open ? 'immediate' : 'scheduled') === 'immediate' ? 'checked' : '' }} {{ $store->is_open ? '' : 'disabled' }}>
                    <span>🛵 <b>Livraison immédiate</b><br><small class="mut">≈ {{ $store->eta }} min</small></span>
                </label>

                @if($store->allows_scheduled)
                    <label class="ck" style="padding:10px;border:1.5px solid var(--line);border-radius:10px">
                        <input type="radio" name="fulfillment_type" value="scheduled" {{ old('fulfillment_type', $store->is_open ? '' : 'scheduled') === 'scheduled' ? 'checked' : '' }}>
                        <span>📅 <b>Programmée</b><br><small class="mut">Choisir date & heure</small></span>
                    </label>
                @endif

                @if($store->allows_takeaway)
                    <label class="ck" style="padding:10px;border:1.5px solid var(--line);border-radius:10px">
                        <input type="radio" name="fulfillment_type" value="takeaway" {{ old('fulfillment_type') === 'takeaway' ? 'checked' : '' }}>
                        <span>🛍️ <b>À emporter</b><br><small class="mut">Retrait au restaurant (0 TND)</small></span>
                    </label>
                @endif
            </div>

            <div id="scheduled-wrap" style="margin-top:12px;display:{{ old('fulfillment_type', $store->is_open ? 'immediate' : 'scheduled') === 'scheduled' ? 'block' : 'none' }}">
                <label class="f">
                    Date et heure souhaitées (heures d'ouverture : {{ $store->opening_time ?? '09:00' }} – {{ $store->closing_time ?? '23:30' }})
                    <input type="datetime-local" name="scheduled_for" value="{{ old('scheduled_for', now()->addHour()->format('Y-m-d\TH:i')) }}">
                </label>
            </div>
        </x-card>

        {{-- 2. Adresse & GPS --}}
        <x-card id="delivery-address-card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                <h2>2. Où livrer ?</h2>
                @if($user)
                    <a href="{{ route('account') }}" class="mut" style="font-size:13px;color:var(--rust);text-decoration:none">
                        Gérer mes adresses ({{ $savedAddresses->count() }}) ➔
                    </a>
                @endif
            </div>

            @if(isset($savedAddresses) && $savedAddresses->isNotEmpty())
                <div style="margin-bottom:10px">
                    <label class="f" style="font-size:13px">
                        Mes adresses enregistrées :
                        <select id="saved-address-select" style="margin-top:4px">
                            @foreach($savedAddresses as $addr)
                                <option
                                    value="{{ $addr->id }}"
                                    data-landmark="{{ $addr->landmark }}"
                                    data-building="{{ $addr->building }}"
                                    data-floor="{{ $addr->floor }}"
                                    data-door="{{ $addr->door }}"
                                    data-phone="{{ $addr->contact_phone }}"
                                    data-lat="{{ $addr->latitude }}"
                                    data-lng="{{ $addr->longitude }}"
                                    {{ $savedAddress && $savedAddress->id === $addr->id ? 'selected' : '' }}
                                >
                                    {{ $addr->label }} — {{ $addr->city }} · {{ $addr->landmark }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                </div>
            @endif

            <div id="address-fields-wrap">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <label style="font-weight:600;font-size:14px">📍 Position exacte ({{ $store->zone->name }})</label>
                    <button type="button" id="btn-geoloc" class="btn sm ghost" style="padding:4px 10px;font-size:12px">
                        📡 Me géolocaliser (GPS)
                    </button>
                </div>

                <div id="checkout-map"></div>

                <div class="map-controls">
                    <span class="mut" style="font-size:12px">
                        📏 Distance estimée : <strong id="distance-display">—</strong> km
                    </span>
                    <span id="coords-display" class="bd x" style="font-size:11px;font-family:monospace">
                        {{ round($initLat, 5) }}, {{ round($initLng, 5) }}
                    </span>
                </div>

                <x-field label="Repère indispensable *" name="landmark" id="field_landmark" placeholder="En face de la pharmacie, portail vert…" :value="old('landmark', $savedAddress?->landmark)" />
                <div class="grid g3">
                    <x-field label="Bâtiment" name="building" id="field_building" :value="old('building', $savedAddress?->building)" />
                    <x-field label="Étage" name="floor" id="field_floor" :value="old('floor', $savedAddress?->floor)" />
                    <x-field label="Porte" name="door" id="field_door" :value="old('door', $savedAddress?->door)" />
                </div>
            </div>

            <x-field label="Téléphone pour le suivi *" name="phone" id="field_phone" type="tel" placeholder="+216 20 123 456" :value="old('phone', $savedAddress?->contact_phone ?? $user?->phone ?? '')" required />
            <textarea name="note" class="f" placeholder="Note pour le restaurant ou livreur (sans piment, code interphone…)" style="margin-top:8px">{{ old('note') }}</textarea>
        </x-card>

        {{-- 3. Paiement --}}
        <x-card>
            <h2>3. Paiement</h2>
            <label class="ck"><input type="radio" name="payment" value="cash" {{ old('payment', 'cash') === 'cash' ? 'checked' : '' }}> 💵 Cash à la livraison (Espèces)</label>
            <label class="ck"><input type="radio" name="payment" value="d17" {{ old('payment') === 'd17' ? 'checked' : '' }}> 📱 Paiement D17 (La Poste)</label>
            <label class="ck"><input type="radio" name="payment" value="card" {{ old('payment') === 'card' ? 'checked' : '' }}> 💳 Carte bancaire en ligne</label>
        </x-card>
    </div>

    <x-card>
        <h2>Récapitulatif — {{ $store->name }}</h2>
        @foreach($items as $item)
            <div class="sum">
                <span>
                    {{ $item->quantity }} × {{ $item->product->name }}
                    @if(!empty($item->options_json))
                        <small class="mut">({{ collect($item->options_json)->pluck('name')->implode(', ') }})</small>
                    @endif
                </span>
                <span>{{ \App\Support\Money::tnd($item->line_total) }}</span>
            </div>
        @endforeach

        <div class="sum">
            <span>Livraison ({{ $store->zone->name }})</span>
            <span id="fee-display">{{ \App\Support\Money::tnd($fee) }}</span>
        </div>

        @if(($discount ?? 0) > 0)
            <div class="sum" style="color:#2E7D32">
                <span>Remise ({{ $promo?->code }})</span>
                <span>− {{ \App\Support\Money::tnd($discount) }}</span>
            </div>
        @endif

        <div style="margin:10px 0">
            <label class="f" style="font-size:12.5px">
                Code promo (facultatif)
                <input type="text" name="promo_code" value="{{ old('promo_code', $promo?->code) }}" placeholder="Ex: BIENVENUE10" style="text-transform:uppercase">
            </label>
        </div>

        <div class="sum t">
            <span>Total à payer</span>
            <span id="total-display">{{ \App\Support\Money::tnd($total) }}</span>
        </div>

        <button class="btn block glow grad-animate" type="submit">✓ Confirmer la commande</button>
        <a href="{{ route('cart') }}" class="btn ghost sm block" style="margin-top:8px">← Modifier le panier</a>
    </x-card>
</form>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const latInput = document.getElementById('delivery_lat');
    const lngInput = document.getElementById('delivery_lng');
    const coordsDisplay = document.getElementById('coords-display');
    const distanceDisplay = document.getElementById('distance-display');
    const btnGeoloc = document.getElementById('btn-geoloc');
    const storeLat = {{ (float) ($store->latitude ?? 36.6175) }};
    const storeLng = {{ (float) ($store->longitude ?? 10.4990) }};
    const baseFee = {{ (int) $fee }};
    const subtotal = {{ (int) $subtotal }};
    const discount = {{ (int) ($discount ?? 0) }};

    function haversineKm(lat1, lon1, lat2, lon2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat/2) ** 2 + Math.cos(lat1 * Math.PI/180) * Math.cos(lat2 * Math.PI/180) * Math.sin(dLon/2) ** 2;
        return (R * 2 * Math.asin(Math.sqrt(a))).toFixed(2);
    }

    let curLat = parseFloat(latInput.value) || 36.6191;
    let curLng = parseFloat(lngInput.value) || 10.5012;

    const map = L.map('checkout-map', { scrollWheelZoom: false }).setView([curLat, curLng], 15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);

    const customerIcon = L.divIcon({
        className: 'custom-pin',
        html: '<div style="font-size:32px;line-height:1;filter:drop-shadow(0 4px 6px rgba(0,0,0,0.3));cursor:grab">📍</div>',
        iconSize: [32, 32],
        iconAnchor: [16, 30]
    });

    const marker = L.marker([curLat, curLng], { draggable: true, icon: customerIcon }).addTo(map);

    function updatePos(lat, lng) {
        latInput.value = lat.toFixed(7);
        lngInput.value = lng.toFixed(7);
        coordsDisplay.textContent = lat.toFixed(5) + ', ' + lng.toFixed(5);
        if (distanceDisplay) distanceDisplay.textContent = haversineKm(storeLat, storeLng, lat, lng);
    }
    updatePos(curLat, curLng);

    marker.on('dragend', e => { const p = e.target.getLatLng(); updatePos(p.lat, p.lng); });
    map.on('click', e => { marker.setLatLng(e.latlng); updatePos(e.latlng.lat, e.latlng.lng); });

    btnGeoloc?.addEventListener('click', () => {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition(pos => {
            marker.setLatLng([pos.coords.latitude, pos.coords.longitude]);
            map.setView([pos.coords.latitude, pos.coords.longitude], 16);
            updatePos(pos.coords.latitude, pos.coords.longitude);
        });
    });

    // Changement d'adresse enregistrée
    document.getElementById('saved-address-select')?.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        if (!opt) return;
        const setVal = (name, val) => {
            const el = document.querySelector(`[name="${name}"]`);
            if (el && val !== undefined) el.value = val;
        };
        setVal('landmark', opt.dataset.landmark || '');
        setVal('building', opt.dataset.building || '');
        setVal('floor', opt.dataset.floor || '');
        setVal('door', opt.dataset.door || '');
        if (opt.dataset.phone) setVal('phone', opt.dataset.phone);
        if (opt.dataset.lat && opt.dataset.lng) {
            const lt = parseFloat(opt.dataset.lat);
            const lg = parseFloat(opt.dataset.lng);
            marker.setLatLng([lt, lg]);
            map.setView([lt, lg], 15);
            updatePos(lt, lg);
        }
    });

    // Bascule mode réception (immédiat / programmé / takeaway)
    const fmtTnd = (m) => (m / 1000).toFixed(3).replace('.', ',') + ' TND';
    document.querySelectorAll('input[name="fulfillment_type"]').forEach(radio => {
        radio.addEventListener('change', () => {
            const mode = radio.value;
            document.getElementById('scheduled-wrap').style.display = mode === 'scheduled' ? 'block' : 'none';
            const schedInput = document.querySelector('input[name="scheduled_for"]');
            if (schedInput) schedInput.disabled = mode !== 'scheduled';
            document.getElementById('address-fields-wrap').style.display = mode === 'takeaway' ? 'none' : 'block';
            const effectiveFee = mode === 'takeaway' ? 0 : baseFee;
            document.getElementById('fee-display').textContent = fmtTnd(effectiveFee);
            document.getElementById('total-display').textContent = fmtTnd(Math.max(0, subtotal + effectiveFee - discount));
            if (mode !== 'takeaway') setTimeout(() => map.invalidateSize(), 150);
        });
    });
});
</script>
@endsection
