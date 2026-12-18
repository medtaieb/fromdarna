@extends('layouts.auth')
@section('title', (($noAdminExists ?? false) ? __('Initialisation Administrateur') : __('Espace Équipe')) . ' · FromDarna')
@section('headline', ($noAdminExists ?? false) ? __('Initialisation QG') : __('Espace Professionnel'))
@section('tagline', ($noAdminExists ?? false) ? __('Configuration de l’administrateur principal de la plateforme FromDarna.') : __('Accès réservé aux restaurants partenaires, coursiers et à l’équipe logistique de FromDarna.'))

@section('form')
@if($noAdminExists ?? false)
    {{-- Formulaire d'initialisation du premier Administrateur (Aucun faux compte) --}}
    <form method="POST" action="{{ route('staff.setup.admin') }}" id="adminSetupForm">
        @csrf
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
            <h1 style="font-size:1.5rem;margin:0;">{{ __('Créer le compte Admin') }}</h1>
            <span class="bd r" style="font-size:12px;font-weight:700">{{ __('Premier Accès') }}</span>
        </div>
        
        <p class="mut" style="font-size:13.5px;line-height:1.5;margin-bottom:14px">
            {{ __('La plateforme est prête et vide. Créez votre compte') }} <b>{{ __('Administrateur Principal') }}</b> {{ __('pour accéder à la console de gestion.') }}
        </p>

        @if ($errors->any())
            <div class="al r mb" style="padding:10px 14px;font-size:13px;margin-bottom:14px;">
                <ul style="margin:0;padding-inline-start:16px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div style="display:flex;flex-direction:column;gap:12px">
            <div style="display:flex;flex-direction:column;gap:4px">
                <label for="adminName" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Votre Nom et Prénom *') }}</label>
                <input 
                    id="adminName"
                    type="text" 
                    name="name" 
                    value="{{ old('name') }}" 
                    placeholder="{{ __('Ex :') }} Mohamed Taieb" 
                    required 
                    autocomplete="name"
                >
            </div>

            <div class="grid g2" style="gap:10px">
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="adminEmail" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Email Admin *') }}</label>
                    <input 
                        id="adminEmail"
                        type="email" 
                        name="email" 
                        value="{{ old('email') }}" 
                        placeholder="admin@fromdarna.tn" 
                        required 
                        autocomplete="email"
                    >
                </div>

                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="adminPhone" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Téléphone *') }}</label>
                    <input 
                        id="adminPhone"
                        type="tel" 
                        name="phone" 
                        value="{{ old('phone') }}" 
                        placeholder="{{ __('Ex :') }} 98123456" 
                        required 
                        autocomplete="tel"
                    >
                </div>
            </div>

            <div class="grid g2" style="gap:10px">
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="adminPassword" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Mot de passe *') }}</label>
                    <input 
                        id="adminPassword"
                        type="password" 
                        name="password" 
                        placeholder="{{ __('Au moins 6 car.') }}" 
                        required 
                        autocomplete="new-password"
                    >
                </div>
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="adminPasswordConf" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Confirmation *') }}</label>
                    <input 
                        id="adminPasswordConf"
                        type="password" 
                        name="password_confirmation" 
                        placeholder="{{ __('Répétez mot de passe') }}" 
                        required 
                        autocomplete="new-password"
                    >
                </div>
            </div>

            <button class="btn block glow" type="submit" style="margin-top:6px;padding:12px;font-size:15px">
                ✓ {{ __('Créer l\'Administrateur & Accéder à la Console') }}
            </button>
        </div>
    </form>
@else
<div class="auth-box" style="width:380px;max-width:100%;display:flex;flex-direction:column;gap:14px;">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
        <h1 style="font-size:1.5rem;margin:0;">{{ __('Portail Professionnel') }}</h1>
        <span class="bd x" style="font-size:12px;font-weight:700">{{ __('Accès Équipe') }}</span>
    </div>

    @if(session('success'))
        <div class="al g" role="alert" style="padding:10px 14px;font-size:13.5px;">
            <span>✓ {{ session('success') }}</span>
        </div>
    @endif

    @if(session('warning'))
        <div class="al" role="alert" style="padding:10px 14px;font-size:13.5px;">
            <span>{{ session('warning') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="al r" role="alert" style="padding:10px 14px;font-size:13.5px;">
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- Onglets de sélection du rôle --}}
    <div style="display:flex;gap:8px;margin-bottom:8px;">
        <button type="button" id="tabCourier" style="flex:1;padding:10px;border:none;background:var(--olive);color:#fff;border-radius:10px;font-weight:700;font-size:13.5px;cursor:pointer;transition:all .2s;">
            🛵 {{ __('Espace Livreur') }}
        </button>
        <button type="button" id="tabStaff" style="flex:1;padding:10px;border:1.5px solid var(--line);background:transparent;color:var(--tx);border-radius:10px;font-weight:700;font-size:13.5px;cursor:pointer;transition:all .2s;">
            🏢 {{ __('Restaurant & Admin') }}
        </button>
    </div>

    {{-- 1. Formulaire Connexion Livreur (Identifiant + Mot de passe) --}}
    <div id="formCourier" style="display:block;">
        <form method="POST" action="{{ route('staff.courier.login') }}" style="width:100%;display:flex;flex-direction:column;gap:12px;">
            @csrf
            <p class="mut" style="font-size:13.5px;line-height:1.5;margin:0">
                {{ __('Connectez-vous avec votre identifiant (téléphone ou email) et votre mot de passe. L\'accès est activé dès acceptation par l\'administrateur.') }}
            </p>

            @if($errors->has('login') || $errors->has('password'))
                <div class="al r" role="alert" style="padding:8px 12px;font-size:13px;">
                    <span>{{ $errors->first('login') ?: $errors->first('password') }}</span>
                </div>
            @endif

            <div style="display:flex;flex-direction:column;gap:5px">
                <label for="courierLogin" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Téléphone ou Email *') }}</label>
                <input 
                    id="courierLogin"
                    type="text" 
                    name="login" 
                    value="{{ old('login') }}" 
                    placeholder="{{ __('Ex : 98123456 ou livreur@fromdarna.tn') }}" 
                    required 
                    autocomplete="username"
                >
            </div>

            <div style="display:flex;flex-direction:column;gap:5px">
                <label for="courierPassword" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Mot de passe *') }}</label>
                <input 
                    id="courierPassword"
                    type="password" 
                    name="password" 
                    placeholder="••••••••••••" 
                    required 
                    autocomplete="current-password"
                >
            </div>

            <button class="btn olive block" type="submit" style="padding:12px;font-size:15px;font-weight:700">
                {{ __('Se connecter à mon espace livreur') }} 🛵
            </button>

            <div style="margin-top:4px;padding:10px 12px;background:rgba(255,244,210,.06);border:1px solid var(--line);border-radius:8px;font-size:12.5px;color:var(--tx);line-height:1.5">
                💡 <b>{{ __('Nouveau livreur ?') }}</b> {{ __('Envoyez d\'abord votre candidature.') }}<br>
                <a href="{{ route('courier.apply') }}" style="color:var(--rust);font-weight:700;display:inline-block;margin-top:4px">
                    {{ app()->getLocale() === 'ar' ? '⬅' : '➔' }} {{ __('Postuler via « Devenir livreur »') }}
                </a>
            </div>
        </form>
    </div>

    {{-- 2. Formulaire Connexion Restaurant & Admin (Email + Mot de passe) --}}
    <div id="formStaff" style="display:none;">
        <form method="POST" action="{{ route('staff.attempt') }}" id="staffForm" style="width:100%;display:flex;flex-direction:column;gap:12px;">
            @csrf
            <p class="mut" style="font-size:13.5px;line-height:1.5;margin:0">
                {{ __('Espace réservé aux gérants de restaurants partenaires et aux administrateurs de FromDarna.') }}
            </p>

            @error('email')
                <div class="al r" role="alert" style="padding:8px 12px;font-size:13px;">
                    <span>{{ $message }}</span>
                </div>
            @enderror

            <div style="display:flex;flex-direction:column;gap:5px">
                <label for="staffEmail" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Email professionnel') }}</label>
                <input 
                    id="staffEmail"
                    type="email" 
                    name="email" 
                    value="{{ old('email') }}" 
                    placeholder="contact@exemple.tn" dir="ltr" 
                    required
                    autocomplete="email"
                >
            </div>

            <div style="display:flex;flex-direction:column;gap:5px">
                <label for="staffPassword" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Mot de passe') }}</label>
                <input 
                    id="staffPassword"
                    type="password" 
                    name="password" 
                    placeholder="••••••••••••" 
                    required
                    autocomplete="current-password"
                >
            </div>

            <button class="btn block" type="submit" style="padding:12px;font-size:15px;font-weight:700">
                {{ __('Se connecter à la console') }} {{ app()->getLocale() === 'ar' ? '⬅' : '➔' }}
            </button>
        </form>
    </div>

    <div style="border-top:1px solid var(--line);padding-top:14px;margin-top:8px;display:flex;flex-direction:column;gap:8px;text-align:center">
        <a class="mut" href="{{ route('login') }}" style="font-size:13px;color:var(--rust);font-weight:600;text-decoration:none">
            👤 {{ __('Vous êtes client ?') }} <u>{{ __('Accéder à l\'espace commande') }}</u>
        </a>
        <a class="mut" href="{{ route('home') }}" style="font-size:12.5px">
            {{ app()->getLocale() === 'ar' ? '→' : '←' }} {{ __('Retour à l’accueil') }}
        </a>
    </div>
</div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const tabC = document.getElementById('tabCourier');
            const tabS = document.getElementById('tabStaff');
            const formC = document.getElementById('formCourier');
            const formS = document.getElementById('formStaff');

            tabC?.addEventListener('click', () => {
                formC.style.display = 'block';
                formS.style.display = 'none';
                tabC.style.background = 'var(--olive)';
                tabC.style.color = '#fff';
                tabC.style.border = 'none';
                tabS.style.background = 'transparent';
                tabS.style.color = 'var(--tx)';
                tabS.style.border = '1.5px solid var(--line)';
            });

            tabS?.addEventListener('click', () => {
                formC.style.display = 'none';
                formS.style.display = 'block';
                tabS.style.background = 'var(--rust)';
                tabS.style.color = '#fff';
                tabS.style.border = 'none';
                tabC.style.background = 'transparent';
                tabC.style.color = 'var(--tx)';
                tabC.style.border = '1.5px solid var(--line)';
            });

            // Si erreur email (onglet Restaurant & Admin), ouvrir automatiquement cet onglet
            @if($errors->has('email') || ($errors->has('password') && old('email') !== null))
                tabS?.click();
            @endif
        });
    </script>
@endif
@endsection
