@extends('layouts.auth')
@section('title', ($noAdminExists ?? false) ? 'Initialisation Administrateur · FromDarna' : 'Espace Équipe · FromDarna')
@section('headline', ($noAdminExists ?? false) ? 'Initialisation QG' : 'Espace Professionnel')
@section('tagline', ($noAdminExists ?? false) ? 'Configuration de l’administrateur principal de la plateforme FromDarna.' : 'Accès réservé aux restaurants partenaires, coursiers et à l’équipe logistique de FromDarna.')

@section('form')
@if($noAdminExists ?? false)
    {{-- Formulaire d'initialisation du premier Administrateur (Aucun faux compte) --}}
    <form method="POST" action="{{ route('staff.setup.admin') }}" id="adminSetupForm">
        @csrf
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
            <h1 style="font-size:1.5rem;margin:0;">Créer le compte Admin</h1>
            <span class="bd r" style="font-size:12px;font-weight:700">Premier Accès</span>
        </div>
        
        <p class="mut" style="font-size:13.5px;line-height:1.5;margin-bottom:14px">
            La plateforme est prête et vide. Créez votre compte <b>Administrateur Principal</b> pour accéder à la console de gestion.
        </p>

        @if ($errors->any())
            <div class="al r mb" style="padding:10px 14px;font-size:13px;margin-bottom:14px;">
                <ul style="margin:0;padding-left:16px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div style="display:flex;flex-direction:column;gap:12px">
            <div style="display:flex;flex-direction:column;gap:4px">
                <label for="adminName" style="font-weight:700;font-size:13.5px;color:var(--tx)">Votre Nom et Prénom *</label>
                <input 
                    id="adminName"
                    type="text" 
                    name="name" 
                    value="{{ old('name') }}" 
                    placeholder="Ex: Mohamed Taieb" 
                    required 
                    autocomplete="name"
                >
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="adminEmail" style="font-weight:700;font-size:13.5px;color:var(--tx)">Email Admin *</label>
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
                    <label for="adminPhone" style="font-weight:700;font-size:13.5px;color:var(--tx)">Téléphone *</label>
                    <input 
                        id="adminPhone"
                        type="tel" 
                        name="phone" 
                        value="{{ old('phone') }}" 
                        placeholder="Ex: 98123456" 
                        required 
                        autocomplete="tel"
                    >
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="adminPassword" style="font-weight:700;font-size:13.5px;color:var(--tx)">Mot de passe *</label>
                    <input 
                        id="adminPassword"
                        type="password" 
                        name="password" 
                        placeholder="Au moins 6 car." 
                        required 
                        autocomplete="new-password"
                    >
                </div>
                <div style="display:flex;flex-direction:column;gap:4px">
                    <label for="adminPasswordConf" style="font-weight:700;font-size:13.5px;color:var(--tx)">Confirmation *</label>
                    <input 
                        id="adminPasswordConf"
                        type="password" 
                        name="password_confirmation" 
                        placeholder="Répétez mot de passe" 
                        required 
                        autocomplete="new-password"
                    >
                </div>
            </div>

            <button class="btn block glow" type="submit" style="margin-top:6px;padding:12px;font-size:15px">
                ✓ Créer l'Administrateur & Accéder à la Console
            </button>
        </div>
    </form>
@else
    {{-- Formulaire standard de connexion équipe --}}
    <form method="POST" action="{{ route('staff.attempt') }}" id="staffForm">
        @csrf
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
            <h1>Connexion équipe</h1>
            <span class="bd x" style="font-size:12px;font-weight:700">Portail Pro</span>
        </div>
        
        <p class="mut" style="font-size:14px;line-height:1.5">
            Connectez-vous avec vos identifiants pour accéder à votre console dédiée.
        </p>

        @if(session('warning'))
            <div class="al" role="alert" style="padding:10px 14px;font-size:13.5px">
                <span>{{ session('warning') }}</span>
            </div>
        @endif

        @if(session('error'))
            <div class="al r" role="alert" style="padding:10px 14px;font-size:13.5px">
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @error('email')
            <div class="al r" role="alert" style="padding:10px 14px;font-size:13.5px">
                <span>{{ $message }}</span>
            </div>
        @enderror

        <div style="display:flex;flex-direction:column;gap:6px">
            <label for="staffEmail" style="font-weight:700;font-size:14px;color:var(--tx)">Email professionnel</label>
            <input 
                id="staffEmail"
                type="email" 
                name="email" 
                value="{{ old('email') }}" 
                placeholder="votre-email@exemple.tn" 
                required 
                autocomplete="email"
            >
        </div>

        <div style="display:flex;flex-direction:column;gap:6px">
            <label for="staffPassword" style="font-weight:700;font-size:14px;color:var(--tx)">Mot de passe</label>
            <input 
                id="staffPassword"
                type="password" 
                name="password" 
                value=""
                placeholder="••••••••••••" 
                required 
                autocomplete="current-password"
            >
        </div>

        <button class="btn block" type="submit" style="margin-top:6px">
            Se connecter à mon espace ➔
        </button>

        <div style="border-top:1px solid var(--line);padding-top:14px;margin-top:6px;display:flex;flex-direction:column;gap:8px;text-align:center">
            <a class="mut" href="{{ route('login') }}" style="font-size:13.5px;color:var(--rust);font-weight:600;text-decoration:none">
                👤 Vous êtes un client particulier ? <u>Connexion par SMS</u>
            </a>
            <a class="mut" href="{{ route('home') }}" style="font-size:13px">
                ← Retour à l’accueil
            </a>
        </div>
    </form>
@endif
@endsection
