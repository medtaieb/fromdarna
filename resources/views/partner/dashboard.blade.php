@extends('layouts.portal')
@section('role', 'partner')
@section('title', 'Console Cuisine · ' . ($store->name ?? 'Partenaire'))

@push('styles')
<style>
    .kitchen-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
        padding-bottom: 6px;
    }
    .kitchen-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 12px;
        margin: 16px 0;
    }
    .order-card {
        border-radius: 16px;
        border: 1.5px solid var(--line);
        padding: 16px;
        background: var(--card);
        margin-bottom: 12px;
        transition: transform .2s, box-shadow .2s;
    }
    .order-card.urgent {
        border-color: #C41317;
        background: rgba(196, 19, 23, 0.03);
    }
    .order-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        border-bottom: 1px solid var(--line);
        padding-bottom: 10px;
        margin-bottom: 12px;
    }
    .order-items-list {
        display: flex;
        flex-direction: column;
        gap: 6px;
        margin-bottom: 14px;
    }
    .order-item-row {
        display: flex;
        justify-content: space-between;
        font-size: 14px;
    }
    .order-actions-bar {
        display: flex;
        gap: 8px;
        align-items: center;
        flex-wrap: wrap;
    }
    .countdown-badge {
        font-variant-numeric: tabular-nums;
        font-weight: 800;
        font-size: 15px;
    }
</style>
@endpush

@section('content')
@if(!$store)
    <div class="al mb" style="background:#FFF9E6;border-left:4px solid var(--accent);padding:14px 18px;border-radius:10px;">
        <span>ℹ️ <strong>Aucun restaurant n'est encore associé à votre compte partenaire.</strong></span>
    </div>

    <x-card style="text-align:center;padding:48px 20px;">
        <div style="font-size:3.5rem;margin-bottom:12px;">🏪</div>
        <h2 style="margin:0 0 10px 0;">Aucun restaurant associé à ce compte</h2>
        <p class="mut" style="max-width:520px;margin:0 auto 24px;line-height:1.6;font-size:0.95rem;">
            Veuillez contacter l'administration FromDarna pour lier votre compte gérant à votre restaurant partenaire.
        </p>
    </x-card>
@else
{{-- ── En-tête de la Console Cuisine ── --}}
<div class="kitchen-header">
    <div>
        <h1 style="margin:0;font-size:24px">{{ $store->emoji }} {{ $store->name }}</h1>
        <div class="mut" style="font-size:13px;margin-top:2px">
            Zone : <strong>{{ $store->zone->name ?? 'Grombalia' }}</strong> · Prép. moyenne : <strong>{{ $store->avg_prep_minutes }} min</strong>
        </div>
    </div>
    <div style="display:flex;align-items:center;gap:10px">
        <button id="btn-enable-notifs" class="btn sm olive glow" type="button" style="display:none;" title="Recevoir les alertes sur l'écran">
            🔔 Activer notifications
        </button>
        <button id="btn-test-sound" class="btn ghost sm" type="button" title="Tester l'alerte sonore">
            🔊 Tester le son
        </button>
        <form method="POST" action="{{ route('partner.store.toggle', $store) }}" style="display:inline">
            @csrf
            <button class="sw {{ $store->is_open ? 'glow' : '' }}" type="submit"
                    aria-pressed="{{ $store->is_open ? 'true' : 'false' }}"
                    data-on="Prend des commandes" data-off="En pause">
                <i></i><span class="lbl">{{ $store->is_open ? 'Prend des commandes' : 'En pause' }}</span>
            </button>
        </form>
    </div>
</div>

@if(session('success'))<div class="flash ok" role="alert">{{ session('success') }}</div>@endif
@if(session('info'))<div class="flash info" role="alert">{{ session('info') }}</div>@endif
@if(session('warning'))<div class="flash warn" role="alert">{{ session('warning') }}</div>@endif

