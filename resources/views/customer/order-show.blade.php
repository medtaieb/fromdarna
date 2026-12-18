@extends('layouts.site')
@section('title', __('Commande') . ' ' . $order->ref)

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<style>
    #customer-tracking-map {
        height: 270px;
        width: 100%;
        border-radius: 16px;
        border: 1.5px solid var(--line);
        box-shadow: 0 4px 14px rgba(0,0,0,0.06);
        margin: 14px 0 6px;
        z-index: 1;
    }
</style>
@endpush

@section('content')
<x-title :title="__('Commande') . ' ' . $order->ref" :sub="$order->store->name . ' · ' . __('passée le :date à :time', ['date' => $order->created_at->format('d/m/Y'), 'time' => $order->created_at->format('H:i')])">
    <x-slot name="actions">
        <x-badge :type="$order->statusBadgeType()" id="order-status-badge">{{ $order->statusLabel() }}</x-badge>
    </x-slot>
</x-title>

@if(session('success'))<div class="flash ok" role="alert">{{ session('success') }}</div>@endif
@if(session('info'))<div class="flash info" role="alert">{{ session('info') }}</div>@endif
@if(session('warning'))<div class="flash warn" role="alert">{{ session('warning') }}</div>@endif

@if(isset($notifications) && $notifications->isNotEmpty())
    <div class="al g" style="margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
        <div>
            @foreach($notifications->take(2) as $notif)
                <div><strong>{{ $notif->title }}</strong> — {{ $notif->body }}</div>
            @endforeach
        </div>
        <form method="POST" action="{{ route('notifications.readAll') }}">
            @csrf
            <button class="btn ghost sm" type="submit">✓ {{ __('Lu') }}</button>
        </form>
    </div>
@endif

