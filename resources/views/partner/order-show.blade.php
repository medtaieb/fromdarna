@extends('layouts.portal')
@section('role', 'partner')
@section('title', 'Ticket Commande #' . $order->ref)

@section('content')
<x-title :title="'Commande #' . $order->ref" :sub="($order->user->name ?? 'Client') . ' · passée le ' . $order->created_at->format('d/m/Y à H:i')">
    <x-slot name="actions">
        <x-badge :type="$order->statusBadgeType()">{{ $order->statusLabel() }}</x-badge>
        <x-btn variant="ghost" size="sm" :href="route('partner.orders')">← Toutes les commandes</x-btn>
    </x-slot>
</x-title>

@if(session('success'))<div class="flash ok" role="alert">{{ session('success') }}</div>@endif
@if(session('info'))<div class="flash info" role="alert">{{ session('info') }}</div>@endif
@if(session('warning'))<div class="flash warn" role="alert">{{ session('warning') }}</div>@endif

<div class="cols">
    <div class="stack">
        <x-card>
            <h2>📋 Contenu du ticket de cuisine</h2>
            <div style="margin:12px 0;display:flex;flex-direction:column;gap:8px">
                @foreach($order->items as $it)
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--line)">
                        <div>
                            <strong style="font-size:16px">{{ $it->quantity }} × {{ $it->product_name }}</strong>
                            @if($it->product && $it->product->description)
                                <div class="mut" style="font-size:12px">{{ $it->product->description }}</div>
                            @endif
                        </div>
                        <strong style="font-size:15px">{{ \App\Support\Money::tnd($it->line_total_millimes) }}</strong>
                    </div>
                @endforeach
            </div>

            <div class="sum t" style="margin-top:10px">
                <span>Total plats restaurant</span>
                <span>{{ \App\Support\Money::tnd($order->subtotal_millimes) }}</span>
            </div>

            @if($order->customer_note)
                <div class="al" style="margin-top:14px;padding:10px 14px;font-size:13.5px">
                    📝 <strong>Remarque du client :</strong> « {{ $order->customer_note }} »
                </div>
            @endif

            @if($order->rejection_reason)
                <div class="flash warn" style="margin-top:14px" role="alert">
                    ❌ <strong>Commande refusée :</strong> {{ $order->rejection_reason }}
                </div>
            @endif
        </x-card>

        <x-card>
            <h2>Cycle de préparation</h2>
            @php
                $statusList = ['PLACED', 'ACCEPTED', 'READY', 'PICKED_UP', 'DELIVERED'];
                $currentIdx = array_search($order->status, $statusList);
                if ($currentIdx === false) $currentIdx = 0;
            @endphp
            <x-timeline :current="$currentIdx" :steps="[
                ['Reçue', $order->created_at->format('H:i')],
                ['En préparation', $order->accepted_at ? $order->accepted_at->format('H:i') : 'À accepter'],
                ['Prête au comptoir', $order->ready_at ? 'Prévue à ' . $order->ready_at->format('H:i') : 'En attente'],
                ['Récupérée par le coursier', $order->picked_up_at ? $order->picked_up_at->format('H:i') : 'En attente'],
                ['Livrée au client', $order->delivered_at ? $order->delivered_at->format('H:i') : 'En attente'],
            ]" />
        </x-card>

        @if($order->histories->isNotEmpty())
            <x-card>
                <h2>🕒 Historique & Traçabilité</h2>
                <div style="display:flex;flex-direction:column;gap:8px;margin-top:10px">
                    @foreach($order->histories as $hist)
                        <div style="display:flex;justify-content:space-between;gap:10px;padding:8px 10px;background:var(--bg2);border-radius:8px;font-size:12.5px">
                            <div>
                                <div>{{ $hist->description }}</div>
                                @if($hist->actor || $hist->courier)
                                    <div class="mut" style="font-size:11.5px;margin-top:2px">
                                        @if($hist->actor)Par : {{ $hist->actor->name }} ({{ $hist->actor_role }})@endif
                                        @if($hist->courier) · Livreur : {{ $hist->courier->name }}@endif
                                    </div>
                                @endif
                            </div>
                            <span class="mut" style="white-space:nowrap">{{ $hist->created_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endforeach
                </div>
            </x-card>
        @endif
    </div>

    <div class="stack">
        {{-- ── Formulaires d'actions de cuisine ── --}}
        <x-card>
            <h2>Actions cuisine</h2>

            @if($order->status === 'PLACED')
                <div class="al" style="margin-bottom:12px">
                    <span>🚨 <strong>Nouvelle commande :</strong> Confirmez la commande et préparez les plats.</span>
                </div>

                {{-- Formulaire d'acceptation --}}
                <form method="POST" action="{{ route('partner.orders.accept', $order) }}" class="stack" style="margin-bottom:18px">
                    @csrf
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                        <label class="f">
                            Délai estimé
                            <select name="prep_minutes">
                                <option value="10">10 minutes</option>
                                <option value="15" selected>15 minutes</option>
                                <option value="20">20 minutes</option>
                                <option value="30">30 minutes</option>
                                <option value="45">45 minutes</option>
                            </select>
                        </label>
                        <label class="f">
                            Livreur (facultatif)
                            <select name="courier_id">
                                <option value="">-- Choisir plus tard --</option>
                                @include('partner.partials.courier-options', ['couriers' => $activeCouriers, 'storeZoneId' => $store->zone_id])
                            </select>
                        </label>
                    </div>
                    <button class="btn olive block" type="submit" style="padding:12px;font-weight:700">
                        ✓ Confirmer la commande
                    </button>
                </form>

                <hr style="border:none;border-top:1px solid var(--line);margin:16px 0">

                {{-- Formulaire de refus --}}
                <form method="POST" action="{{ route('partner.orders.reject', $order) }}" class="stack">
                    @csrf
                    <label class="f">
                        Motif en cas de refus
                        <select name="reason">
                            <option value="Produit en rupture de stock">Produit en rupture de stock</option>
                            <option value="Cuisine surchargée">Cuisine surchargée</option>
                            <option value="Fermeture exceptionnelle">Fermeture exceptionnelle</option>
                            <option value="Autre motif opérationnel">Autre motif opérationnel</option>
                        </select>
                    </label>
                    <button class="btn red block" type="submit" onclick="return confirm('Êtes-vous sûr de vouloir refuser cette commande ?')">
                        Refuser la commande
                    </button>
                </form>

            @elseif($order->status === 'ACCEPTED')
                <div style="margin-bottom:14px">
                    <span class="bd o pulse" style="font-size:14px;padding:6px 14px">
                        🍳 En préparation (prévue à {{ $order->ready_at ? $order->ready_at->format('H:i') : '' }})
                    </span>
                </div>

                {{-- Expédier avec le livreur choisi --}}
                <form method="POST" action="{{ route('partner.orders.dispatch', $order) }}" class="stack" style="background:#F9F8F5;padding:12px;border-radius:10px;border:1px solid var(--line);">
                    @csrf
                    <label class="f">
                        <strong>Livreur qui prend en charge la livraison :</strong>
                        <select name="courier_id" required style="padding:8px 10px;font-size:13.5px;font-weight:600">
                            <option value="">-- Choisir le livreur disponible --</option>
                            @include('partner.partials.courier-options', ['couriers' => $activeCouriers, 'selectedId' => $order->courier_id, 'storeZoneId' => $store->zone_id])
                        </select>
                    </label>
                    <button class="btn olive block" type="submit" style="padding:12px;font-weight:700">
                        🛵 Remettre au livreur & Sortir pour livraison ➔
                    </button>
                </form>

                <form method="POST" action="{{ route('partner.orders.ready', $order) }}" style="margin-top:10px">
                    @csrf
                    <button class="btn ghost block" type="submit">
                        🔔 Marquer comme prête au comptoir (sans expédier)
                    </button>
                </form>

            @elseif($order->status === 'READY')
                <div class="al g" style="margin-bottom:12px">
                    <span>✅ <strong>Plats prêts au comptoir.</strong> Remettez la commande au livreur pour qu'il parte vers le client.</span>
                </div>

                <form method="POST" action="{{ route('partner.orders.dispatch', $order) }}" class="stack" style="background:#F9F8F5;padding:12px;border-radius:10px;border:1px solid var(--line);">
                    @csrf
                    <label class="f">
                        <strong>Livreur qui prend en charge la livraison :</strong>
                        <select name="courier_id" required style="padding:8px 10px;font-size:13.5px;font-weight:600">
                            <option value="">-- Choisir le livreur disponible --</option>
                            @include('partner.partials.courier-options', ['couriers' => $activeCouriers, 'selectedId' => $order->courier_id, 'storeZoneId' => $store->zone_id])
                        </select>
                    </label>
                    <button class="btn olive block" type="submit" style="padding:12px;font-weight:700">
                        🛵 Remettre au livreur & Sortir pour livraison ➔
                    </button>
                </form>

            @elseif($order->status === 'PICKED_UP')
                <div class="al g" style="margin-bottom:12px">
                    <span>🛵 <strong>Commande remise au livreur :</strong> {{ $order->courier->name ?? 'le livreur' }} ({{ $order->courier?->phone }}). En route vers le client.</span>
                </div>

                <form method="POST" action="{{ route('partner.orders.deliver', $order) }}" style="margin-top:10px">
                    @csrf
                    <button class="btn olive block" type="submit" style="padding:10px;font-weight:700">
                        ✓ Confirmer commande livrée au client
                    </button>
                </form>

            @elseif($order->status === 'DELIVERED')
                <div class="al g" style="margin-bottom:12px">
                    <span>🎉 <strong>Commande livrée avec succès !</strong> Encaissement cash validé.</span>
                </div>

            @else
                <p class="mut">Statut : {{ $order->statusLabel() }}</p>
            @endif
        </x-card>

        {{-- ── Informations Livreur Assigné ── --}}
        @if($order->courier)
            <x-card style="border-left: 4px solid var(--accent, #98551C);">
                <h2 style="color:var(--accent);margin-top:0;">🛵 Livreur assigné à la course</h2>
                <div style="font-size:13.5px;display:flex;flex-direction:column;gap:6px">
                    <div><strong>Nom :</strong> {{ $order->courier->name }}</div>
                    @if($order->courier->phone)
                        <div><strong>Téléphone direct :</strong> <a href="tel:{{ $order->courier->phone }}" class="btn sm olive" style="display:inline-block;padding:3px 10px;margin-top:2px;">📞 Appeler {{ $order->courier->phone }}</a></div>
                    @endif
                    <div><strong>Statut coursier :</strong> <x-badge :type="$order->statusBadgeType()">{{ $order->statusLabel() }}</x-badge></div>
                </div>
            </x-card>
        @endif

        {{-- ── Informations Client ── --}}
        <x-card>
            <h2>Informations de livraison</h2>
            <div style="font-size:13.5px;display:flex;flex-direction:column;gap:6px">
                <div><strong>Client :</strong> {{ $order->user->name ?? 'Client' }}</div>
                @if($order->delivery_phone)
                    <div><strong>Téléphone :</strong> <a href="tel:{{ $order->delivery_phone }}">{{ $order->delivery_phone }}</a></div>
                @endif
                <div><strong>Zone :</strong> {{ $order->delivery_city }}</div>
                @if($order->delivery_landmark)
                    <div><strong>Repère :</strong> {{ $order->delivery_landmark }}</div>
                @endif
            </div>
        </x-card>
    </div>
</div>
@endsection
