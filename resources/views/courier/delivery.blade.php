@extends('layouts.portal')
@section('role', 'courier')
@section('title', __('Course') . ' ' . ($order?->ref ?? '#FD-1041'))

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<style>
    #courier-map {
        height: 320px;
        width: 100%;
        border-radius: 16px;
        border: 1.5px solid var(--line);
        box-shadow: 0 4px 14px rgba(0,0,0,0.06);
        margin: 12px 0;
        z-index: 1;
    }
    .nav-buttons {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-top: 8px;
    }
</style>
@endpush

@section('content')
@php
    $storeLat = (float)($order?->store->latitude ?? 36.6175);
    $storeLng = (float)($order?->store->longitude ?? 10.4990);
    $custLat  = (float)($order?->delivery_lat ?? 36.6191);
    $custLng  = (float)($order?->delivery_lng ?? 10.5012);
    $cLat     = (float)($courierLocation?->latitude ?? 36.6185);
    $cLng     = (float)($courierLocation?->longitude ?? 10.5020);

    // Destination actuelle selon l'étape :
    // Si la commande n'est pas encore récupérée au restaurant -> destination = restaurant
    // Dès qu'elle est récupérée (PICKED_UP) -> destination = client
    $isPickedUp = in_array($order?->status, ['PICKED_UP', 'DELIVERED']);
    $destLat = $isPickedUp ? $custLat : $storeLat;
    $destLng = $isPickedUp ? $custLng : $storeLng;
    $destLabel = $isPickedUp ? __('Client') . ' : ' . ($order?->delivery_landmark ?? __('Domicile')) : __('Restaurant') . ' : ' . ($order?->store->name ?? __('Point de retrait'));
@endphp

<x-title :title="__('Course') . ' ' . ($order?->ref ?? '#FD-1041')" :sub="($order?->store->name ?? 'Dar Zitouna') . (app()->getLocale() === 'ar' ? ' ⬅ ' : ' ➔ ') . ($order?->user->name ?? $order?->delivery_landmark ?? __('Client'))">
    <x-slot name="actions">
        <x-badge :type="$order?->statusBadgeType() ?? 'g'">{{ $order?->statusLabel() ?? __('En cours') }}</x-badge>
        <x-btn variant="ghost" size="sm" :href="route('courier.incident')">{{ __('Signaler un incident') }}</x-btn>
    </x-slot>
</x-title>

@if(session('success'))<div class="flash ok" role="alert">{{ session('success') }}</div>@endif
@if(session('warning'))<div class="flash warn" role="alert">{{ session('warning') }}</div>@endif