<div class="cols">
    <x-card>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
            <h2 style="margin:0;">{{ __('Où en est ma commande ?') }}</h2>
            <button id="btn-cust-notif" class="btn sm ghost" style="display:none;padding:3px 8px;font-size:12px;" type="button">
                🔔 {{ __('Activer alertes') }}
            </button>
        </div>
        @if($order->deliveryStatusLabel())
            <div style="margin:6px 0 12px;font-size:13px">
                <strong>{{ __('État livraison :') }}</strong>
                <x-badge :type="$order->deliveryStatusBadgeType()" id="delivery-status-badge">{{ $order->deliveryStatusLabel() }}</x-badge>
            </div>
        @endif

        @php
            $statusOrder = ['PLACED', 'ACCEPTED', 'READY', 'PICKED_UP', 'DELIVERED'];
            $currentIdx  = array_search($order->status, $statusOrder);
            if ($currentIdx === false) $currentIdx = 0;
        @endphp
        <x-timeline :current="$currentIdx" :steps="[
            [__('Commande reçue'), __('Le restaurant a été prévenu.')],
            [__('En préparation'), __('Prête dans ≈ :min min.', ['min' => $order->store->avg_prep_minutes ?? 15])],
            [__('Prête & Livreur affecté'), __('Prise en charge par le livreur.')],
            [__('En route vers vous'), __('Suivez la position du livreur.')],
            [__('Terminée / Livrée'), __('Donnez le code au livreur et réglez en cash.')],
        ]" />

        {{-- ── Carte de suivi GPS en direct ── --}}
        <div style="margin-top:20px;border-top:1px dashed var(--line);padding-top:16px">
            <div style="display:flex;justify-content:space-between;align-items:center">
                <h3 style="margin:0;font-size:16px">🗺️ {{ __('Suivi de votre livraison sur la carte') }}</h3>
                <span class="bd g" id="courier-live-pill" style="{{ $order->courier ? '' : 'display:none' }}">
                    🛵 {{ __('Livreur en direct') }}
                </span>
            </div>

            <div id="customer-tracking-map"></div>

            <div id="courier-info-bar" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;padding:10px 14px;background:{{ $order->courier ? '#F3F8F1' : 'var(--bg2)' }};border:1px solid {{ $order->courier ? '#C8DEC0' : 'var(--line)' }};border-radius:10px;font-size:13px;margin-top:8px;">
                <span>
                    🛵 <strong>{{ __('Livreur assigné :') }}</strong>
                    <strong id="courier-name">{{ $order->courier?->name ?? __('En attente de sélection par le restaurant') }}</strong>
                    @if($order->courier?->phone)
                        · <a id="courier-phone-link" href="tel:{{ $order->courier->phone }}" style="color:var(--olive);font-weight:700" dir="ltr">📞 {{ $order->courier->phone }}</a>
                    @else
                        <a id="courier-phone-link" href="#" style="display:none;color:var(--olive);font-weight:700"></a>
                    @endif
                </span>
                <span class="mut" id="courier-ping" style="font-size:12px">{{ $order->courier ? __('Position mise à jour en direct') : __('Affectation en cours') }}</span>
            </div>
        </div>

        @if(in_array($order->status, ['CANCELLED', 'REJECTED', 'FAILED']))
            <div class="flash warn" role="alert" style="margin-top:12px">
                <strong>{{ __('Commande') }} {{ $order->statusLabel() }}.</strong>
                @if($order->rejection_reason || $order->cancellation_reason)
                    <div style="margin-top:4px">{{ __('Motif') }} : {{ $order->rejection_reason ?? $order->cancellation_reason }}</div>
                @endif
            </div>
        @endif

        @if($order->histories->isNotEmpty())
            <div style="margin-top:18px;border-top:1px dashed var(--line);padding-top:14px">
                <h3 style="margin:0 0 10px;font-size:15px">🕒 {{ __('Historique de ma commande') }}</h3>
                <div style="display:flex;flex-direction:column;gap:8px">
                    @foreach($order->histories as $hist)
                        <div style="display:flex;justify-content:space-between;gap:10px;padding:7px 10px;background:var(--bg2);border-radius:8px;font-size:12.5px">
                            <span>{{ $hist->description }}</span>
                            <span class="mut" style="white-space:nowrap">{{ $hist->created_at->format('d/m H:i') }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </x-card>

    <div class="stack">
        @if($order->delivery_code && !in_array($order->status, ['DELIVERED', 'CANCELLED', 'REJECTED']))
        <x-card>
            <h2>{{ __('Code de livraison') }}</h2>
            <div class="code text-grad" dir="ltr">{{ implode(' ', str_split($order->delivery_code)) }}</div>
            <p class="mut">{{ __('À donner au livreur à la remise de la commande.') }}</p>
        </x-card>
        @endif

        <x-card>
            <h2>{{ __('Détail de la commande') }}</h2>
            <div class="mut" style="font-size:12.5px;margin-bottom:8px">
                {{ __('Mode') }} : <b>{{ $order->fulfillmentLabel() }}</b> · {{ __('Paiement') }} : <b>{{ strtoupper($order->payment_method) }}</b> ({{ __($order->payment_status) }})
                @if($order->distance_km !== null) · 📍 {{ $order->distance_km }} {{ __('km') }} @endif
            </div>
            @foreach($order->items as $item)
                <div class="sum">
                    <span>
                        {{ $item->quantity }} × {{ $item->product_name }}
                        @if(!empty($item->options_json))
                            <small class="mut">({{ collect(is_string($item->options_json) ? json_decode($item->options_json, true) : $item->options_json)->pluck('name')->implode(', ') }})</small>
                        @endif
                    </span>
                    <span>{{ \App\Support\Money::tnd($item->line_total_millimes) }}</span>
                </div>
            @endforeach
            <div class="sum"><span>{{ __('Livraison') }} ({{ $order->zone->localized_name }})</span><span>{{ \App\Support\Money::tnd($order->delivery_fee_millimes) }}</span></div>
            @if(($order->discount_millimes ?? 0) > 0)
                <div class="sum" style="color:#2E7D32"><span>{{ __('Remise') }} ({{ $order->promo_code }})</span><span>− {{ \App\Support\Money::tnd($order->discount_millimes) }}</span></div>
            @endif
            <div class="sum t"><span>{{ __('Total') }} ({{ strtoupper($order->payment_method) }})</span><span>{{ \App\Support\Money::tnd($order->total_millimes) }}</span></div>

            @if($order->delivery_landmark)
            <p class="mut" style="margin-top:8px;font-size:13px">
                📍 {{ __('Adresse') }} : {{ $order->delivery_city }} · {{ $order->delivery_landmark }}
                @if($order->delivery_building) · {{ $order->delivery_building }}@endif
            </p>
            @endif
        </x-card>

        @if(Auth::check() && (int) $order->user_id === (int) Auth::id() && $order->status === 'DELIVERED')
            <x-card>
                <h2>⭐ {{ __('Évaluer votre expérience') }}</h2>
                @if($order->review)
                    <div class="al g" style="font-size:13.5px">
                        <div>
                            <div><b>{{ __('Restaurant') }} :</b> ★ {{ $order->review->store_rating }}/5 @if($order->review->courier_rating) · <b>{{ __('Livreur') }} :</b> ★ {{ $order->review->courier_rating }}/5 @endif</div>
                            @if($order->review->comment)<div style="margin-top:4px">« {{ $order->review->comment }} »</div>@endif
                        </div>
                    </div>
                @else
                    <form method="POST" action="{{ route('orders.review', $order) }}" enctype="multipart/form-data" class="stack" style="gap:10px">
                        @csrf
                        <label class="f">
                            {{ __('Note du restaurant') }} ({{ $order->store->name }}) *
                            <select name="store_rating" required>
                                <option value="5">★★★★★ (5/5 — {{ __('Excellent') }})</option>
                                <option value="4">★★★★☆ (4/5 — {{ __('Très bien') }})</option>
                                <option value="3">★★★☆☆ (3/5 — {{ __('Correct') }})</option>
                                <option value="2">★★☆☆☆ (2/5 — {{ __('Moyen') }})</option>
                                <option value="1">★☆☆☆☆ (1/5 — {{ __('Décevant') }})</option>
                            </select>
                        </label>
                        @if($order->courier_id)
                            <label class="f">
                                {{ __('Note du livreur') }} ({{ $order->courier?->name ?? __('Livreur') }})
                                <select name="courier_rating">
                                    <option value="5">★★★★★ (5/5 — {{ __('Rapide et aimable') }})</option>
                                    <option value="4">★★★★☆ (4/5 — {{ __('Très bien') }})</option>
                                    <option value="3">★★★☆☆ (3/5 — {{ __('Correct') }})</option>
                                    <option value="2">★★☆☆☆ (2/5 — {{ __('Moyen') }})</option>
                                    <option value="1">★☆☆☆☆ (1/5 — {{ __('Problème') }})</option>
                                </select>
                            </label>
                        @endif
                        <textarea name="comment" placeholder="{{ __('Partagez votre avis (goût, température, ponctualité...)') }}" rows="2"></textarea>
                        <label class="f" style="font-size:12.5px">{{ __('Photo (optionnel)') }} <input type="file" name="photo" accept="image/*"></label>
                        <button type="submit" class="btn olive sm block">{{ __('Envoyer mon avis') }} ⭐</button>
                    </form>
                @endif
            </x-card>
        @endif

        @if(Auth::check() && (int) $order->user_id === (int) Auth::id() && $order->canCustomerCancel())
            <x-card style="border-inline-start:4px solid #C41317">
                <h3 style="margin:0 0 8px;font-size:15px">{{ __('Annuler ma commande') }}</h3>
                <p class="mut" style="font-size:12.5px;margin:0 0 10px">
                    {{ __('L\'annulation est possible tant que la commande n\'a pas été récupérée par le livreur.') }}
                </p>
                <form method="POST" action="{{ route('orders.cancel', $order) }}" class="stack" style="gap:8px">
                    @csrf
                    <input type="text" name="reason" placeholder="{{ __('Motif d\'annulation (facultatif)') }}" maxlength="255">
                    <button class="btn red sm block" type="submit" onclick="return confirm(@js(__('Confirmer l’annulation de cette commande ?')))">
                        ✕ {{ __('Annuler la commande') }}
                    </button>
                </form>
            </x-card>
        @endif

        <form method="POST" action="{{ route('orders.reorder', $order) }}">
            @csrf
            <button type="submit" class="btn olive block glow">🔄 {{ __('Commander à nouveau') }}</button>
        </form>
        <x-btn variant="ghost" :href="route('help')">📩 {{ __('Signaler un problème / Réclamation') }}</x-btn>
        <x-btn variant="ghost" :href="'https://wa.me/' . config('cooked.whatsapp', '21620000000')">{{ __('Contacter le support WhatsApp') }}</x-btn>
        <x-btn variant="ghost" :href="route('store', $order->store_id)" class="glow">{{ __('Recommander chez :store', ['store' => $order->store->name]) }}</x-btn>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const sLat = {{ (float)($order->store->latitude ?? 36.6175) }};
    const sLng = {{ (float)($order->store->longitude ?? 10.4990) }};
    const cLat = {{ (float)($order->delivery_lat ?? 36.6191) }};
    const cLng = {{ (float)($order->delivery_lng ?? 10.5012) }};

    const map = L.map('customer-tracking-map', { scrollWheelZoom: false }).setView([cLat, cLng], 14);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© OpenStreetMap'
    }).addTo(map);

    const storeIcon = L.divIcon({
        className: 'tracking-icon',
        html: '<div style="font-size:28px;line-height:1;filter:drop-shadow(0 3px 5px rgba(0,0,0,0.3))">🍽️</div>',
        iconSize: [28, 28], iconAnchor: [14, 26]
    });

    const custIcon = L.divIcon({
        className: 'tracking-icon',
        html: '<div style="font-size:32px;line-height:1;filter:drop-shadow(0 3px 5px rgba(0,0,0,0.3))">🏠</div>',
        iconSize: [32, 32], iconAnchor: [16, 30]
    });

    const courierIcon = L.divIcon({
        className: 'tracking-icon',
        html: '<div style="font-size:32px;line-height:1;filter:drop-shadow(0 4px 6px rgba(196,19,23,0.5))">🛵</div>',
        iconSize: [32, 32], iconAnchor: [16, 28]
    });

    const mStore = L.marker([sLat, sLng], { icon: storeIcon }).addTo(map).bindPopup("<b>{{ addslashes($order->store->name) }}</b>");
    const mCust  = L.marker([cLat, cLng], { icon: custIcon }).addTo(map).bindPopup('<b>' + @js(__('Votre adresse de livraison')) + '</b>');
    let mCourier = null;
    let trackLine = null;

    // Tracé direct initial
    const boundsGroup = [mStore, mCust];

    // Ajuster vue
    map.fitBounds(L.featureGroup(boundsGroup).getBounds().pad(0.2));

    // Gestion des notifications client
    const btnCustNotif = document.getElementById('btn-cust-notif');
    if (btnCustNotif && "Notification" in window) {
        if (Notification.permission !== "granted") {
            btnCustNotif.style.display = 'inline-block';
            btnCustNotif.addEventListener('click', function () {
                FromDarnaNotifier.requestPermission(function (perm) {
                    if (perm === "granted") {
                        btnCustNotif.style.display = 'none';
                        FromDarnaNotifier.send(@js('✓ ' . __('Suivi activé !')), {
                            body: @js(__('Vous serez prévenu(e) à chaque étape de votre commande.')),
                            soundType: 'success'
                        });
                    }
                });
            });
        }
    }

    // Polling en temps réel pour suivre le livreur (Sync 3.5s)
    let currentStatus = "{{ $order->status }}";
    function pollTracking() {
        fetch("{{ route('orders.tracking.live', $order) }}")
            .then(res => res.json())
            .then(data => {
                if (data.status && data.status !== currentStatus) {
                    // Notifier le client du changement d'étape
                    if (data.status === 'ACCEPTED') {
                        FromDarnaNotifier.send(@js('👨‍🍳 ' . __('Commande acceptée !')), {
                            body: @js(__('Le restaurant a validé et prépare vos plats.')),
                            soundType: 'success'
                        });
                    } else if (data.status === 'READY') {
                        FromDarnaNotifier.send(@js('🍽️ ' . __('Vos plats sont prêts !')), {
                            body: @js(__('Votre commande est prête, le livreur la récupère.')),
                            soundType: 'default'
                        });
                    } else if (data.status === 'PICKED_UP') {
                        FromDarnaNotifier.send(@js('🛵 ' . __('Livreur en route !')), {
                            body: @js(__('Le livreur arrive avec votre repas à votre porte.')),
                            soundType: 'urgent',
                            vibrate: [300, 150, 300]
                        });
                    } else if (data.status === 'DELIVERED') {
                        FromDarnaNotifier.send(@js('✅ ' . __('Commande livrée !')), {
                            body: @js(__('Bon appétit de la part de toute l\'équipe FromDarna !')),
                            soundType: 'success'
                        });
                    }

                    // Recharger pour actualiser les étapes et la carte
                    setTimeout(() => window.location.reload(), 1200);
                    return;
                }

                if (data.status_label) {
                    const badge = document.getElementById('order-status-badge');
                    if (badge) badge.textContent = data.status_label;
                }

                if (data.courier) {
                    const infoBar = document.getElementById('courier-info-bar');
                    const phoneLink = document.getElementById('courier-phone-link');
                    document.getElementById('courier-live-pill').style.display = 'inline-block';
                    infoBar.style.display = 'flex';
                    infoBar.style.background = '#F3F8F1';
                    infoBar.style.borderColor = '#C8DEC0';
                    document.getElementById('courier-name').textContent = data.courier.name;
                    if (phoneLink && data.courier.phone) {
                        phoneLink.href = 'tel:' + data.courier.phone;
                        phoneLink.textContent = ' · 📞 ' + data.courier.phone;
                        phoneLink.style.display = 'inline';
                    }
                    document.getElementById('courier-ping').textContent = @js(__('Signal') . ' : ') + data.courier.last_ping;

                    if (data.courier.lat && data.courier.lng) {
                        const courierLat = data.courier.lat;
                        const courierLng = data.courier.lng;

                        if (!mCourier) {
                            mCourier = L.marker([courierLat, courierLng], { icon: courierIcon })
                                .addTo(map)
                                .bindPopup(`<b>🛵 ${data.courier.name}</b><br>` + @js(__('Livreur FromDarna')));
                        } else {
                            mCourier.setLatLng([courierLat, courierLng]);
                        }

                        // Mettre à jour le tracé pointillé
                        if (trackLine) map.removeLayer(trackLine);
                        trackLine = L.polyline([[courierLat, courierLng], [cLat, cLng]], {
                            color: '#C41317',
                            weight: 4,
                            dashArray: '8, 8',
                            opacity: 0.8
                        }).addTo(map);
                    }
                }
            })
            .catch(err => console.log("Polling suivi", err));
    }

    pollTracking();
    setInterval(pollTracking, 3500);
});
</script>
@endsection
