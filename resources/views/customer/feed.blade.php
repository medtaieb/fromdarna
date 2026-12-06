@extends('layouts.site')
@section('title', 'Restaurants · FromDarna' . ($activeZone ? ' ' . $activeZone->name : ''))

@section('content')
<x-title :title="$activeZone ? 'Restaurants à ' . $activeZone->name : 'Découvrir les restaurants'" sub="Recherchez par nom, spécialité, tarif, temps de livraison ou note des clients.">
    <x-slot name="actions">
        @if($activeZone)
            <span class="bd g">📍 {{ $activeZone->name }} · Zone active</span>
        @else
            <span class="bd g">📍 Toutes les zones</span>
        @endif
    </x-slot>
</x-title>

{{-- ── Barre de recherche & Tri (Phase 2) ─────────────── --}}
<x-card style="margin-bottom:14px">
    <form method="GET" action="{{ route('feed') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        @if($zoneSlug)<input type="hidden" name="zone" value="{{ $zoneSlug }}">@endif
        @if($category && $category !== 'all')<input type="hidden" name="category" value="{{ $category }}">@endif

        <input
            type="search"
            name="q"
            value="{{ $search ?? '' }}"
            placeholder="🔍 Rechercher un restaurant, pizza, couscous, grillades..."
            style="flex:2;min-width:220px"
        >

        <select name="sort" aria-label="Trier par" style="flex:1;min-width:170px">
            <option value="recommended" {{ ($sort ?? 'recommended') === 'recommended' ? 'selected' : '' }}>⭐ Recommandés</option>
            <option value="rating" {{ ($sort ?? '') === 'rating' ? 'selected' : '' }}>★ Mieux notés</option>
            <option value="eta" {{ ($sort ?? '') === 'eta' ? 'selected' : '' }}>⏱️ Plus rapides</option>
            <option value="fee" {{ ($sort ?? '') === 'fee' ? 'selected' : '' }}>🛵 Livraison moins chère</option>
            <option value="distance" {{ ($sort ?? '') === 'distance' ? 'selected' : '' }}>📍 Plus proches</option>
        </select>

        <label class="ck" style="margin:0;white-space:nowrap">
            <input type="checkbox" name="open" value="1" {{ !empty($openOnly) ? 'checked' : '' }}>
            <span>Ouverts uniquement</span>
        </label>

        <button class="btn sm olive" type="submit">Filtrer</button>
        @if(!empty($search) || !empty($openOnly) || ($sort ?? 'recommended') !== 'recommended')
            <a href="{{ route('feed', array_filter(['zone' => $zoneSlug, 'category' => $category !== 'all' ? $category : null])) }}" class="btn ghost sm">Réinitialiser</a>
        @endif
    </form>
</x-card>

{{-- ── Sélection de zone ────────────────────────────── --}}
<div class="chips" role="group" aria-label="Zones de livraison">
    <a class="chip {{ !$zoneSlug ? 'on glow' : '' }}" href="{{ route('feed', array_filter(['category' => $category !== 'all' ? $category : null, 'q' => $search ?: null, 'sort' => $sort !== 'recommended' ? $sort : null, 'open' => $openOnly ? 1 : null])) }}">
        🗺️ Toutes les zones
    </a>
    @foreach($zones as $zone)
        <a class="chip {{ $zoneSlug === $zone->slug ? 'on glow-brand grad-animate' : '' }}" href="{{ route('feed', array_filter(['zone' => $zone->slug, 'category' => $category !== 'all' ? $category : null, 'q' => $search ?: null, 'sort' => $sort !== 'recommended' ? $sort : null, 'open' => $openOnly ? 1 : null])) }}">
            {{ $zone->name }}
        </a>
    @endforeach
</div>

{{-- ── Catégories de commerces ──────────────────────── --}}
<div class="chips" role="group" aria-label="Catégories de commerces" style="margin-top:6px">
    <a class="chip {{ ($category ?? 'all') === 'all' ? 'on' : '' }}" href="{{ route('feed', array_filter(['zone' => $zoneSlug, 'q' => $search ?: null, 'sort' => $sort !== 'recommended' ? $sort : null])) }}">
        Tous ({{ $stores->count() }})
    </a>
    <a class="chip {{ ($category ?? '') === 'restaurants' ? 'on' : '' }}" href="{{ route('feed', array_filter(['category' => 'restaurants', 'zone' => $zoneSlug, 'q' => $search ?: null, 'sort' => $sort !== 'recommended' ? $sort : null])) }}">
        🍲 Cuisine Tunisienne & Grillades
    </a>
    <a class="chip {{ ($category ?? '') === 'pizza' ? 'on' : '' }}" href="{{ route('feed', array_filter(['category' => 'pizza', 'zone' => $zoneSlug, 'q' => $search ?: null, 'sort' => $sort !== 'recommended' ? $sort : null])) }}">
        🍕 Pizza & Fast-Food
    </a>
    <a class="chip {{ ($category ?? '') === 'patisseries' ? 'on' : '' }}" href="{{ route('feed', array_filter(['category' => 'patisseries', 'zone' => $zoneSlug, 'q' => $search ?: null, 'sort' => $sort !== 'recommended' ? $sort : null])) }}">
        🥐 Pâtisseries & Douceurs
    </a>
    <a class="chip {{ ($category ?? '') === 'cafes' ? 'on' : '' }}" href="{{ route('feed', array_filter(['category' => 'cafes', 'zone' => $zoneSlug, 'q' => $search ?: null, 'sort' => $sort !== 'recommended' ? $sort : null])) }}">
        ☕ Cafés & Petits-déjeuners
    </a>
</div>

{{-- ── Grille de restaurants ────────────────────────── --}}
<div class="grid g3 fade-in">
    @forelse ($stores as $store)
        <x-store-card :store="$store" :isFavorite="in_array($store->id, $favoriteStoreIds ?? [])" />
    @empty
        <div style="grid-column:1/-1;text-align:center;padding:36px;border:1.5px dashed var(--line);border-radius:20px">
            <span style="font-size:32px">🔍</span>
            <p class="mut" style="margin-top:8px">Aucun établissement trouvé pour ces critères.</p>
            <a href="{{ route('feed') }}" class="btn ghost sm">Afficher tous les restaurants</a>
        </div>
    @endforelse
</div>
@endsection
