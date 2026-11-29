@extends('layouts.auth')
@section('title', 'Espace Équipe · FromDarna')
@section('headline', 'Espace Professionnel')
@section('tagline', 'Accès réservé aux restaurants partenaires, coursiers et à l’équipe logistique de FromDarna.')

@section('form')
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
@endsection