@if(isset($notifications) && $notifications->isNotEmpty())
    <x-card style="margin-bottom:14px;border-left:4px solid var(--rust);background:#FFFDF8">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
            <h2 style="margin:0;font-size:16px">🔔 Notifications récentes ({{ $notifications->count() }})</h2>
            <form method="POST" action="{{ route('notifications.readAll') }}">
                @csrf
                <button class="btn ghost sm" type="submit">Tout marquer comme lu</button>
            </form>
        </div>
        <div style="display:flex;flex-direction:column;gap:6px">
            @foreach($notifications as $notif)
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:6px 10px;background:#fff;border:1px solid var(--line);border-radius:8px;font-size:12.5px">
                    <div>
                        <strong>{{ $notif->title }}</strong> — {{ $notif->body }}
                        <span class="mut">({{ $notif->created_at->diffForHumans() }})</span>
                    </div>
                    @if($notif->order_id)
                        <a href="{{ route('partner.orders.show', $notif->order_id) }}" class="btn sm ghost">Voir</a>
                    @endif
                </div>
            @endforeach
        </div>
    </x-card>
@endif

{{-- ── Statistiques du jour en direct ── --}}
<div class="kitchen-stats">
    <x-card class="glow">
        <div class="mut" style="font-size:12.5px">Commandes du jour</div>
        <div style="font-size:24px;font-weight:800;color:var(--rust);margin-top:2px">
            {{ $todayOrdersCount }}
        </div>
    </x-card>
    <x-card class="glow">
        <div class="mut" style="font-size:12.5px">Ventes brutes (plats)</div>
        <div style="font-size:24px;font-weight:800;color:var(--olive);margin-top:2px">
            {{ \App\Support\Money::tnd($todayRevenue) }}
        </div>
    </x-card>
    <x-card>
        <div class="mut" style="font-size:12.5px">Commission FromDarna (12 %)</div>
        <div style="font-size:22px;font-weight:700;color:var(--tomate);margin-top:2px">
            − {{ \App\Support\Money::tnd($todayCommission) }}
        </div>
    </x-card>
    <x-card class="glow-brand">
        <div class="mut" style="font-size:12.5px">Net restaurant à recevoir</div>
        <div style="font-size:24px;font-weight:800;color:#2E7D32;margin-top:2px">
            {{ \App\Support\Money::tnd($todayNet) }}
        </div>
    </x-card>
</div>

{{-- ── 0. LIVREURS PRÉSENTS & DISPONIBLES ("MAJOUDIN 7ADHER") ── --}}
@php
    $fleetList = $fleetCouriers ?? $activeCouriers;
    $readyCouriersCount = $activeCouriers->count();
@endphp
<x-card style="margin-bottom:18px;border-left:4px solid var(--olive);">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:10px">
        <div>
            <h2 style="margin:0;font-size:17px">🛵 Livreurs disponibles pour vos commandes</h2>
            <div class="mut" style="font-size:12.5px;margin-top:2px">
                <strong>{{ $readyCouriersCount }}</strong> livreur(s) éligible(s) prêt(s) maintenant · <strong>{{ $fleetList->count() }}</strong> actif(s) sur le réseau
            </div>
        </div>
        <a href="{{ route('partner.couriers') }}" class="btn ghost sm">Voir toute la flotte →</a>
    </div>

    @if($fleetList->isNotEmpty())
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            @foreach($fleetList as $cr)
                @php $meta = $cr->courierAvailabilityMeta($store->zone_id); @endphp
                <div style="display:flex;align-items:center;gap:8px;padding:7px 12px;border-radius:10px;border:1px solid var(--line);background:{{ $meta['eligible'] ? '#F3F8F1' : '#FAF8F5' }};opacity:{{ $meta['eligible'] ? '1' : '0.75' }};font-size:12.5px">
                    <span>{{ $meta['icon'] }}</span>
                    <div>
                    <div style="font-weight:700;color:var(--tx)">
                        {{ $cr->name }}
                        @if(!empty($cr->suggested_best))
                            <span class="bd g" style="font-size:10px;margin-left:4px">⭐ Recommandé</span>
                        @endif
                    </div>
                    <div class="mut" style="font-size:11.5px">
                        {{ $meta['label'] }}
                        @if(isset($cr->suggested_distance_km) && $cr->suggested_distance_km !== null)
                            · ~{{ $cr->suggested_distance_km }} km (~{{ $cr->suggested_eta_min ?? 5 }} min)
                        @endif
                        @if($cr->phone)
                            · <a href="tel:{{ $cr->phone }}" style="color:inherit">{{ $cr->phone }}</a>
                        @endif
                    </div>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="mut" style="font-size:13px">Aucun livreur actif pour le moment.</div>
    @endif
