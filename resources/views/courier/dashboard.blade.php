@extends('layouts.portal')
@section('role', 'courier')
@section('title', 'Ma course · ' . ($user->name ?? 'Livreur'))

@section('content')
@php
    $isOnline = (bool) ($courierLocation?->is_online);
@endphp
<x-title :title="'Bonjour ' . ($user->name ?? 'Livreur')" :sub="'Grombalia · ' . ($user->isCashLimitExceeded() ? 'Plafond cash atteint' : ($isOnline ? 'Disponible pour les restaurants' : 'En pause'))">
    <x-slot name="actions">
        @if($isLimitExceeded)
            <span class="bd r pulse">⚠️ Plafond 150 TND dépassé</span>
        @endif
        <form method="POST" action="{{ route('courier.availability.toggle') }}" style="display:inline">
            @csrf
            <button type="submit" class="btn sm {{ $isOnline ? 'olive' : 'ghost' }}">
                @if($isOnline)
                    <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#fff;margin-right:4px"></span>🟢 Disponible (Prêt)
                @else
                    ⚪ En pause (Passer disponible)
                @endif
            </button>
        </form>
    </x-slot>
</x-title>

@if(session('success'))<div class="flash ok" role="alert">{{ session('success') }}</div>@endif
@if(session('info'))<div class="flash info" role="alert">{{ session('info') }}</div>@endif
@if(session('warning'))<div class="flash warn" role="alert">{{ session('warning') }}</div>@endif

@if(isset($notifications) && $notifications->isNotEmpty())
    <x-card style="margin-bottom:14px;border-left:4px solid var(--rust);background:#FFFDF8">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
            <h2 style="margin:0;font-size:16px">🔔 Notifications de mission ({{ $notifications->count() }})</h2>
            <form method="POST" action="{{ route('notifications.readAll') }}">
                @csrf
                <button class="btn ghost sm" type="submit">Tout marquer comme lu</button>
            </form>
        </div>
        <div style="display:flex;flex-direction:column;gap:6px">
            @foreach($notifications as $notif)
                <div style="padding:7px 10px;background:#fff;border:1px solid var(--line);border-radius:8px;font-size:12.5px">
                    <strong>{{ $notif->title }}</strong> — {{ $notif->body }}
                    <span class="mut">({{ $notif->created_at->diffForHumans() }})</span>
                </div>
            @endforeach
        </div>
    </x-card>
@endif

{{-- ── Alerte blocage plafond 150 TND ── --}}
@if($isLimitExceeded)
<div class="flash warn glow" role="alert" style="border-color:#C41317;margin-bottom:16px">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
        <div>
            <strong style="color:var(--tomate);font-size:15px">🛑 Plafond de cash atteint ({{ \App\Support\Money::tnd($heldCash) }} / {{ \App\Support\Money::tnd($cashLimit) }})</strong>
            <p style="margin:4px 0 0;font-size:13px">Pour des raisons de sécurité, vous ne pouvez plus accepter de courses en cash tant que vous n'avez pas déposé vos encaissements au bureau FromDarna de Grombalia.</p>
        </div>
        <x-btn :href="route('courier.cash')" variant="red" size="sm" class="glow">Déposer mon cash au QG</x-btn>
    </div>
</div>
@endif

{{-- ── Proposition de course disponible ── --}}
@if($availableOrder && !$activeOrder)
<div class="al glow border-grad" style="margin-bottom:16px">
    <div>
        <strong>Nouvelle course proposée !</strong> ·
        {{ $availableOrder->store->name }} ➔ {{ $availableOrder->delivery_landmark ?? $availableOrder->delivery_city }} ·
        Cash à encaisser : <strong>{{ \App\Support\Money::tnd($availableOrder->total_millimes) }}</strong>
    </div>
    <span class="acts">
        @if(!$isLimitExceeded)
            <form method="POST" action="{{ route('courier.order.status', $availableOrder) }}" style="display:inline">
                @csrf
                <input type="hidden" name="status" value="ACCEPTED">
                <button class="btn olive sm glow" type="submit">✓ Accepter la course</button>
            </form>
        @else
            <button class="btn sm" disabled title="Plafond dépassé">Bloqué (Remise requise)</button>
        @endif
        <form method="POST" action="{{ route('courier.order.status', $availableOrder) }}" style="display:inline">
            @csrf
            <input type="hidden" name="status" value="DECLINED">
            <button class="btn ghost sm" type="submit">✕ Refuser</button>
        </form>
    </span>
