@extends('layouts.auth')
@section('title', 'Devenir Livreur Partenaire · FromDarna')
@section('headline', 'Rejoignez notre Flotte')
@section('tagline', 'Devenez coursier indépendant FromDarna à Grombalia, Soliman, Béni Khalled ou Bou Argoub. Choisissez vos créneaux et gagnez à chaque course.')

@section('form')
@if(session('application_submitted'))
    <div style="display:flex;flex-direction:column;gap:16px;text-align:center;padding:20px 0;">
        <div style="font-size:3.5rem;">🎉</div>
        <h1 style="color:var(--olive);margin:0;">Candidature enregistrée !</h1>
        <p style="font-size:15px;line-height:1.6;color:var(--tx);">
            Merci <b>{{ session('applicant_name') }}</b> ! Votre demande pour devenir livreur a été transmise avec succès à l'administration de <b>FromDarna</b>.
        </p>
        <div style="background:#F6F8F3;border:1px solid #D5E2CE;padding:16px;border-radius:12px;font-size:13.5px;color:var(--tx);text-align:left;line-height:1.6;">
            <p style="margin:0 0 8px 0;font-weight:700;color:var(--olive);">📋 Processus d'activation :</p>
            <ol style="margin:0;padding-left:18px;">
                <li>L'administrateur examine votre dossier (CIN, zone, véhicule).</li>
                <li><b>Votre compte n'est pas encore actif :</b> il sera créé et validé dès que l'administrateur accepte votre demande.</li>
                <li><b>Identifiants de connexion :</b> dès acceptation par l'admin, votre espace livreur sera activé et accessible sur le Portail Professionnel avec votre identifiant (téléphone ou email) et votre mot de passe.</li>
            </ol>
        </div>

        <div style="display:flex;gap:12px;justify-content:center;margin-top:10px;">
            <a class="btn sm" href="{{ route('home') }}">Retour à l'accueil</a>
            <a class="btn ghost sm" href="{{ route('staff.login') }}">Espace Livreur</a>
        </div>
    </div>
@else
    <form method="POST" action="{{ route('courier.apply.submit') }}" id="courierApplyForm">
        @csrf
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
            <h1 style="font-size:1.5rem;margin:0;">Devenir livreur</h1>
            <span class="bd g" style="font-size:12px;font-weight:700">Recrutement</span>
        </div>
        
        <p class="mut" style="font-size:13.5px;line-height:1.5;margin-bottom:16px">
            Remplissez ce formulaire pour postuler. Dès que l'administrateur accepte votre dossier, votre espace livreur personnel sera activé.
        </p>

        @if ($errors->any())
            <div class="al r mb" style="padding:10px 14px;font-size:13px;margin-bottom:16px;">
                <ul style="margin:0;padding-left:16px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div style="display:flex;flex-direction:column;gap:14px">
            {{-- Nom complet --}}
            <div style="display:flex;flex-direction:column;gap:4px">
                <label for="applyName" style="font-weight:700;font-size:13px;color:var(--tx)">Nom et Prénom *</label>
                <input 
                    id="applyName"
                    type="text" 
                    name="name" 
                    value="{{ old('name') }}" 
                    placeholder="Ex: Yassine Ben Salem" 
                    required 
                    autocomplete="name"
                >
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                {{-- Téléphone --}}
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="applyPhone" style="font-weight:700;font-size:13px;color:var(--tx)">Téléphone mobile *</label>
                    <input 
                        id="applyPhone"
                        type="tel" 
                        name="phone" 
                        value="{{ old('phone') }}" 
                        placeholder="Ex: 98123456" 
                        required 
                        autocomplete="tel"
                    >
                </div>

                {{-- CIN --}}
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="applyCin" style="font-weight:700;font-size:13px;color:var(--tx)">N° CIN (8 chiffres) *</label>
                    <input 
                        id="applyCin"
                        type="text" 
                        name="cin_number" 
                        value="{{ old('cin_number') }}" 
                        placeholder="Ex: 09876543" 
                        required 
                    >
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                {{-- Ville / Zone --}}
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="applyZone" style="font-weight:700;font-size:13px;color:var(--tx)">Zone principale *</label>
                    <select id="applyZone" name="zone_id" required style="padding:10px;border-radius:8px;border:1px solid #ccc;font-size:14px;">
                        <option value="">Sélectionner une ville</option>
                        @foreach($zones as $z)
                            <option value="{{ $z->id }}" {{ old('zone_id') == $z->id ? 'selected' : '' }}>
                                {{ $z->name }} ({{ $z->ar_name }})
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Moyen de transport --}}
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="applyVehicle" style="font-weight:700;font-size:13px;color:var(--tx)">Véhicule utilisé *</label>
                    <select id="applyVehicle" name="vehicle_type" required style="padding:10px;border-radius:8px;border:1px solid #ccc;font-size:14px;">
                        <option value="scooter" {{ old('vehicle_type', 'scooter') === 'scooter' ? 'selected' : '' }}>🛵 Scooter</option>
                        <option value="moto" {{ old('vehicle_type') === 'moto' ? 'selected' : '' }}>🏍️ Moto</option>
                        <option value="voiture" {{ old('vehicle_type') === 'voiture' ? 'selected' : '' }}>🚗 Voiture</option>
                        <option value="velo" {{ old('vehicle_type') === 'velo' ? 'selected' : '' }}>🚲 Vélo</option>
                    </select>
                </div>
            </div>

            {{-- Email optionnel --}}
            <div style="display:flex;flex-direction:column;gap:4px">
                <label for="applyEmail" style="font-weight:700;font-size:13px;color:var(--tx)">Email (optionnel)</label>
                <input 
                    id="applyEmail"
                    type="email" 
                    name="email" 
                    value="{{ old('email') }}" 
                    placeholder="Ex: livreur@exemple.tn (facultatif)" 
                    autocomplete="email"
                >
            </div>

            {{-- Remarques --}}
            <div style="display:flex;flex-direction:column;gap:4px">
                <label for="applyNotes" style="font-weight:700;font-size:13px;color:var(--tx)">Disponibilités & Expérience (optionnel)</label>
                <textarea 
                    id="applyNotes" 
                    name="notes" 
                    rows="2" 
                    placeholder="Ex: Disponible tous les soirs et weekends, permis B depuis 3 ans..."
                    style="padding:8px 12px;border-radius:8px;border:1px solid #ccc;font-size:13px;font-family:inherit;"
                >{{ old('notes') }}</textarea>
            </div>

            <button class="btn block" type="submit" style="margin-top:6px;font-size:15px;padding:12px">
                Envoyer ma candidature 🛵
            </button>
        </div>

        <p class="mut" style="font-size:12.5px;text-align:center;margin-top:16px;line-height:1.5">
            Déjà accepté par l'administrateur ? <a href="{{ route('staff.login') }}" style="color:var(--rust);font-weight:700">Accéder à mon espace livreur</a><br>
            <a href="{{ route('home') }}" style="display:inline-block;margin-top:6px;color:inherit">← Retour à l'accueil</a>
        </p>
    </form>
@endif
@endsection