</x-card>

{{-- ── 1. NOUVELLES COMMANDES URGENTES (À ACCEPTER EN 60s) ── --}}
@if($newOrders->count())
<div class="glow border-grad" style="padding:18px;border-radius:18px;background:var(--card);margin-bottom:20px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
        <div style="display:flex;align-items:center;gap:10px">
            <span style="font-size:24px">🚨</span>
            <h2 style="margin:0;color:var(--tomate)">{{ $newOrders->count() }} NOUVELLE(S) COMMANDE(S) EN ATTENTE !</h2>
        </div>
        <span class="bd r pulse">Réponse requise dans 60s</span>
    </div>

    @foreach($newOrders as $order)
        <div class="order-card urgent">
            <div class="order-card-header">
                <div>
                    <strong style="font-size:17px">#{{ $order->ref }}</strong>
                    <span class="bd {{ $order->fulfillment_type === 'takeaway' ? 'g' : ($order->fulfillment_type === 'scheduled' ? 'o' : 'x') }}" style="font-size:11px;margin-left:6px">
                        {{ $order->fulfillmentLabel() }}
                    </span>
                    <span class="mut" style="font-size:13px">· Client : <b>{{ $order->user->name ?? 'Client' }}</b> ({{ $order->delivery_phone }})</span>
                </div>
                <div style="text-align:right">
                    <strong style="font-size:17px;color:var(--rust)">{{ \App\Support\Money::tnd($order->subtotal_millimes) }}</strong>
                    <div class="mut" style="font-size:12px">Reçue à {{ $order->created_at->format('H:i:s') }}</div>
                </div>
            </div>

            <div class="order-items-list">
                @foreach($order->items as $it)
                    <div class="order-item-row">
                        <span><strong>{{ $it->quantity }} ×</strong> {{ $it->product_name }}</span>
                        <span class="mut">{{ \App\Support\Money::tnd($it->line_total_millimes) }}</span>
                    </div>
                @endforeach
            </div>

            @if($order->customer_note)
                <div class="al" style="margin-bottom:12px;padding:8px 12px;font-size:13px">
                    📝 <strong>Remarque client :</strong> « {{ $order->customer_note }} »
                </div>
            @endif

            <div class="order-actions-bar" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                {{-- Formulaire de confirmation directe avec choix délai et livreur --}}
                <form method="POST" action="{{ route('partner.orders.accept', $order) }}" style="display:inline-flex;gap:6px;align-items:center;flex-wrap:wrap">
                    @csrf
                    <select name="prep_minutes" class="f" style="padding:6px 8px;font-size:13px;border-radius:8px">
                        <option value="15" selected>⏱️ 15 min</option>
                        <option value="20">⏱️ 20 min</option>
                        <option value="25">⏱️ 25 min</option>
                        <option value="35">⏱️ 35 min</option>
                        <option value="45">⏱️ 45 min</option>
                    </select>
                    @if($order->fulfillment_type !== 'takeaway')
                        <select name="courier_id" class="f" style="padding:6px 8px;font-size:13px;border-radius:8px">
                            <option value="">🛵 Livreur disponible (facultatif)</option>
                            @include('partner.partials.courier-options', ['couriers' => $activeCouriers, 'storeZoneId' => $store->zone_id])
                        </select>
                    @endif
                    <button class="btn olive" type="submit" style="font-weight:700">
                        ✓ Confirmer la commande
                    </button>
                </form>

                {{-- Formulaire de refus avec motif --}}
                <form method="POST" action="{{ route('partner.orders.reject', $order) }}" style="display:inline-flex;gap:6px;margin-left:auto">
                    @csrf
                    <select name="reason" class="f" style="padding:6px 8px;font-size:12px;border-radius:8px" required>
                        <option value="Produit en rupture de stock">Produit en rupture</option>
                        <option value="Cuisine surchargée">Cuisine surchargée</option>
                        <option value="Fermeture exceptionnelle">Fermeture exceptionnelle</option>
                    </select>
                    <button class="btn red sm" type="submit" onclick="return confirm('Refuser cette commande ?')">Refuser</button>
                </form>

                <a href="{{ route('partner.orders.show', $order->id) }}" class="btn ghost sm">
                    Détails du ticket ➔
                </a>
            </div>
        </div>
    @endforeach
