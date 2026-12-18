@extends('layouts.auth')
@section('title', __('Devenir Livreur Partenaire') . ' · FromDarna')
@section('headline', __('Rejoignez notre Flotte'))
@section('tagline', __('Devenez coursier indépendant FromDarna à Grombalia, Soliman, Béni Khalled ou Bou Argoub. Choisissez vos créneaux et gagnez à chaque course.'))

@section('form')
@if(session('application_submitted'))
    <div style="display:flex;flex-direction:column;gap:16px;text-align:center;padding:20px 0;">
        <div style="font-size:3.5rem;">🎉</div>
        <h1 style="color:var(--olive);margin:0;">{{ __('Candidature enregistrée !') }}</h1>
        <p style="font-size:15px;line-height:1.6;color:var(--tx);">
            {{ __('Merci') }} <b>{{ session('applicant_name') }}</b> ! {{ __('Votre demande pour devenir livreur a été transmise avec succès à l\'administration de FromDarna.') }}
        </p>
        <div style="background:#F6F8F3;border:1px solid #D5E2CE;padding:16px;border-radius:12px;font-size:13.5px;color:var(--tx);text-align:start;line-height:1.6;">
            <p style="margin:0 0 8px 0;font-weight:700;color:var(--olive);">📋 {{ __('Processus d\'activation :') }}</p>
            <ol style="margin:0;padding-inline-start:18px;">
                <li>{{ __('L\'administrateur examine votre dossier (CIN, zone, véhicule).') }}</li>
                <li><b>{{ __('Votre compte n\'est pas encore actif :') }}</b> {{ __('il sera créé et validé dès que l\'administrateur accepte votre demande.') }}</li>
                <li><b>{{ __('Identifiants de connexion :') }}</b> {{ __('dès acceptation par l\'admin, votre espace livreur sera activé et accessible sur le Portail Professionnel avec votre identifiant (téléphone ou email) et votre mot de passe.') }}</li>
            </ol>
        </div>

        <div style="display:flex;gap:12px;justify-content:center;margin-top:10px;">
            <a class="btn sm" href="{{ route('home') }}">{{ __('Retour à l\'accueil') }}</a>
            <a class="btn ghost sm" href="{{ route('staff.login') }}">{{ __('Espace Livreur') }}</a>
        </div>
    </div>