<div class="cols">
    <x-card>
        <h2>🗺️ {{ __('Tracé d\'itinéraire en direct') }}</h2>
        <div id="courier-map"></div>

        <div class="nav-buttons">
            <a href="https://www.google.com/maps/dir/?api=1&origin={{ $cLat }},{{ $cLng }}&destination={{ $destLat }},{{ $destLng }}&travelmode=driving"
               target="_blank" rel="noopener" class="btn block glow grad-animate" style="flex:1;text-align:center">
                🧭 {{ __('Naviguer vers :dest (Google Maps)', ['dest' => $destLabel]) }}
            </a>
            @if($order?->delivery_phone)
                <a href="tel:{{ $order->delivery_phone }}" class="btn ghost sm" style="display:flex;align-items:center;gap:6px">
                    📞 {{ __('Appeler client') }} (<span dir="ltr">{{ $order->delivery_phone }}</span>)
                </a>
            @endif
        </div>

        <div style="margin-top:14px;padding:10px 14px;background:var(--bg2);border-radius:12px;font-size:13px;display:flex;justify-content:space-between">
            <span>🛵 <strong>{{ __('Ma position GPS :') }}</strong> <span id="courier-coords-text" dir="ltr">{{ round($cLat, 5) }}, {{ round($cLng, 5) }}</span></span>
            <span class="bd g" id="gps-status-badge">📡 {{ __('GPS Actif') }}</span>
        </div>
    </x-card>

    <div class="stack">
        <x-card>
            <h2>{{ __('Progression de la livraison') }}</h2>
            @php
                $dStatus = $order?->delivery_status;
                $statusIndex = 0;
                if ($dStatus === 'ASSIGNED')             $statusIndex = 1;
                if ($dStatus === 'ARRIVED_AT_STORE')     $statusIndex = 2;
                if ($dStatus === 'PICKED_UP' || $order?->status === 'PICKED_UP') $statusIndex = 3;
                if ($dStatus === 'EN_ROUTE_TO_CUSTOMER') $statusIndex = 4;
                if ($dStatus === 'ARRIVED_AT_CUSTOMER')  $statusIndex = 5;
                if ($order?->status === 'DELIVERED')     $statusIndex = 6;
            @endphp
            <x-timeline :current="$statusIndex" :steps="[
                [__('Mission affectée'), $order?->courier_assigned_at ? $order->courier_assigned_at->format('H:i') : __('En attente')],
                [__('Acceptée par le livreur'), $order?->courier_accepted_at ? $order->courier_accepted_at->format('H:i') : __('À confirmer')],
                [__('Arrivé au restaurant'), $order?->arrived_at_store_at ? $order->arrived_at_store_at->format('H:i') : ($order?->store->name ?? __('Retrait'))],
                [__('Commande récupérée'), $order?->picked_up_at ? $order->picked_up_at->format('H:i') : __('Au comptoir')],
                [__('Départ vers le client'), $order?->departed_to_customer_at ? $order->departed_to_customer_at->format('H:i') : ($order?->delivery_city ?? __('En route'))],
                [__('Arrivé à destination'), $order?->arrived_at_customer_at ? $order->arrived_at_customer_at->format('H:i') : ($order?->delivery_landmark ?? __('Client'))],
                [__('Livrée / Terminée'), $order?->delivered_at ? $order->delivered_at->format('H:i') : __('Code client & cash')],
            ]" />
        </x-card>

        @if(!$order)
            <x-card>
                <div style="text-align:center;padding:18px">
                    <span style="font-size:32px">🛵</span>
                    <h3>{{ __('Aucune livraison affectée actuellement') }}</h3>
                    <p class="mut">{{ __('Dès qu\'un restaurant vous affecte une course, vous pourrez la suivre étape par étape ici.') }}</p>
                    <x-btn :href="route('courier.dashboard')" style="margin-top:10px">{{ __('Retour au tableau de bord') }}</x-btn>
                </div>
            </x-card>
        @elseif($order->status !== 'DELIVERED')
            @php $dStatus = $order->delivery_status; @endphp

            @if(!$dStatus || $dStatus === 'PENDING_COURIER')
                <x-card>
                    <h2>{{ __('Prise en charge de la mission') }}</h2>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <form method="POST" action="{{ route('courier.order.status', $order) }}" style="flex:1">
                            @csrf
                            <input type="hidden" name="status" value="COURIER_ACCEPT">
                            <button class="btn olive block glow" type="submit">✓ {{ __('Accepter la mission (« Affectée »)') }}</button>
                        </form>
                        <form method="POST" action="{{ route('courier.order.status', $order) }}">
                            @csrf
                            <input type="hidden" name="status" value="COURIER_REFUSE">
                            <button class="btn ghost" style="color:#C41317" type="submit" onclick="return confirm(@js(__('Refuser cette mission ?')))">✕ {{ __('Refuser') }}</button>
                        </form>
                    </div>
                </x-card>
            @elseif($dStatus === 'ASSIGNED')
                <x-card>
                    <h2>{{ __('Étape 1 · Arrivée au restaurant') }}</h2>
                    <form method="POST" action="{{ route('courier.order.status', $order) }}">
                        @csrf
                        <input type="hidden" name="status" value="ARRIVED_AT_STORE">
                        <button class="btn olive block glow" type="submit">
                            📍 {{ __('Je suis arrivé au restaurant') }} ({{ $order->store->name }})
                        </button>
                    </form>
                </x-card>
            @elseif($dStatus === 'ARRIVED_AT_STORE')
                <x-card>
                    <h2>{{ __('Étape 2 · Récupération au comptoir') }}</h2>
                    <form method="POST" action="{{ route('courier.order.status', $order) }}">
                        @csrf
                        <input type="hidden" name="status" value="PICKED_UP">
                        <button class="btn olive block glow" type="submit">
                            🛍️ {{ __('J\'ai récupéré la commande au restaurant') }}
                        </button>
                    </form>
                </x-card>
            @elseif($dStatus === 'PICKED_UP')
                <x-card>
                    <h2>{{ __('Étape 3 · Départ vers le client') }}</h2>
                    <form method="POST" action="{{ route('courier.order.status', $order) }}">
                        @csrf
                        <input type="hidden" name="status" value="EN_ROUTE_TO_CUSTOMER">
                        <button class="btn olive block glow" type="submit">
                            🛵 {{ __('Départ vers le client') }} ({{ $order->delivery_landmark }})
                        </button>
                    </form>
                </x-card>
            @elseif($dStatus === 'EN_ROUTE_TO_CUSTOMER')
                <x-card>
                    <h2>{{ __('Étape 4 · Arrivée chez le client') }}</h2>
                    <form method="POST" action="{{ route('courier.order.status', $order) }}">
                        @csrf
                        <input type="hidden" name="status" value="ARRIVED_AT_CUSTOMER">
                        <button class="btn olive block glow" type="submit">
                            🏠 {{ __('Je suis arrivé à destination') }}
                        </button>
                    </form>
                </x-card>
            @else
                <x-card>
                    <h2>{{ __('Étape finale · Confirmation de remise') }}</h2>
                    <form method="POST" action="{{ route('courier.order.status', $order) }}" class="stack">
                        @csrf
                        <input type="hidden" name="status" value="DELIVERED">
                        <x-field :label="__('Code de livraison donné par le client *')" name="otp" :placeholder="__('4 chiffres (ex : :code)', ['code' => $order->delivery_code])" inputmode="numeric" required />
                        <div class="sum t"><span>{{ __('Cash à encaisser') }}</span><span>{{ \App\Support\Money::tnd($order->total_millimes) }}</span></div>
                        <button class="btn block glow grad-animate" type="submit">
                            ✅ {{ __('Confirmer la remise et terminer la livraison') }}
                        </button>
                    </form>
                </x-card>
            @endif
        @else
            <x-card>
                <div style="text-align:center;padding:18px">
                    <span style="font-size:36px">🎉</span>
                    <h3>{{ __('Course livrée et commande terminée') }}</h3>
                    <x-btn :href="route('courier.dashboard')" style="margin-top:10px">{{ __('Retour au tableau de bord') }}</x-btn>
                </div>
            </x-card>
        @endif
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const sLat = {{ $storeLat }};
    const sLng = {{ $storeLng }};
    const cLat = {{ $custLat }};
    const cLng = {{ $custLng }};
    let courierLat = {{ $cLat }};
    let courierLng = {{ $cLng }};

    // 1. Initialiser la carte Leaflet
    const map = L.map('courier-map', { scrollWheelZoom: false }).setView([courierLat, courierLng], 14);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© OpenStreetMap'
    }).addTo(map);

    // Icônes personnalisées
    const storeIcon = L.divIcon({
        className: 'map-icon-store',
        html: '<div style="font-size:30px;line-height:1;filter:drop-shadow(0 4px 6px rgba(0,0,0,0.3))">🍽️</div>',
        iconSize: [30, 30], iconAnchor: [15, 28]
    });

    const custIcon = L.divIcon({
        className: 'map-icon-cust',
        html: '<div style="font-size:32px;line-height:1;filter:drop-shadow(0 4px 6px rgba(0,0,0,0.3))">🏠</div>',
        iconSize: [32, 32], iconAnchor: [16, 30]
    });

    const courierIcon = L.divIcon({
        className: 'map-icon-courier',
        html: '<div style="font-size:34px;line-height:1;filter:drop-shadow(0 4px 8px rgba(196,19,23,0.5))">🛵</div>',
        iconSize: [34, 34], iconAnchor: [17, 30]
    });

    // Marqueurs
    const mStore = L.marker([sLat, sLng], { icon: storeIcon }).addTo(map).bindPopup('<b>' + @js(__('Restaurant') . ' :') + '</b> ' + @js($order?->store->name ?? __('Restaurant')));
    const mCust  = L.marker([cLat, cLng], { icon: custIcon }).addTo(map).bindPopup('<b>' + @js(__('Livraison') . ' :') + '</b> ' + @js($order?->delivery_landmark ?? __('Client')));
    const mCourier = L.marker([courierLat, courierLng], { icon: courierIcon }).addTo(map).bindPopup('<b>' + @js(__('Ma position')) + '</b>');

    // Tracé d'itinéraire (polyline colorée FromDarna)
    const routeLine = L.polyline([
        [courierLat, courierLng],
        [sLat, sLng],
        [cLat, cLng]
    ], {
        color: '#98551C',
        weight: 5,
        opacity: 0.85,
        dashArray: '8, 8',
        lineCap: 'round'
    }).addTo(map);

    // Ajuster le zoom pour englober tous les points
    map.fitBounds(L.featureGroup([mStore, mCust, mCourier]).getBounds().pad(0.15));

    // 2. Diffusion en direct de la position GPS du livreur (Background Tracking)
    if (navigator.geolocation) {
        navigator.geolocation.watchPosition(
            function (pos) {
                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;
                const heading = pos.coords.heading || 0;
                const speed = pos.coords.speed ? (pos.coords.speed * 3.6) : 0;

                // Mettre à jour le marqueur sur la carte
                mCourier.setLatLng([lat, lng]);
                routeLine.setLatLngs([[lat, lng], [sLat, sLng], [cLat, cLng]]);

                document.getElementById('courier-coords-text').textContent = lat.toFixed(5) + ', ' + lng.toFixed(5);

                // Envoyer au serveur FromDarna (API ping)
                fetch("{{ route('courier.location.ping') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        latitude: lat,
                        longitude: lng,
                        heading: heading,
                        speed: speed
                    })
                }).catch(err => console.log("Ping GPS silencieux", err));
            },
            function (err) {
                console.log("Erreur GPS livreur:", err);
                const badge = document.getElementById('gps-status-badge');
                if (badge) { badge.className = 'bd o'; badge.textContent = @js('📡 ' . __('GPS Simulé')); }
            },
            { enableHighAccuracy: true, maximumAge: 10000, timeout: 8000 }
        );
    }
});
</script>
@endsection
