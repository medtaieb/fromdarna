@extends('layouts.portal')
@section('role', 'ops')
@section('title', 'Restaurants Partenaires')

@section('content')
<x-title title="Restaurants partenaires" sub="Gestion du catalogue, des commissions, des menus et des statuts">
    <x-slot name="actions">
        <x-btn :href="route('ops.stores.create')" class="glow">➕ Ajouter un restaurant</x-btn>
        <x-btn :href="route('feed')" variant="ghost">Voir le catalogue client ↗</x-btn>
    </x-slot>
</x-title>

@if(session('success'))
    <div class="al g mb">
        <span>✓ {{ session('success') }}</span>
    </div>
@endif

<x-card>
    <div class="row" style="justify-content:space-between;align-items:center;margin-bottom:12px;">
        <h2 style="margin:0;">Établissements partenaires ({{ $stores->count() }})</h2>
    </div>

    @if($stores->isEmpty())
        <div style="text-align:center;padding:48px 20px;">
            <span style="font-size:3rem;">🏪</span>
            <h3 style="margin:12px 0 6px;">Aucun restaurant enregistré dans le système</h3>
            <p class="mut" style="max-width:480px;margin:0 auto 20px;line-height:1.5;">
                Le catalogue est actuellement vide. Vous pouvez ajouter un premier restaurant partenaire et composer son menu pour ouvrir la plateforme.
            </p>
            <x-btn :href="route('ops.stores.create')" class="glow">➕ Ajouter un restaurant</x-btn>
        </div>
    @else
        <x-table :headers="['Restaurant & Zone', 'Spécialité', 'Commission', 'Délai prép.', 'Menu', 'Statut', 'Actions']">
            @foreach ($stores as $s)
                <tr>
                    <td>
                        <b>{{ $s->name }}</b>
                        <div class="mut" style="font-size:0.8rem;">📍 {{ $s->zone?->name ?? 'Grombalia' }} · {{ $s->address }}</div>
                    </td>
                    <td>
                        <b>{{ $s->kind }}</b>
                    </td>
                    <td>
                        <strong style="color:var(--olive);">{{ ($s->commission_bps ?? 1200) / 100 }} %</strong>
                    </td>
                    <td>
                        ⏱️ ≈ {{ $s->avg_prep_minutes }} min
                    </td>
                    <td>
                        <span class="bd g">{{ $s->products->count() }} plat(s)</span>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('ops.stores.toggle', $s->id) }}" style="display:inline;">
                            @csrf
                            <button type="submit" class="btn sm {{ $s->is_open ? 'olive' : 'ghost' }}" style="padding:4px 8px;font-size:0.8rem;">
                                {{ $s->is_open ? '● Actif (Ouvert)' : '○ Inactif (Fermé)' }}
                            </button>
                        </form>
                    </td>
                    <td style="white-space:nowrap;">
                        <div style="display:flex;gap:6px;align-items:center;">
                            <x-btn variant="ghost" size="sm" :href="route('partner.dashboard', ['store_id' => $s->id])" title="Ouvrir le dashboard cuisine de ce restaurant">👀 Dashboard</x-btn>
                            <x-btn variant="ghost" size="sm" :href="route('ops.stores.edit', $s->id)">Modifier & Menu</x-btn>
                            
                            <form method="POST" action="{{ route('ops.stores.destroy', $s->id) }}" style="display:inline;">
                                @csrf
                                @method('DELETE')
                                <button 
                                    type="submit" 
                                    class="btn sm red" 
                                    style="padding:4px 8px;font-size:0.8rem;" 
                                    onclick="return confirm('Êtes-vous sûr de vouloir supprimer définitivement le restaurant « {{ addslashes($s->name) }} » et tout son menu ?');"
                                >
                                    ✕
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif
</x-card>
@endsection