@else
    <form method="POST" action="{{ route('courier.apply.submit') }}" id="courierApplyForm">
        @csrf
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
            <h1 style="font-size:1.5rem;margin:0;">{{ __('Devenir livreur') }}</h1>
            <span class="bd g" style="font-size:12px;font-weight:700">{{ __('Recrutement') }}</span>
        </div>
        
        <p class="mut" style="font-size:13.5px;line-height:1.5;margin-bottom:16px">
            {{ __('Remplissez ce formulaire pour postuler. Dès que l\'administrateur accepte votre dossier, votre espace livreur personnel sera activé.') }}
        </p>

        @if ($errors->any())
            <div class="al r mb" style="padding:10px 14px;font-size:13px;margin-bottom:16px;">
                <ul style="margin:0;padding-inline-start:16px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div style="display:flex;flex-direction:column;gap:14px">
            {{-- Nom complet --}}
            <div style="display:flex;flex-direction:column;gap:4px">
                <label for="applyName" style="font-weight:700;font-size:13px;color:var(--tx)">{{ __('Nom et Prénom *') }}</label>
                <input 
                    id="applyName"
                    type="text" 
                    name="name" 
                    value="{{ old('name') }}" 
                    placeholder="{{ __('Ex :') }} Yassine Ben Salem" 
                    required 
                    autocomplete="name"
                >
            </div>

            <div class="grid g2" style="gap:12px">
                {{-- Téléphone --}}
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="applyPhone" style="font-weight:700;font-size:13px;color:var(--tx)">{{ __('Téléphone mobile *') }}</label>
                    <input 
                        id="applyPhone"
                        type="tel" 
                        name="phone" 
                        value="{{ old('phone') }}" 
                        placeholder="{{ __('Ex :') }} 98123456" 
                        required 
                        autocomplete="tel"
                    >
                </div>

                {{-- CIN --}}
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="applyCin" style="font-weight:700;font-size:13px;color:var(--tx)">{{ __('N° CIN (8 chiffres) *') }}</label>
                    <input 
                        id="applyCin"
                        type="text" 
                        name="cin_number" 
                        value="{{ old('cin_number') }}" 
                        placeholder="{{ __('Ex :') }} 09876543" 
                        required 
                    >
                </div>
            </div>

            <div class="grid g2" style="gap:12px">
                {{-- Ville / Zone --}}
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="applyZone" style="font-weight:700;font-size:13px;color:var(--tx)">{{ __('Zone principale *') }}</label>
                    <select id="applyZone" name="zone_id" required style="padding:10px;border-radius:8px;border:1px solid #ccc;font-size:14px;">
                        <option value="">{{ __('Sélectionner une ville') }}</option>
                        @foreach($zones as $z)
                            <option value="{{ $z->id }}" {{ old('zone_id') == $z->id ? 'selected' : '' }}>
                                {{ app()->getLocale() === 'ar' && $z->ar_name ? $z->ar_name . ' (' . $z->name . ')' : $z->name . ($z->ar_name ? ' (' . $z->ar_name . ')' : '') }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Moyen de transport --}}
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="applyVehicle" style="font-weight:700;font-size:13px;color:var(--tx)">{{ __('Véhicule utilisé *') }}</label>
                    <select id="applyVehicle" name="vehicle_type" required style="padding:10px;border-radius:8px;border:1px solid #ccc;font-size:14px;">
                        <option value="scooter" {{ old('vehicle_type', 'scooter') === 'scooter' ? 'selected' : '' }}>🛵 {{ __('Scooter') }}</option>
                        <option value="moto" {{ old('vehicle_type') === 'moto' ? 'selected' : '' }}>🏍️ {{ __('Moto') }}</option>
                        <option value="voiture" {{ old('vehicle_type') === 'voiture' ? 'selected' : '' }}>🚗 {{ __('Voiture') }}</option>
                        <option value="velo" {{ old('vehicle_type') === 'velo' ? 'selected' : '' }}>🚲 {{ __('Vélo') }}</option>
                    </select>
                </div>
            </div>

            {{-- Email optionnel --}}
            <div style="display:flex;flex-direction:column;gap:4px">
                <label for="applyEmail" style="font-weight:700;font-size:13px;color:var(--tx)">{{ __('Email (optionnel)') }}</label>
                <input 
                    id="applyEmail"
                    type="email" 
                    name="email" 
                    value="{{ old('email') }}" 
                    placeholder="{{ __('Ex : livreur@exemple.tn (facultatif)') }}" 
                    autocomplete="email"
                >
            </div>

            {{-- Remarques --}}
            <div style="display:flex;flex-direction:column;gap:4px">
                <label for="applyNotes" style="font-weight:700;font-size:13px;color:var(--tx)">{{ __('Disponibilités & Expérience (optionnel)') }}</label>
                <textarea 
                    id="applyNotes" 
                    name="notes" 
                    rows="2" 
                    placeholder="{{ __('Ex : Disponible tous les soirs et weekends, permis B depuis 3 ans...') }}"
                    style="padding:8px 12px;border-radius:8px;border:1px solid #ccc;font-size:13px;font-family:inherit;"
                >{{ old('notes') }}</textarea>
            </div>

            <button class="btn block" type="submit" style="margin-top:6px;font-size:15px;padding:12px">
                {{ __('Envoyer ma candidature') }} 🛵
            </button>
        </div>

        <p class="mut" style="font-size:12.5px;text-align:center;margin-top:16px;line-height:1.5">
            {{ __('Déjà accepté par l\'administrateur ?') }} <a href="{{ route('staff.login') }}" style="color:var(--rust);font-weight:700">{{ __('Accéder à mon espace livreur') }}</a><br>
            <a href="{{ route('home') }}" style="display:inline-block;margin-top:6px;color:inherit">{{ app()->getLocale() === 'ar' ? '→' : '←' }} {{ __('Retour à l\'accueil') }}</a>
        </p>
    </form>
@endif
@endsection