</div>
@endif

{{-- ── 2. COLONNES KITCHEN : EN PRÉPARATION & PRÊTES ── --}}
<div class="cols">
    {{-- En cours de préparation --}}
    <x-card>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
            <h2>🍳 En préparation ({{ $preparingOrders->count() }})</h2>
            <span class="mut" style="font-size:12px">En cuisine</span>
        </div>

        @forelse($preparingOrders as $ord)
            @php
                $minsElapsed = $ord->accepted_at ? $ord->accepted_at->diffInMinutes(now()) : 0;
            @endphp
            <div class="order-card">
                <div class="order-card-header">
                    <div>
                        <strong>#{{ $ord->ref }}</strong>
                        <div class="mut" style="font-size:12px">Client : {{ $ord->user->name ?? 'Client' }}</div>
                    </div>
                    <div style="text-align:right">
                        <span class="bd o pulse">En cuisson ({{ $minsElapsed }} min)</span>
                    </div>
                </div>

                <div class="order-items-list">
                    @foreach($ord->items as $it)
                        <div class="order-item-row">
                            <span><strong>{{ $it->quantity }} ×</strong> {{ $it->product_name }}</span>
                        </div>
                    @endforeach
                </div>

                @if($ord->customer_note)
                    <div class="al" style="margin-bottom:10px;padding:6px 10px;font-size:12.5px">
                        📝 {{ $ord->customer_note }}
                    </div>
                @endif

                @if($ord->fulfillment_type === 'takeaway')
                    <div style="padding:6px 10px;background:#F3F8F1;border:1px solid #C8DEC0;border-radius:8px;font-size:12px;margin-bottom:8px">
                        🛍️ <strong>À emporter (Click & Collect)</strong> — le client vient récupérer au comptoir
                    </div>
                @else
                    @include('partner.partials.courier-badge', ['order' => $ord])
                @endif

                <div class="order-actions-bar" style="display:flex;flex-direction:column;gap:8px">
                    <form method="POST" action="{{ route('partner.orders.ready', $ord) }}" style="width:100%">
                        @csrf
                        <button class="btn ghost sm block" type="submit">
                            🔔 Marquer comme prête au comptoir
                        </button>
                    </form>

                    @if($ord->fulfillment_type === 'takeaway')
                        <form method="POST" action="{{ route('partner.orders.deliver', $ord) }}" style="width:100%">
                            @csrf
                            <button class="btn olive sm block" type="submit">✓ Remise au client (Terminer)</button>
                        </form>
                    @else
                        {{-- Sortir pour livraison avec assignation du livreur --}}
                        <form method="POST" action="{{ route('partner.orders.dispatch', $ord) }}" style="display:flex;gap:6px;align-items:center;background:#F9F8F5;padding:8px;border-radius:8px;border:1px solid var(--line);width:100%">
                            @csrf
                            <select name="courier_id" class="f" required style="flex:1;padding:6px 8px;font-size:12.5px;font-weight:600">
                                <option value="">-- Sélectionner livreur --</option>
                                @include('partner.partials.courier-options', ['couriers' => $activeCouriers, 'selectedId' => $ord->courier_id, 'storeZoneId' => $store->zone_id])
                            </select>
                            <button class="btn olive sm" type="submit" style="white-space:nowrap;font-weight:700">
                                🛵 Envoyer avec ce livreur
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="mut" style="padding:24px;text-align:center">Aucun plat en cours de cuisson.</p>
        @endforelse
    </x-card>

    {{-- Prêtes & En attente du coursier --}}
    <x-card>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
            <h2>📦 Prêtes au comptoir ({{ $readyOrders->count() }})</h2>
            <span class="mut" style="font-size:12px">À confier au coursier</span>
        </div>

        @forelse($readyOrders as $ord)
            <div class="order-card" style="border-color:#2E7D32">
                <div class="order-card-header">
                    <div>
                        <strong>#{{ $ord->ref }}</strong>
                        <div class="mut" style="font-size:12px">Prête depuis {{ $ord->ready_at ? $ord->ready_at->diffForHumans() : 'récemment' }}</div>
                    </div>
                    <x-badge type="g">Prête</x-badge>
                </div>

                <div class="order-items-list">
                    @foreach($ord->items as $it)
                        <div class="order-item-row">
                            <span><strong>{{ $it->quantity }} ×</strong> {{ $it->product_name }}</span>
                        </div>
                    @endforeach
                </div>

                @if($ord->fulfillment_type === 'takeaway')
                    <div style="padding:6px 10px;background:#F3F8F1;border:1px solid #C8DEC0;border-radius:8px;font-size:12px;margin-bottom:8px">
                        🛍️ <strong>À emporter (Click & Collect)</strong> — prêt pour le client
                    </div>
                    <form method="POST" action="{{ route('partner.orders.deliver', $ord) }}" style="margin-bottom:8px">
                        @csrf
                        <button class="btn olive sm block" type="submit">✓ Remise au client (Terminer)</button>
                    </form>
                @else
                    @include('partner.partials.courier-badge', ['order' => $ord])

                    {{-- Remettre au coursier et expédier au client --}}
                    <form method="POST" action="{{ route('partner.orders.dispatch', $ord) }}" style="display:flex;gap:6px;align-items:center;background:#F9F8F5;padding:8px;border-radius:8px;border:1px solid var(--line);margin-bottom:8px">
                        @csrf
                        <select name="courier_id" class="f" required style="flex:1;padding:6px 8px;font-size:12.5px;font-weight:600">
                            <option value="">-- Sélectionner livreur --</option>
                            @include('partner.partials.courier-options', ['couriers' => $activeCouriers, 'selectedId' => $ord->courier_id, 'storeZoneId' => $store->zone_id])
                        </select>
                        <button class="btn olive sm" type="submit" style="white-space:nowrap;font-weight:700">
                            🛵 Envoyer avec ce livreur
                        </button>
                    </form>
                @endif

                <a href="{{ route('partner.orders.show', $ord->id) }}" class="btn ghost sm block">
                    Détails de la commande
                </a>
            </div>
        @empty
            <p class="mut" style="padding:24px;text-align:center">Aucune commande en attente de retrait.</p>
        @endforelse
    </x-card>
