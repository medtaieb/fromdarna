@extends('layouts.portal')
@section('role', 'partner')
@section('title', 'Livreurs Partenaires · ' . ($store->name ?? 'Restaurant'))

@section('content')
<x-title :title="'Livreurs & Courses · ' . ($store->name ?? 'Mon Restaurant')" sub="Suivi en direct des coursiers assignés à vos commandes et contacts utiles">
    <x-slot name="actions">
        <x-btn variant="ghost" size="sm" :href="route('partner.dashboard')">← Tableau de bord cuisine</x-btn>
    </x-slot>
</x-title>

@if (session('success'))
    <div class="al g mb">
        <span>✓ {{ session('success') }}</span>
    </div>
@endif

@if (session('info'))
    <div class="al mb">
        <span>ℹ️ {{ session('info') }}</span>
    </div>
@endif

{{-- ── 1. COURSES EN DIRECT AVEC LIVREURS ASSIGNÉS ── --}}
<x-card style="border-left: 4px solid var(--accent, #98551C);">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
        <div>
            <h2 style="margin:0;color:var(--accent);">🛵 Coursiers en mission pour vos commandes ({{ $activeOrders->count() }})</h2>
            <p class="mut" style="margin:4px 0 0 0;font-size:0.85rem;">
                Suivez l'arrivée du livreur pour le retrait et la livraison au client en temps réel.
            </p>
        </div>
    </div>

    @if($activeOrders->isNotEmpty())
        <x-table :headers="['Commande', 'Livreur assigné', 'Contact livreur', 'Statut course', 'Client destinataire', 'Articles']">
            @foreach($activeOrders as $ord)
                @php
                    $courier = $ord->courier;
                    $loc = $courier?->courierLocation;
                    $statusBadge = match($ord->status) {
                        'ACCEPTED'  => ['o', 'En préparation (Livreur en route)'],
                        'READY'     => ['g', 'Prête (En attente retrait)'],
                        'PICKED_UP' => ['x', 'Commande récupérée (En livraison)'],
                        default     => ['mut', $ord->status],
                    };
                @endphp
                <tr>
                    <td>
                        <strong style="font-size:1.05rem;">#{{ $ord->ref }}</strong>
                        <div class="mut" style="font-size:0.8rem;">{{ \App\Support\Money::tnd($ord->total_millimes) }}</div>
                    </td>
                    <td>
                        @if($courier)
                            <b>{{ $courier->name }}</b>
                            @if($loc && $loc->is_online)
                                <div style="color:var(--olive);font-size:0.75rem;">🟢 En ligne ({{ $loc->battery ?? 80 }}% 🔋)</div>
                            @endif
                        @else
                            <span class="mut">En cours d'affectation par l'Ops</span>
                        @endif
                    </td>
                    <td>
                        @if($courier && $courier->phone)
                            <a href="tel:{{ $courier->phone }}" class="btn sm ghost" style="padding:4px 8px;font-size:0.8rem;">
                                📞 {{ $courier->phone }}
                            </a>
                        @else
                            <span class="mut">—</span>
                        @endif
                    </td>
                    <td>
                        <x-badge :type="$statusBadge[0]">{{ $statusBadge[1] }}</x-badge>
                    </td>
                    <td>
                        <b>{{ $ord->delivery_name ?? $ord->user?->name ?? 'Client' }}</b>
                        <div class="mut" style="font-size:0.8rem;">📞 {{ $ord->delivery_phone }}</div>
                    </td>
                    <td class="mut" style="font-size:0.85rem;">
                        {{ $ord->items->sum('quantity') }} article(s)
                    </td>
                </tr>
            @endforeach
        </x-table>
    @else
        <div style="padding:24px;background:#FAF8F5;border-radius:10px;text-align:center;">
            <p style="margin:0 0 4px 0;font-weight:700;color:var(--tx);">Aucune course active en cours de livraison</p>
            <p class="mut" style="margin:0;font-size:0.85rem;">
                Dès qu'une nouvelle commande est acceptée et confiée à un livreur, ses coordonnées s'afficheront ici.
            </p>
        </div>
    @endif
</x-card>

{{-- ── 2. FLOTTE DES LIVREURS DISPONIBLES DANS VOTRE ZONE ── --}}
<x-card>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
        <div>
            <h2 style="margin:0;">👥 Livreurs actifs sur le réseau ({{ $zoneCouriers->count() }})</h2>
            <p class="mut" style="margin:4px 0 0 0;font-size:0.85rem;">
                Liste des coursiers partenaires FromDarna disponibles pour récupérer et livrer vos commandes.
            </p>
        </div>
    </div>

    @if($zoneCouriers->isNotEmpty())
        <x-table :headers="['Livreur', 'Téléphone direct', 'Disponibilité', 'Dernier contact']">
            @foreach($zoneCouriers as $cr)
                @php $loc = $cr->courierLocation; @endphp
                <tr>
                    <td>
                        <b>{{ $cr->name }}</b>
                    </td>
                    <td>
                        @if($cr->phone)
                            <a href="tel:{{ $cr->phone }}" style="font-weight:700;color:var(--olive);">
                                📞 {{ $cr->phone }}
                            </a>
                        @else
                            <span class="mut">—</span>
                        @endif
                    </td>
                    <td>
                        @if($loc && $loc->is_online)
                            <span class="bd g" style="font-size:0.8rem;">🟢 En ligne</span>
                        @else
                            <span class="bd x" style="font-size:0.8rem;">⚪ En attente</span>
                        @endif
                    </td>
                    <td class="mut" style="font-size:0.8rem;">
                        {{ $loc?->last_ping_at?->diffForHumans() ?? 'Récemment' }}
                    </td>
                </tr>
            @endforeach
        </x-table>
    @else
        <p class="mut" style="padding:16px;text-align:center;">Aucun livreur actuellement enregistré sur ce secteur.</p>
    @endif
</x-card>

{{-- ── 3. HISTORIQUE DES LIVRAISONS D'AUJOURD'HUI ── --}}
@if($todayDelivered->isNotEmpty())
    <x-card>
        <h2>✅ Commandes livrées avec succès aujourd'hui ({{ $todayDelivered->count() }})</h2>
        <x-table :headers="['Commande', 'Livreur qui a livré', 'Heure de livraison', 'Total', 'Client']">
            @foreach($todayDelivered as $delOrd)
                <tr>
                    <td><b>#{{ $delOrd->ref }}</b></td>
                    <td>
                        <b>{{ $delOrd->courier?->name ?? 'Livreur FromDarna' }}</b>
                        @if($delOrd->courier?->phone)
                            <span class="mut" style="font-size:0.8rem;">(📞 {{ $delOrd->courier->phone }})</span>
                        @endif
                    </td>
                    <td class="mut">{{ $delOrd->delivered_at?->format('H:i') ?? $delOrd->updated_at->format('H:i') }}</td>
                    <td><strong style="color:var(--olive);">{{ \App\Support\Money::tnd($delOrd->total_millimes) }}</strong></td>
                    <td>{{ $delOrd->delivery_name ?? $delOrd->user?->name ?? 'Client' }}</td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endif
@endsection
