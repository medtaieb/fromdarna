@extends('layouts.portal')
@section('role', 'ops')
@section('title', 'Zones et Tarifs')

@section('content')
<x-title title="Zones de livraison & Grille tarifaire" sub="Périmètres opérationnels couverts dans le Cap Bon">
    <x-slot name="actions">
        <x-btn :href="route('feed')" variant="ghost">Filtrer par zone ↗</x-btn>
    </x-slot>
</x-title>

@if(session('success'))
    <div class="al g mb">
        <span>✓ {{ session('success') }}</span>
    </div>
@endif

<x-card>
    <x-table :headers="['Zone', 'Nom Arabe', 'Tarif livraison', 'Délai moyen', 'Restaurants', 'Statut', 'Actions']">
        @foreach ($zones as $zone)
            <tr>
                <td>
                    <b>{{ $zone->name }}</b>
                    <div class="mut" style="font-size:0.8rem;">slug: {{ $zone->slug }}</div>
                </td>
                <td style="font-family:sans-serif;font-size:1.1rem;direction:rtl;text-align:right;">
                    {{ $zone->ar_name }}
                </td>
                <td>
                    <form method="POST" action="{{ route('ops.zones.update', $zone->id) }}" style="display:flex;gap:6px;align-items:center;">
                        @csrf
                        <input 
                            type="number" 
                            name="delivery_fee_tnd" 
                            step="0.5" 
                            value="{{ $zone->delivery_fee_millimes / 1000 }}" 
                            style="width:75px;padding:3px 6px;font-size:0.85rem;"
                            title="Frais en TND"
                            required
                        >
                        <span class="mut" style="font-size:0.8rem;">TND</span>
                </td>
                <td>
                        <input 
                            type="number" 
                            name="estimated_delivery_minutes" 
                            value="{{ $zone->estimated_delivery_minutes }}" 
                            style="width:55px;padding:3px 6px;font-size:0.85rem;"
                            title="Délai moyen estimé en minutes"
                            required
                        >
                        <span class="mut" style="font-size:0.8rem;">min</span>
                        <button type="submit" class="btn ghost sm" style="padding:2px 6px;font-size:0.75rem;margin-left:4px;" title="Enregistrer les nouveaux tarifs">💾</button>
                    </form>
                </td>
                <td>
                    <span class="bd g">{{ $zone->stores_count }} restaurant(s)</span>
                </td>
                <td>
                    <x-badge :type="$zone->is_active ? 'g' : 'r'">
                        {{ $zone->is_active ? 'Active' : 'Suspendue' }}
                    </x-badge>
                </td>
                <td>
                    <form method="POST" action="{{ route('ops.zones.toggle', $zone->id) }}">
                        @csrf
                        <button type="submit" class="btn sm {{ $zone->is_active ? 'red' : 'olive' }}" style="padding:4px 8px;font-size:0.8rem;">
                            {{ $zone->is_active ? 'Suspendre zone' : 'Activer zone' }}
                        </button>
                    </form>
                </td>
            </tr>
        @endforeach
    </x-table>
</x-card>

<div class="grid g2" style="margin-top:20px;">
    <x-card>
        <h2>Paramètres globaux de la plateforme</h2>
        <x-table :headers="['Paramètre standard', 'Valeur en vigueur']" :rows="[
            ['Plafond max de cash par livreur', '150,000 TND (150 000 millimes)'],
            ['Rémunération livreur par course', '2,500 TND'],
            ['Taux de commission standard partenaire', '12 %'],
            ['Fréquence synchronisation GPS', 'Toutes les 4 secondes'],
            ['Délai alerte réponse restaurant', '60 secondes'],
        ]" />
    </x-card>

    <x-card>
        <h2>Couverture territoriale</h2>
        <p class="mut">Le service dessert activement le Cap Bon :</p>
        <ul style="line-height:1.8;padding-left:20px;">
            <li><b>Grombalia (Zone pilote) :</b> Centre-ville, Cité Najeh, Cité El Bassatine, Turki.</li>
            <li><b>Soliman :</b> Centre, Soliman Plage, Cité El Wifak.</li>
            <li><b>Béni Khalled :</b> Avenue Habib Bourguiba, Zaouiet Djedidi.</li>
            <li><b>Bou Argoub :</b> Gare, Cité El Amel, Khanguet.</li>
        </ul>
    </x-card>
</div>
@endsection
