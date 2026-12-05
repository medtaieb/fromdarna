@extends('layouts.portal')
@section('role', 'ops')
@section('title', 'Flotte des livreurs & Candidatures')

@section('content')
<x-title title="Flotte des livreurs & Recrutement" sub="Validation des candidatures de livreurs, positions GPS et gestion du cash">
    <x-slot name="actions">
        <x-btn :href="route('ops.couriers.create')" class="glow">➕ Ajouter un livreur</x-btn>
        <x-btn :href="route('ops.dispatch')" variant="ghost">🗺️ Dispatch temps réel</x-btn>
    </x-slot>
</x-title>

@if(session('success'))
    <div class="al g mb">
        <span>✓ {{ session('success') }}</span>
    </div>
@endif

@if(session('info'))
    <div class="al mb">
        <span>ℹ️ {{ session('info') }}</span>
    </div>
@endif

@if ($errors->any())
    <div class="al r mb">
        <ul style="margin:0;padding-left:16px;">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- Section 0 : Formulaire d'ajout direct d'un livreur par l'Admin --}}
<details class="mb" style="background:#fff;border:1.5px solid var(--line);border-radius:12px;padding:16px;">
    <summary style="font-weight:700;font-size:1.05rem;color:var(--olive);cursor:pointer;display:flex;align-items:center;justify-content:space-between;">
        <span>➕ Ajouter directement un nouveau livreur au réseau</span>
        <span class="bd g" style="font-size:0.8rem;">Création immédiate</span>
    </summary>
    <form method="POST" action="{{ route('ops.couriers.store') }}" style="margin-top:16px;padding-top:14px;border-top:1px dashed var(--line);">
        @csrf
        <div class="grid g2" style="margin-bottom:12px;">
            <x-field label="Nom et Prénom du livreur *" name="name" :value="old('name')" placeholder="Ex: Anis Ben Salem" required />
            <x-field label="Téléphone mobile *" name="phone" :value="old('phone')" placeholder="Ex: 98123456" required />
        </div>

        <div class="grid g2" style="margin-bottom:12px;">
            <x-field label="Email de connexion *" name="email" type="email" :value="old('email')" placeholder="livreur@fromdarna.tn" required />
            <x-field label="Mot de passe initial *" name="password" type="text" :value="old('password', 'livreur123')" helper="Défaut: livreur123" required />
        </div>

        <div class="grid g3" style="margin-bottom:12px;">
            <label class="f">
                Zone de livraison * :
                <select name="zone_id" required>
                    @foreach($zones as $z)
                        <option value="{{ $z->id }}" {{ old('zone_id') == $z->id ? 'selected' : '' }}>
                            {{ $z->name }} ({{ $z->ar_name }})
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="f">
                Moyen de transport * :
                <select name="vehicle_type" required>
                    <option value="scooter" {{ old('vehicle_type') === 'scooter' ? 'selected' : '' }}>🛵 Scooter</option>
                    <option value="moto" {{ old('vehicle_type') === 'moto' ? 'selected' : '' }}>🏍️ Moto</option>
                    <option value="voiture" {{ old('vehicle_type') === 'voiture' ? 'selected' : '' }}>🚗 Voiture</option>
                    <option value="velo" {{ old('vehicle_type') === 'velo' ? 'selected' : '' }}>🚲 Vélo</option>
                </select>
            </label>

            <x-field label="N° CIN (Optionnel)" name="cin_number" :value="old('cin_number')" placeholder="09876543" />
        </div>

        <button type="submit" class="btn olive glow" style="padding:10px 18px;">
            ✓ Enregistrer & Activer le livreur
        </button>
    </form>
</details>