</div>

{{-- ── 3. COMMANDES EN COURS DE LIVRAISON VERS LE CLIENT ── --}}
@if($inTransitOrders->isNotEmpty())
    <x-card style="margin-top:16px;border-left:4px solid var(--olive);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
            <h2 style="color:var(--olive);margin:0">🛵 En cours de livraison vers le client ({{ $inTransitOrders->count() }})</h2>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(min(280px, 100%), 1fr));gap:14px">
            @foreach($inTransitOrders as $ord)
                <div class="order-card" style="margin:0;border-color:var(--olive);">
                    <div class="order-card-header">
                        <div>
                            <strong>#{{ $ord->ref }}</strong>
                            <div class="mut" style="font-size:12px">Client : <b>{{ $ord->user->name ?? 'Client' }}</b> ({{ $ord->delivery_phone }})</div>
                            <div class="mut" style="font-size:11.5px">📍 {{ $ord->delivery_landmark }}, {{ $ord->delivery_city }}</div>
                        </div>
                        <x-badge type="g">En route</x-badge>
                    </div>
                    <div style="background:var(--bg2);padding:8px 10px;border-radius:8px;font-size:12.5px;margin:8px 0">
                        🛵 <strong>Livreur :</strong> <b>{{ $ord->courier->name ?? 'Livreur' }}</b>
                        @if($ord->courier?->phone) · <a href="tel:{{ $ord->courier->phone }}">{{ $ord->courier->phone }}</a>@endif
                        <div class="mut" style="font-size:11px;margin-top:2px">Sortie pour livraison à {{ $ord->picked_up_at ? $ord->picked_up_at->format('H:i') : '' }}</div>
                    </div>
                    <div style="display:flex;gap:6px">
                        <form method="POST" action="{{ route('partner.orders.deliver', $ord) }}" style="flex:1">
                            @csrf
                            <button class="btn olive sm block" type="submit">
                                ✓ Marquer comme livrée
                            </button>
                        </form>
                        <a href="{{ route('partner.orders.show', $ord->id) }}" class="btn ghost sm">
                            Détails
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </x-card>
@endif

