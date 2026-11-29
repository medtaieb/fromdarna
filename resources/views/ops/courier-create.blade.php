@extends('layouts.portal')
@section('role', 'ops')
@section('title', 'Ajouter un Livreur')

@section('content')
<x-title title="Ajouter un Livreur Partenaire" sub="Création du compte coursier et initialisation de sa zone d'intervention">
    <x-slot name="actions">
        <x-btn variant="ghost" size="sm" :href="route('ops.couriers')">← Retour à la flotte</x-btn>
    </x-slot>
</x-title>

@if ($errors->any())
    <div class="al r mb">
        <ul style="margin:0;padding-left:16px;">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('ops.couriers.store') }}">
    @csrf
    <div class="grid g2">
        <x-card>
            <h2>Identité & Contact du Livreur</h2>
            <x-field label="Nom et Prénom *" name="name" :value="old('name')" placeholder="Ex: Anis Ben Salem, Youssef Trabelsi..." required />
            <x-field label="Numéro de Téléphone mobile *" name="phone" :value="old('phone')" placeholder="Ex: 98123456" helper="Numéro utilisé pour contacter le coursier et recevoir les SMS" required />
            <x-field label="Numéro CIN (Optionnel)" name="cin_number" :value="old('cin_number')" placeholder="Ex: 09876543" helper="8 chiffres carte d'identité" />
        </x-card>

        <x-card>
            <h2>Affectation & Identifiants de Connexion</h2>
            
            <label class="f" style="margin-bottom:12px;">
                Zone de livraison d'intervention * :
                <select name="zone_id" required>
                    @foreach($zones as $z)
                        <option value="{{ $z->id }}" {{ old('zone_id') == $z->id ? 'selected' : '' }}>
                            {{ $z->name }} ({{ $z->ar_name }})
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="f" style="margin-bottom:12px;">
                Moyen de transport utilisé * :
                <select name="vehicle_type" required>
                    <option value="scooter" {{ old('vehicle_type') === 'scooter' ? 'selected' : '' }}>🛵 Scooter (Recommandé)</option>
                    <option value="moto" {{ old('vehicle_type') === 'moto' ? 'selected' : '' }}>🏍️ Moto</option>
                    <option value="voiture" {{ old('vehicle_type') === 'voiture' ? 'selected' : '' }}>🚗 Voiture</option>
                    <option value="velo" {{ old('vehicle_type') === 'velo' ? 'selected' : '' }}>🚲 Vélo</option>
                </select>
            </label>

            <div class="grid g2" style="margin-top:14px;padding-top:12px;border-top:1px dashed var(--line);">
                <x-field label="Email de connexion *" name="email" type="email" :value="old('email')" placeholder="livreur@fromdarna.tn" required />
                <x-field label="Mot de passe *" name="password" type="text" :value="old('password', 'livreur123')" helper="Défaut: livreur123" required />
            </div>

            <div style="margin-top:20px;">
                <button class="btn block glow" type="submit">✓ Enregistrer & Activer le Livreur</button>
            </div>
        </x-card>
    </div>
</form>
@endsection
