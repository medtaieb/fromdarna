@extends('layouts.auth')
@section('title', __('Espace Client') . ' · FromDarna')
@section('headline', __('Bienvenue sur FromDarna'))
@section('tagline', __('Commandez les meilleurs plats du Cap Bon, livrés chauds chez vous.'))

@section('form')
<form method="POST" action="{{ route('login.submit') }}">
    @csrf
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
        <h1 style="font-size:1.5rem;margin:0;">{{ __('Espace Client') }}</h1>
        <span class="bd o" style="font-size:12px;font-weight:700">🇹🇳 {{ __('Tunisie') }}</span>
    </div>
    
    <p class="mut" style="font-size:14px;line-height:1.5;margin-bottom:18px;">
        {{ __('Entrez votre nom et votre numéro de téléphone pour commander en toute simplicité.') }}
    </p>

    @if(session('info'))
        <div class="al g" role="status" style="padding:10px 14px;font-size:13.5px;margin-bottom:14px;">
            <span>{{ session('info') }}</span>
        </div>
    @endif

    @if(session('warning'))
        <div class="al" role="alert" style="padding:10px 14px;font-size:13.5px;margin-bottom:14px;">
            <span>{{ session('warning') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="al r" role="alert" style="padding:10px 14px;font-size:13.5px;margin-bottom:14px;">
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <div style="display:flex;flex-direction:column;gap:14px">
        {{-- Nom et Prénom --}}
        <div style="display:flex;flex-direction:column;gap:5px">
            <label for="nameInput" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Nom et Prénom *') }}</label>
            <input 
                id="nameInput"
                type="text" 
                name="name" 
                placeholder="{{ __('Ex :') }} Mohamed Ben Ali" 
                value="{{ old('name') }}" 
                required 
                autocomplete="name"
            >
            @error('name')
                <div style="color:var(--red);font-size:12.5px;font-weight:600;margin-top:2px" role="alert">{{ $message }}</div>
            @enderror
        </div>

        {{-- Numéro de téléphone --}}
        <div style="display:flex;flex-direction:column;gap:5px">
            <label for="phoneInput" style="font-weight:700;font-size:13.5px;color:var(--tx)">{{ __('Numéro de téléphone *') }}</label>
            <div style="display:flex;gap:8px;align-items:center" dir="ltr">
                <span style="padding:10px 14px;background:var(--bg2);border:1.5px solid var(--line);border-radius:14px;font-weight:700;color:var(--tx);font-size:14.5px;display:flex;align-items:center;gap:6px">
                    🇹🇳 +216
                </span>
                <input 
                    id="phoneInput"
                    type="tel" 
                    name="phone" 
                    placeholder="20 123 456" 
                    value="{{ old('phone') }}" 
                    required 
                    inputmode="tel" 
                    autocomplete="tel"
                    style="flex:1"
                >
            </div>
            @error('phone')
                <div style="color:var(--red);font-size:12.5px;font-weight:600;margin-top:2px" role="alert">{{ $message }}</div>
            @enderror
        </div>

        <button class="btn block glow" type="submit" style="margin-top:8px;padding:12px;font-size:15px">
            {{ __('Continuer vers les restaurants') }} {{ app()->getLocale() === 'ar' ? '⬅' : '➔' }}
        </button>
    </div>

    <div style="border-top:1px solid var(--line);padding-top:14px;margin-top:16px;text-align:center">
        <a class="mut" href="{{ route('home') }}" style="font-size:13px;text-decoration:none">
            {{ app()->getLocale() === 'ar' ? '→' : '←' }} {{ __('Retour à l’accueil') }}
        </a>
    </div>
</form>
@endsection