{{-- Section 1 : Candidatures de livreurs en attente de validation par l'Admin --}}
<x-card style="border-left: 4px solid var(--accent, #98551C); background: #FFFDF9;">
    <div class="row" style="justify-content:space-between;align-items:center;margin-bottom:12px;">
        <div>
            <h2 style="margin:0;color:var(--accent);">
                📋 Demandes de livreurs en attente de validation ({{ $pendingApplications->count() }})
            </h2>
            <p class="mut" style="margin:4px 0 0 0;font-size:0.85rem;">
                Les candidats ont postulé via le formulaire public. L'administrateur confirme leur dossier (CIN, zone, véhicule) pour leur donner accès à l'application livreur.
            </p>
        </div>
    </div>

    @if($pendingApplications->isNotEmpty())
        <x-table :headers="['Candidat & Contact', 'N° CIN', 'Zone souhaitée', 'Moyen de transport', 'Disponibilités / Notes', 'Date de dépôt', 'Décision Admin']">
            @foreach($pendingApplications as $app)
                <tr>
                    <td>
                        <b>{{ $app->name }}</b>
                        <div class="mut" style="font-size:0.8rem;">📞 {{ $app->phone }}</div>
                        <div class="mut" style="font-size:0.8rem;">✉️ {{ $app->email }}</div>
                    </td>
                    <td>
                        <span class="bd x" style="font-size:0.85rem;font-weight:700;">{{ $app->cin_number ?? 'Non renseigné' }}</span>
                    </td>
                    <td>
                        <b>{{ $app->zone?->name ?? 'Toutes zones' }}</b>
                    </td>
                    <td>
                        <span style="font-size:0.9rem;">{{ $app->vehicleLabel() }}</span>
                    </td>
                    <td class="mut" style="font-size:0.85rem;max-width:240px;">
                        {{ $app->notes ?: 'Aucune remarque particulière' }}
                    </td>
                    <td class="mut" style="font-size:0.8rem;">
                        {{ $app->created_at->format('d/m/Y H:i') }}
                    </td>
                    <td>
                        <div style="display:flex;flex-direction:column;gap:8px;">
                            {{-- Bouton Valider avec mot de passe initial --}}
                            <form method="POST" action="{{ route('ops.couriers.applications.approve', $app->id) }}" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                                @csrf
                                <input
                                    type="text"
                                    name="password"
                                    value="livreur123"
                                    minlength="6"
                                    required
                                    title="Mot de passe initial de connexion du livreur"
                                    placeholder="Mot de passe (min. 6 car.)"
                                    style="width:130px;padding:6px 8px;border:1px solid #ccc;border-radius:6px;font-size:12.5px;"
                                >
                                <button 
                                    class="btn olive sm" 
                                    type="submit" 
                                    onclick="return confirm('Confirmez-vous la validation de la candidature de {{ $app->name }} ? Son compte livreur sera activé immédiatement.');"
                                >
                                    ✓ Valider & Activer
                                </button>
                            </form>

                            {{-- Bouton Rejeter --}}
                            <form method="POST" action="{{ route('ops.couriers.applications.reject', $app->id) }}">
                                @csrf
                                <button 
                                    class="btn ghost sm" 
                                    style="color:#C41317;border-color:#F5C6CB;" 
                                    type="submit" 
                                    onclick="return confirm('Refuser la candidature de {{ $app->name }} ?');"
                                >
                                    ✕ Rejeter
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    @else
        <div style="padding:16px;background:#F9F9F9;border-radius:8px;text-align:center;" class="mut">
            <span style="font-size:1.2rem;">✨</span> Aucune candidature en attente. Dès qu'un candidat postule via <a href="{{ route('courier.apply') }}" target="_blank">Devenir Livreur</a>, sa demande s'affichera ici pour confirmation.
        </div>
    @endif
</x-card>

{{-- Section 2 : Remises de cash au QG en attente de validation --}}
@if($pendingDrops->isNotEmpty())
    <x-card style="border-left: 4px solid var(--olive, #4F6F52); background: #FAFBF9;">
        <div class="row" style="justify-content:space-between;align-items:center;margin-bottom:12px;">
            <h2 style="margin:0;color:var(--olive);">💰 Remises d’espèces au QG à valider ({{ $pendingDrops->count() }})</h2>
        </div>
        <p class="mut">Les livreurs suivants ont déposé leurs espèces au QG. Confirmez le comptage physique pour réinitialiser leur plafond.</p>

        <x-table :headers="['Référence', 'Livreur', 'Montant déposé', 'Date / Heure', 'Notes', 'Action']">
            @foreach($pendingDrops as $drop)
                <tr>
                    <td><b>{{ $drop->reference }}</b></td>
                    <td>
                        <b>{{ $drop->courier?->name ?? 'Livreur' }}</b>
                        <div class="mut" style="font-size:0.8rem;">📞 {{ $drop->courier?->phone }}</div>
                    </td>
                    <td>
                        <strong style="font-size:1.05rem;color:var(--olive);">{{ \App\Support\Money::tnd($drop->amount_millimes) }}</strong>
                    </td>
                    <td>{{ $drop->created_at->format('d/m/Y H:i') }}</td>
                    <td class="mut">{{ $drop->notes ?? 'Dépôt standard' }}</td>
                    <td>
                        <form method="POST" action="{{ route('ops.couriers.drop.validate', $drop->id) }}">
                            @csrf
                            <button class="btn olive sm" type="submit" onclick="return confirm('Confirmez-vous avoir reçu physiquement {{ \App\Support\Money::tnd($drop->amount_millimes) }} de {{ $drop->courier?->name }} ?');">
                                ✓ Valider l’encaissement
                            </button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endif

{{-- Section 3 : Liste des livreurs actifs sur le réseau --}}
<x-card>
    <div class="row" style="justify-content:space-between;align-items:center;margin-bottom:12px;">
        <h2 style="margin:0;">Livreurs actifs sur le réseau ({{ $couriers->count() }})</h2>
    </div>

    @if($couriers->isNotEmpty())
        <x-table :headers="['Livreur & Contact', 'Position / GPS', 'Courses aujourd’hui', 'Cash détenu / Plafond', 'Statut plafond', 'Actions']">
            @foreach ($couriers as $courier)
                @php
                    $heldCash = $courier->getHeldCashMillimes();
                    $isExceeded = $courier->isCashLimitExceeded();
                    $loc = $courier->courierLocation;
                    $todayCourses = $courier->assignedOrders()->where('status', 'DELIVERED')->whereDate('delivered_at', today())->count();
                    $activeCourses = $courier->assignedOrders()->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP'])->count();
                @endphp
                <tr>
                    <td>
                        <b>{{ $courier->name }}</b>
                        <div class="mut" style="font-size:0.8rem;">📞 {{ $courier->phone }}</div>
                        <div class="mut" style="font-size:0.8rem;">✉️ {{ $courier->email }}</div>
                    </td>
                    <td>
                        @if($loc && $loc->is_online)
                            <div style="color:var(--olive);font-weight:600;font-size:0.85rem;">
                                🟢 En ligne ({{ $loc->battery ?? 80 }}% 🔋)
                            </div>
                            <div class="mut" style="font-size:0.75rem;">
                                Dernier ping: {{ $loc->last_ping_at?->diffForHumans() ?? 'Récemment' }}
                            </div>
                        @else
                            <div class="mut" style="font-size:0.85rem;">⚪ Hors ligne</div>
                        @endif
                    </td>
                    <td>
                        <b>{{ $todayCourses }} livrée(s)</b>
                        @if($activeCourses > 0)
                            <div style="color:var(--accent);font-size:0.8rem;font-weight:700;">
                                ⚡ {{ $activeCourses }} en cours
                            </div>
                        @endif
                    </td>
                    <td>
                        <strong style="color:{{ $isExceeded ? '#C41317' : 'inherit' }};font-size:1rem;">
                            {{ \App\Support\Money::tnd($heldCash) }}
                        </strong>
                        <span class="mut" style="font-size:0.85rem;"> / {{ \App\Support\Money::tnd(150000) }}</span>
                    </td>
                    <td>
                        @if($isExceeded)
                            <x-badge type="r">Plafond dépassé (Bloqué)</x-badge>
                        @else
                            <x-badge type="g">Autorisé (&lt; 150 TND)</x-badge>
                        @endif
                    </td>
                    <td>
                        <div style="display:flex;flex-direction:column;gap:6px;align-items:flex-start;">
                            <x-btn variant="ghost" size="sm" :href="route('ops.dispatch')">Suivre sur carte</x-btn>
                            <details>
                                <summary style="cursor:pointer;font-size:12px;font-weight:700;color:var(--rust);">
                                    🔑 {{ empty($courier->password) ? 'Définir mot de passe' : 'Changer mot de passe' }}
                                </summary>
                                <form method="POST" action="{{ route('ops.couriers.password', $courier->id) }}" style="margin-top:6px;display:flex;gap:6px;align-items:center;">
                                    @csrf
                                    <input
                                        type="text"
                                        name="password"
                                        placeholder="Nouveau (min. 6)"
                                        minlength="6"
                                        required
                                        style="width:125px;padding:5px 8px;border:1px solid #ccc;border-radius:6px;font-size:12px;"
                                    >
                                    <button type="submit" class="btn sm olive">OK</button>
                                </form>
                            </details>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    @else
        <div style="padding:28px 16px;background:#F9F9F9;border-radius:8px;text-align:center;">
            <p style="margin:0 0 6px 0;font-weight:700;font-size:1rem;color:var(--tx);">🛵 Aucun livreur actif pour le moment</p>
            <p class="mut" style="margin:0 0 14px 0;font-size:0.85rem;">
                Les livreurs confirmés par l'administration ou créés directement apparaîtront ici.
            </p>
            <x-btn :href="route('ops.couriers.create')" class="glow">➕ Ajouter un premier livreur</x-btn>
        </div>
    @endif
</x-card>

{{-- Section 4 : Historique des candidatures traitées récemment --}}
@if($reviewedApplications->isNotEmpty())
    <x-card>
        <h2>Dernières candidatures traitées</h2>
        <x-table :headers="['Candidat', 'Zone', 'Décision', 'Date traitement', 'Validé / Rejeté par']">
            @foreach($reviewedApplications as $revApp)
                <tr>
                    <td>
                        <b>{{ $revApp->name }}</b>
                        <div class="mut" style="font-size:0.8rem;">📞 {{ $revApp->phone }}</div>
                    </td>
                    <td>{{ $revApp->zone?->name ?? 'Générale' }}</td>
                    <td>
                        @if($revApp->isApproved())
                            <x-badge type="g">✓ Validé & Actif</x-badge>
                        @else
                            <x-badge type="r">✕ Rejeté</x-badge>
                            @if($revApp->rejection_reason)
                                <div class="mut" style="font-size:0.75rem;">{{ $revApp->rejection_reason }}</div>
                            @endif
                        @endif
                    </td>
                    <td class="mut">{{ $revApp->reviewed_at?->format('d/m/Y H:i') ?? '-' }}</td>
                    <td>{{ $revApp->reviewer?->name ?? 'Admin QG' }}</td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endif

{{-- Section 5 : Historique récent des remises de cash validées --}}
@if($validatedDrops->isNotEmpty())
    <x-card>
        <h2>Dernières remises validées au QG</h2>
        <x-table :headers="['Réf', 'Livreur', 'Montant', 'Validée le', 'Par']">
            @foreach($validatedDrops as $vDrop)
                <tr>
                    <td><b>{{ $vDrop->reference }}</b></td>
                    <td>{{ $vDrop->courier?->name ?? 'Livreur' }}</td>
                    <td><b>{{ \App\Support\Money::tnd($vDrop->amount_millimes) }}</b></td>
                    <td class="mut">{{ $vDrop->validated_at?->format('d/m/Y H:i') ?? $vDrop->updated_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $vDrop->validator?->name ?? 'Ops QG' }}</td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endif
@endsection
