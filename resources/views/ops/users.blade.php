@extends('layouts.portal')
@section('role', 'ops')
@section('title', 'Gestion des Utilisateurs')

@section('content')
<x-title title="Utilisateurs & Rôles" sub="Annuaire des comptes réels et gestion des accès aux espaces métiers" />

<x-card>
    <form method="GET" action="{{ route('ops.users') }}" class="row" style="flex-wrap:wrap;gap:12px;align-items:center;">
        <input 
            type="search" 
            name="q" 
            value="{{ request('q') }}" 
            placeholder="Nom, téléphone, email..." 
            aria-label="Recherche utilisateur" 
            style="flex:2;min-width:220px"
        >

        <select name="role" aria-label="Rôle" style="flex:1;min-width:160px">
            <option value="">Tous les rôles</option>
            <option value="customer" {{ request('role') === 'customer' ? 'selected' : '' }}>Client</option>
            <option value="courier" {{ request('role') === 'courier' ? 'selected' : '' }}>Livreur</option>
            <option value="partner_owner" {{ request('role') === 'partner_owner' ? 'selected' : '' }}>Partenaire (Gérant)</option>
            <option value="partner_staff" {{ request('role') === 'partner_staff' ? 'selected' : '' }}>Partenaire (Staff)</option>
            <option value="ops" {{ request('role') === 'ops' ? 'selected' : '' }}>Ops / Dispatch</option>
            <option value="admin" {{ request('role') === 'admin' ? 'selected' : '' }}>Administrateur</option>
            <option value="finance" {{ request('role') === 'finance' ? 'selected' : '' }}>Finance</option>
        </select>

        <button class="btn" type="submit">Filtrer</button>
        @if(request()->hasAny(['q', 'role']))
            <a class="btn ghost" href="{{ route('ops.users') }}">Réinitialiser</a>
        @endif
    </form>
</x-card>

@if(session('success'))
    <div class="al g mb">
        <span>✓ {{ session('success') }}</span>
    </div>
@endif

@if(session('error'))
    <div class="al r mb">
        <span>✕ {{ session('error') }}</span>
    </div>
@endif

<x-card>
    @if($users->isNotEmpty())
        <x-table :headers="['Nom & Contact', 'Email', 'Rôle actuel', 'Modifier le rôle', 'Activité', 'Inscrit le', 'Action']">
            @foreach ($users as $user)
                @php
                    $roleBadges = [
                        'admin'         => ['r', 'Administrateur'],
                        'ops'           => ['o', 'Ops / Dispatch'],
                        'finance'       => ['o', 'Finance'],
                        'partner_owner' => ['g', 'Partenaire (Gérant)'],
                        'partner_staff' => ['g', 'Partenaire (Staff)'],
                        'courier'       => ['x', 'Livreur'],
                        'customer'      => ['g', 'Client'],
                    ];
                    $b = $roleBadges[$user->role] ?? ['x', $user->role];
                @endphp
                <tr>
                    <td>
                        <b>{{ $user->name }}</b>
                        <div class="mut" style="font-size:0.8rem;">📞 {{ $user->phone }}</div>
                    </td>
                    <td class="mut">{{ $user->email ?? '—' }}</td>
                    <td>
                        <x-badge :type="$b[0]">{{ $b[1] }}</x-badge>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('ops.users.role', $user->id) }}" style="display:flex;gap:6px;align-items:center;">
                            @csrf
                            <select name="role" style="padding:4px 8px;font-size:0.8rem;border-radius:6px;min-width:140px;">
                                <option value="customer" {{ $user->role === 'customer' ? 'selected' : '' }}>Client</option>
                                <option value="courier" {{ $user->role === 'courier' ? 'selected' : '' }}>Livreur</option>
                                <option value="partner_owner" {{ $user->role === 'partner_owner' ? 'selected' : '' }}>Partenaire (Gérant)</option>
                                <option value="partner_staff" {{ $user->role === 'partner_staff' ? 'selected' : '' }}>Partenaire (Staff)</option>
                                <option value="ops" {{ $user->role === 'ops' ? 'selected' : '' }}>Ops / Dispatch</option>
                                <option value="admin" {{ $user->role === 'admin' ? 'selected' : '' }}>Admin</option>
                                <option value="finance" {{ $user->role === 'finance' ? 'selected' : '' }}>Finance</option>
                            </select>
                            <button type="submit" class="btn sm ghost" style="padding:4px 8px;font-size:0.75rem;">Appliquer</button>
                        </form>
                    </td>
                    <td>
                        @if($user->role === 'courier')
                            <span>🚴 {{ $user->assigned_orders_count }} course(s)</span>
                        @elseif($user->role === 'customer')
                            <span>🛍️ {{ $user->orders_count }} commande(s)</span>
                        @else
                            <span class="mut">—</span>
                        @endif
                    </td>
                    <td class="mut">{{ $user->created_at ? $user->created_at->format('d/m/Y H:i') : '—' }}</td>
                    <td>
                        @if(auth()->id() !== $user->id)
                            <form method="POST" action="{{ route('ops.users.destroy', $user->id) }}" onsubmit="return confirm('Supprimer définitivement le compte de {{ addslashes($user->name) }} ?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn ghost sm" style="color:#C41317;padding:4px 8px;font-size:0.75rem;" title="Supprimer cet utilisateur">
                                    🗑️ Supprimer
                                </button>
                            </form>
                        @else
                            <span class="bd g" style="font-size:0.75rem;">Vous (Connecté)</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-table>

        <div style="margin-top:20px;">
            {{ $users->links() }}
        </div>
    @else
        <div style="padding:32px 16px;text-align:center;">
            <div style="font-size:2rem;margin-bottom:8px;">👥</div>
            <p style="margin:0 0 6px 0;font-weight:700;font-size:1rem;color:var(--tx);">Aucun compte utilisateur enregistré</p>
            <p class="mut" style="margin:0;font-size:0.85rem;">
                La table est propre. Les vrais utilisateurs apparaîtront ici au fur et à mesure : les clients s'inscriront par SMS, les livreurs postuleront via le formulaire de recrutement, et les partenaires seront ajoutés par l'administrateur.
            </p>
        </div>
    @endif
</x-card>
@endsection