</div>
@endif

<div class="grid g4" style="margin-bottom:16px">
    <x-stat label="Livraisons terminées" :value="$completedDeliveriesCount ?? 0" sub="Total historique" />
    <x-stat label="Gains aujourd'hui" :value="\App\Support\Money::tnd($todayEarnings ?? 0)" sub="2,500 TND / course" />
    <x-stat label="Gains cumulés" :value="\App\Support\Money::tnd($totalEarnings ?? 0)" sub="Historique complet" />
    <x-stat label="Note moyenne" :value="$averageRating ? ('★ ' . number_format($averageRating, 1) . '/5') : '—'" sub="Évaluations clients" />
</div>

<div class="cols">
    {{-- Courses assignées par le restaurant --}}
    <x-card>
        @if($assignedOrders->isNotEmpty())
            <div class="row" style="margin-bottom:10px">
                <h2>Courses assignées ({{ $assignedOrders->count() }})</h2>
                <x-badge type="g">🛵 Assignées à {{ $user->name }}</x-badge>
            </div>

            <div style="display:flex;flex-direction:column;gap:14px">
                @foreach($assignedOrders as $ord)
                    @php
                        $isPendingMission = ($ord->delivery_status === 'PENDING_COURIER' || !$ord->delivery_status);
                    @endphp
                    <div style="padding:12px;border:1.5px solid {{ $isPendingMission ? 'var(--rust)' : 'var(--line)' }};border-radius:12px;background:{{ $ord->status === 'PICKED_UP' ? '#F6FAF3' : '#FFFDF8' }}">
                        <div class="row" style="margin-bottom:8px;gap:8px;flex-wrap:wrap">
                            <strong>Course #{{ $ord->ref }}</strong>
                            <div style="display:flex;gap:6px;align-items:center">
                                <x-badge :type="$ord->statusBadgeType()">{{ $ord->statusLabel() }}</x-badge>
                                @if($ord->deliveryStatusLabel())
                                    <x-badge :type="$ord->deliveryStatusBadgeType()">{{ $ord->deliveryStatusLabel() }}</x-badge>
                                @endif
                            </div>
                        </div>
                        <div class="grid g2" style="margin-top:6px">
                            <div>
                                <span class="mut">Point de retrait</span><br>
                                <b>🍽️ {{ $ord->store->name }}</b><br>
                                <span class="mut">{{ $ord->store->address ?? 'Centre-ville' }}</span>
                            </div>
                            <div>
                                <span class="mut">Point de livraison</span><br>
                                <b>🏠 {{ $ord->user->name ?? 'Client' }}</b>
                                @if($ord->delivery_phone)
                                    · <a href="tel:{{ $ord->delivery_phone }}" style="font-size:12.5px">📞 {{ $ord->delivery_phone }}</a>
                                @endif
                                <br>
                                <span class="mut">{{ $ord->delivery_city }} · {{ $ord->delivery_landmark }}</span>
                            </div>
                        </div>
                        <div class="sum t" style="margin-top:10px">
                            <span>Cash à encaisser au client</span>
                            <span>{{ \App\Support\Money::tnd($ord->total_millimes) }}</span>
                        </div>

                        @if($isPendingMission)
                            <div style="margin-top:10px;padding:10px;background:#FFF7EE;border:1px solid #E5C29F;border-radius:10px">
                                <div style="font-size:12.5px;font-weight:700;margin-bottom:8px;color:var(--rust)">
                                    🔔 Nouvelle mission affectée par {{ $ord->store->name }} — confirmez votre prise en charge :
                                </div>
                                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                                    <form method="POST" action="{{ route('courier.order.status', $ord) }}" style="display:inline">
                                        @csrf
                                        <input type="hidden" name="status" value="COURIER_ACCEPT">
                                        <button class="btn olive sm glow" type="submit">✓ Accepter la mission</button>
                                    </form>
                                    <form method="POST" action="{{ route('courier.order.status', $ord) }}" style="display:inline-flex;gap:6px;align-items:center">
                                        @csrf
                                        <input type="hidden" name="status" value="COURIER_REFUSE">
                                        <input type="text" name="reason" placeholder="Motif (facultatif)" style="padding:5px 8px;font-size:12px;border-radius:6px;border:1px solid #ccc;width:140px">
                                        <button class="btn ghost sm" style="color:#C41317" type="submit" onclick="return confirm('Refuser cette mission ? Le restaurant sera averti.')">✕ Refuser</button>
                                    </form>
                                </div>
                            </div>
                        @else
                            <div class="acts" style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap">
                                <x-btn :href="route('courier.delivery', $ord->id)" class="glow grad-animate">
                                    🗺️ Suivre & mettre à jour les étapes
                                </x-btn>
                                <x-btn variant="ghost" href="https://www.google.com/maps/dir/?api=1&destination={{ $ord->delivery_lat ?? 36.6191 }},{{ $ord->delivery_lng ?? 10.5012 }}" target="_blank">
                                    🧭 Google Maps
                                </x-btn>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            <h2>Aucune course en cours</h2>
            <p class="mut">Vous êtes {{ $isOnline ? 'disponible' : 'en pause' }}. Les commandes qui vous sont confiées par les restaurants apparaîtront ici automatiquement.</p>
            <x-btn :href="route('courier.delivery')" variant="ghost" size="sm" style="margin-top:8px">
                Voir la dernière course archivée
            </x-btn>
        @endif
    </x-card>

    {{-- Caisse Cash en direct --}}
    <x-card>
        <div style="display:flex;justify-content:space-between;align-items:center">
            <h2>Mon cash en poche</h2>
            <span class="bd {{ $isLimitExceeded ? 'r pulse' : ($cashPercent > 75 ? 'o' : 'g') }}">
                {{ $cashPercent }} % du plafond
            </span>
        </div>

        <div class="stat" style="margin-top:8px">
            <b style="font-size:32px;color:{{ $isLimitExceeded ? 'var(--tomate)' : 'inherit' }}">{{ \App\Support\Money::tnd($heldCash) }}</b>
        </div>

        <div class="bar {{ $cashPercent > 80 ? 'warn' : '' }}" style="margin:10px 0">
            <i style="width:{{ $cashPercent }}%"></i>
        </div>

        <div style="display:flex;justify-content:space-between;font-size:12px" class="mut">
            <span>0 TND</span>
            <span>Plafond : <strong>{{ \App\Support\Money::tnd($cashLimit) }}</strong></span>
        </div>

        <p class="mut" style="font-size:12.5px;margin-top:10px">
            Au-delà de {{ \App\Support\Money::tnd($cashLimit) }}, le système bloque automatiquement les nouvelles courses cash jusqu'à la remise au QG.
        </p>

        <div style="margin-top:12px;display:flex;gap:8px">
            <x-btn :href="route('courier.cash')" class="glow sm block" style="flex:1;text-align:center">
                💵 Déposer le cash
            </x-btn>
            <x-btn :href="route('courier.earnings')" variant="ghost" size="sm">
                Historique des gains
            </x-btn>
        </div>
    </x-card>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Diffusion GPS en temps réel continue (Background location)
    if (navigator.geolocation) {
        navigator.geolocation.watchPosition(
            function (pos) {
                fetch("{{ route('courier.location.ping') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        latitude: pos.coords.latitude,
                        longitude: pos.coords.longitude,
                        heading: pos.coords.heading || 0,
                        speed: pos.coords.speed ? (pos.coords.speed * 3.6) : 0
                    })
                }).catch(err => console.log("Ping GPS silencieux", err));
            },
            function (err) {
                console.log("GPS livreur", err);
            },
            { enableHighAccuracy: true, maximumAge: 10000, timeout: 8000 }
        );
    }

    // 2. Surveillance automatique des nouvelles courses (Sync temps réel 5s + Notification)
    let hadAvailable = {{ $availableOrder ? 'true' : 'false' }};

    // Demande de permission notification pour le livreur
    if ("Notification" in window && Notification.permission === "default") {
        document.body.addEventListener('click', function requestOnce() {
            FromDarnaNotifier.requestPermission();
            document.body.removeEventListener('click', requestOnce);
        }, { once: true });
    }

    setInterval(function () {
        fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(res => res.text())
            .then(html => {
                // Si une nouvelle course apparaît, notifier et recharger
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const hasNow = !!doc.querySelector('.card.hot');
                if (hasNow && !hadAvailable) {
                    hadAvailable = true;
                    FromDarnaNotifier.send("🛵 Nouvelle course disponible !", {
                        body: "Une commande est prête en cuisine pour livraison. Ouvrez pour accepter.",
                        soundType: 'urgent',
                        vibrate: [400, 200, 400]
                    });
                    setTimeout(() => window.location.reload(), 1500);
                }
            })
            .catch(err => console.log("Vérification courses", err));
    }, 5000);
});
</script>
@endpush
@endsection
