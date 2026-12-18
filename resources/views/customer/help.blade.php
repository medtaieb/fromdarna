@extends('layouts.site')
@section('title', __('Aide & Réclamations') . ' · FromDarna')

@section('content')
<x-title :title="__('Service client & Réclamations')" :sub="__('Un souci avec une commande ? Ouvrez une réclamation et suivez son traitement par notre équipe.')" />

@if(session('success'))<div class="flash ok" role="alert">{{ session('success') }}</div>@endif
@if(session('info'))<div class="flash info" role="alert">{{ session('info') }}</div>@endif
@if($errors->any())
    <div class="flash warn" role="alert">
        <ul style="margin:0;padding-inline-start:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<div class="cols">
    <div class="stack">
        <x-card>
            <h2>📩 {{ __('Ouvrir une réclamation') }}</h2>
            @auth
                @if($orders->isNotEmpty())
                    <form method="POST" action="{{ route('complaints.store') }}" enctype="multipart/form-data" class="stack" style="gap:10px">
                        @csrf
                        <label class="f">
                            {{ __('Commande concernée *') }}
                            <select name="order_id" required>
                                @foreach($orders as $ord)
                                    <option value="{{ $ord->id }}">#{{ $ord->ref }} · {{ $ord->store?->name }} ({{ \App\Support\Money::tnd($ord->total_millimes) }})</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="f">
                            {{ __('Type de problème *') }}
                            <select name="type" required>
                                @foreach(\App\Models\CustomerComplaint::TYPES as $key => $label)
                                    <option value="{{ $key }}">{{ __($label) }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="f">
                            {{ __('Détails *') }}
                            <textarea name="description" rows="3" placeholder="{{ __('Expliquez le problème rencontré...') }}" required>{{ old('description') }}</textarea>
                        </label>

                        <label class="f">
                            {{ __('Photo justificative (optionnel)') }}
                            <input type="file" name="photo" accept="image/*">
                        </label>

                        <button type="submit" class="btn block glow">{{ __('Envoyer ma réclamation') }}</button>
                    </form>
                @else
                    <p class="mut">{{ __('Vous n\'avez pas encore passé de commande.') }}</p>
                @endif
            @else
                <p class="mut">{{ __('Connectez-vous pour ouvrir une réclamation liée à l\'une de vos commandes.') }}</p>
                <x-btn :href="route('login')">{{ __('Se connecter') }}</x-btn>
            @endauth
        </x-card>

        <x-card>
            <h2>❓ {{ __('Questions fréquentes') }}</h2>
            @foreach ([['Retard de plus de 20 min', 'Geste commercial possible, validé par l’administration Ops.'], ['Article manquant ou différent', 'Remboursement ou avoir validé et tracé sur la commande.'], ['Annulation de commande', 'Possible depuis « Mes commandes » tant que le livreur n’a pas récupéré le repas.'], ['Assistance directe', 'Service client Cap Bon joignable au 72 000 000.']] as [$q, $a])
                <details style="padding:8px 0;border-bottom:1px solid var(--line)">
                    <summary style="cursor:pointer;font-weight:700">{{ __($q) }}</summary>
                    <p class="mut" style="margin:6px 0 0">{{ __($a) }}</p>
                </details>
            @endforeach
        </x-card>
    </div>

    <x-card>
        <h2>📋 {{ __('Mes réclamations') }} ({{ $complaints->count() }})</h2>
        @forelse($complaints as $comp)
            <div style="padding:12px;border:1px solid var(--line);border-radius:12px;margin-bottom:10px;background:{{ $comp->status === 'open' ? '#FFF8F6' : '#F6FAF3' }}">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
                    <strong>#{{ $comp->order?->ref }} · {{ $comp->typeLabel() }}</strong>
                    <x-badge :type="$comp->status === 'open' ? 'r' : 'g'">
                        {{ $comp->status === 'refunded' ? __('Remboursée') : ($comp->status === 'resolved' ? __('Résolue') : __('En cours')) }}
                    </x-badge>
                </div>
                <p style="margin:6px 0;font-size:13.5px">{{ $comp->description }}</p>
                @if($comp->photo_path)
                    <a href="{{ asset('storage/' . $comp->photo_path) }}" target="_blank" style="font-size:12px;color:var(--rust)">📷 {{ __('Voir pièce jointe') }}</a>
                @endif
                @if($comp->admin_response)
                    <div style="margin-top:8px;padding:8px 10px;background:#fff;border-radius:8px;font-size:13px;border-inline-start:3px solid var(--olive)">
                        <b>{{ __('Réponse FromDarna :') }}</b> {{ $comp->admin_response }}
                        @if($comp->refund_millimes > 0)
                            <div style="color:#2E7D32;font-weight:700;margin-top:4px">
                                💰 {{ __('Remboursement accordé :') }} {{ \App\Support\Money::tnd($comp->refund_millimes) }}
                            </div>
                        @endif
                    </div>
                @endif
                <div class="mut" style="font-size:11.5px;margin-top:6px">{{ __('Ouverte le') }} {{ $comp->created_at->format('d/m/Y H:i') }}</div>
            </div>
        @empty
            <p class="mut">{{ __('Aucune réclamation enregistrée.') }}</p>
        @endforelse
    </x-card>
</div>
@endsection