{{-- ── 4. LIVRÉES AUJOURD'HUI (AVEC NOM DU LIVREUR) ── --}}
@if($deliveredToday->isNotEmpty())
    <x-card style="margin-top:16px">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
            <h2 style="margin:0">✅ Livrées aujourd'hui ({{ $deliveredToday->count() }})</h2>
            <a href="{{ route('partner.orders', ['status' => 'delivered']) }}" class="btn ghost sm">Voir l'historique</a>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(min(240px, 100%), 1fr));gap:10px">
            @foreach($deliveredToday->take(6) as $ord)
                <div style="padding:10px 12px;border:1px solid var(--line);border-radius:10px;background:#FAFBF9;font-size:13px">
                    <div style="display:flex;justify-content:space-between;align-items:center">
                        <strong>#{{ $ord->ref }}</strong>
                        <strong style="color:var(--olive)">{{ \App\Support\Money::tnd($ord->subtotal_millimes) }}</strong>
                    </div>
                    <div class="mut" style="font-size:12px;margin-top:2px">Client : {{ $ord->user->name ?? 'Client' }}</div>
                    <div style="font-size:12px;margin-top:4px;font-weight:600">
                        🛵 Livreur : {{ $ord->courier?->name ?? 'Non spécifié' }}
                    </div>
                </div>
            @endforeach
        </div>
    </x-card>
@endif

{{-- ── Audio Chime Web Audio API (Alerte sonore 100% autonome sans fichier externe) ── --}}
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Synthétiseur d'alerte sonore de cuisine (Deux bips clairs)
    function playKitchenChime() {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const now = ctx.currentTime;

            // Bip 1 (note aiguë)
            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(880, now); // Note La
            gain1.gain.setValueAtTime(0.3, now);
            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.35);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.35);

            // Bip 2 (note plus haute harmonique)
            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'triangle';
            osc2.frequency.setValueAtTime(1174.66, now + 0.18); // Note Ré
            gain2.gain.setValueAtTime(0.4, now + 0.18);
            gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.65);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.18);
            osc2.stop(now + 0.65);
        } catch (e) {
            console.log("AudioContext bloqué par le navigateur", e);
        }
    }

    // Gestion des notifications système
    const btnNotifs = document.getElementById('btn-enable-notifs');
    if (btnNotifs && "Notification" in window) {
        if (Notification.permission !== "granted") {
            btnNotifs.style.display = 'inline-block';
            btnNotifs.addEventListener('click', function () {
                FromDarnaNotifier.requestPermission(function (perm) {
                    if (perm === "granted") {
                        btnNotifs.style.display = 'none';
                        FromDarnaNotifier.send("✓ Notifications activées !", {
                            body: "Vous recevrez les alertes de commandes même en arrière-plan.",
                            soundType: 'success'
                        });
                    }
                });
            });
        }
    }

    // Bouton de test du son
    const btnSound = document.getElementById('btn-test-sound');
    if (btnSound) {
        btnSound.addEventListener('click', function () {
            FromDarnaNotifier.playBeep('default');
            FromDarnaNotifier.send("Test d'alerte cuisine", {
                body: "Le carillon de notification fonctionne correctement.",
                soundType: 'default'
            });
        });
    }

    // Surveillance automatique des nouvelles commandes toutes les 4 secondes
    let previousNewCount = {{ $newOrders->count() }};
    let previousActiveCount = {{ $preparingOrders->count() + $readyOrders->count() }};

    function checkLiveOrders() {
        fetch("{{ route('partner.api.live') }}")
            .then(res => res.json())
            .then(data => {
                if (data.new_count > previousNewCount || (previousActiveCount !== null && data.active_count !== previousActiveCount)) {
                    if (data.new_count > previousNewCount) {
                        const first = data.new_orders && data.new_orders[0] ? data.new_orders[0] : null;
                        const refText = first ? ` #${first.ref} (${first.total_tnd})` : '';
                        
                        FromDarnaNotifier.send("🔔 Nouvelle commande reçue !", {
                            body: `Commande${refText} en attente de préparation en cuisine !`,
                            soundType: 'urgent',
                            vibrate: [300, 150, 300]
                        });
                    }
                    // Recharger la page pour synchroniser la console en direct
                    setTimeout(() => window.location.reload(), 1200);
                }
                previousNewCount = data.new_count;
                previousActiveCount = data.active_count;
            })
            .catch(err => console.log("Erreur polling commandes", err));
    }

    setInterval(checkLiveOrders, 4000);
});
</script>
@endif
@endsection
