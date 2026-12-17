@extends('layouts.portal')
@section('role', 'partner')
@section('title', 'Gestion du Menu · ' . ($store->name ?? 'Restaurant'))

@section('content')
<x-title :title="'Menu & Carte · ' . ($store->name ?? 'Mon Restaurant')" sub="Ajoutez vos plats, organisez vos catégories et gérez les ruptures de stock en temps réel">
    <x-slot name="actions">
        <form method="POST" action="{{ route('partner.store.toggle', $store) }}" style="display:inline">
            @csrf
            <button class="sw glow" type="submit"
                    aria-pressed="{{ $store->is_open ? 'true' : 'false' }}"
                    data-on="Prend des commandes" data-off="En pause">
                <i></i><span class="lbl">{{ $store->is_open ? 'Prend des commandes' : 'En pause' }}</span>
            </button>
        </form>
    </x-slot>
</x-title>

@if (session('success'))
    <div class="al g mb">
        <span>✓ {{ session('success') }}</span>
    </div>
@endif

@if (session('info'))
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

{{-- ── PARAMÈTRES RESTAURANT & CODES PROMO ── --}}
<div class="cols mb">
    <x-card>
        <h2>🕒 Horaires & Modes de commande</h2>
        <form method="POST" action="{{ route('partner.store.settings') }}" class="stack" style="gap:10px">
            @csrf
            <div class="grid g3">
                <label class="f" style="font-size:0.85rem">Ouverture <input type="time" name="opening_time" value="{{ $store->opening_time ?? '09:00' }}" required></label>
                <label class="f" style="font-size:0.85rem">Fermeture <input type="time" name="closing_time" value="{{ $store->closing_time ?? '23:30' }}" required></label>
                <label class="f" style="font-size:0.85rem">Min. commande (TND) <input type="number" step="0.1" min="0" name="min_order_tnd" value="{{ number_format(($store->min_order_millimes ?? 0) / 1000, 3, '.', '') }}"></label>
            </div>
            <div style="display:flex;gap:14px;flex-wrap:wrap">
                <label class="ck"><input type="checkbox" name="allows_takeaway" value="1" {{ $store->allows_takeaway ? 'checked' : '' }}><span>🛍️ À emporter (Click & Collect)</span></label>
                <label class="ck"><input type="checkbox" name="allows_scheduled" value="1" {{ $store->allows_scheduled ? 'checked' : '' }}><span>📅 Commandes programmées</span></label>
            </div>
            <button type="submit" class="btn sm olive" style="align-self:flex-start">Enregistrer les paramètres</button>
        </form>
    </x-card>

    <x-card>
        <h2>🎟️ Codes promo du restaurant</h2>
        <form method="POST" action="{{ route('partner.promos.store') }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:flex-end;margin-bottom:10px">
            @csrf
            <input type="text" name="code" placeholder="Code (ex: DARNA15)" required style="width:130px;text-transform:uppercase">
            <select name="type" style="width:130px">
                <option value="percent">% Réduction</option>
                <option value="fixed">Montant fixe (TND)</option>
                <option value="free_delivery">Livraison gratuite</option>
            </select>
            <input type="number" step="0.1" min="0" name="value" value="10" placeholder="Valeur" required style="width:80px">
            <input type="number" step="0.1" min="0" name="min_order_tnd" placeholder="Min. TND" style="width:85px">
            <button type="submit" class="btn sm olive">+ Créer</button>
        </form>
        @if(isset($promos) && $promos->isNotEmpty())
            <div style="display:flex;flex-direction:column;gap:6px">
                @foreach($promos as $pr)
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 10px;background:var(--bg2);border-radius:8px;font-size:12.5px">
                        <span><strong>{{ $pr->code }}</strong> · {{ $pr->summaryLabel() }} ({{ $pr->used_count }} util.)</span>
                        <form method="POST" action="{{ route('partner.promos.toggle', $pr) }}">
                            @csrf
                            <button type="submit" class="btn sm {{ $pr->is_active ? 'olive' : 'ghost' }}">{{ $pr->is_active ? 'Actif' : 'Inactif' }}</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>
</div>

{{-- ── FORMULAIRES : AJOUTER CATÉGORIE & AJOUTER PLAT ── --}}
<div class="cols mb">
    {{-- Formulaire 1 : Ajouter une catégorie --}}
    <x-card>
        <h2>📁 Créer une catégorie</h2>
        <form method="POST" action="{{ route('partner.categories.store') }}">
            @csrf
            <div style="display:flex;gap:8px;align-items:flex-end;">
                <div style="flex:1;">
                    <label style="font-size:0.85rem;font-weight:600;display:block;margin-bottom:4px;">Nom de la catégorie *</label>
                    <input type="text" name="name" placeholder="Ex: Plats Tunisiens, Pizze, Desserts..." required style="width:100%;">
                </div>
                <button type="submit" class="btn olive" style="white-space:nowrap;">+ Ajouter</button>
            </div>
        </form>
    </x-card>

    {{-- Formulaire 2 : Ajouter un plat --}}
    <x-card>
        <h2>🍲 Ajouter un nouveau plat au menu</h2>
        @if($store->categories->isEmpty())
            <p class="mut" style="font-size:0.9rem;">
                👉 Veuillez d'abord créer au moins une catégorie (ci-contre) avant d'ajouter des plats.
            </p>
        @else
            <form method="POST" action="{{ route('partner.products.store') }}">
                @csrf
                <div class="grid g2" style="margin-bottom:8px;">
                    <div>
                        <label style="font-size:0.85rem;font-weight:600;display:block;margin-bottom:4px;">Nom du plat *</label>
                        <input type="text" name="name" placeholder="Ex: Couscous Agneau, Ojja Merguez..." required style="width:100%;">
                    </div>
                    <div>
                        <label style="font-size:0.85rem;font-weight:600;display:block;margin-bottom:4px;">Catégorie *</label>
                        <select name="category_id" required style="width:100%;">
                            @foreach($store->categories as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid g2" style="margin-bottom:8px;">
                    <div>
                        <label style="font-size:0.85rem;font-weight:600;display:block;margin-bottom:4px;">Prix en TND (Dinar) *</label>
                        <input type="number" name="price_tnd" step="0.1" min="0.1" placeholder="Ex: 12.500" required style="width:100%;">
                    </div>
                    <div>
                        <label style="font-size:0.85rem;font-weight:600;display:block;margin-bottom:4px;">Description (ingrédients)</label>
                        <input type="text" name="description" placeholder="Sauce tomate, piments, salade méchouia..." style="width:100%;">
                    </div>
                </div>

                <div class="grid g3" style="margin-bottom:8px;">
                    <div>
                        <label style="font-size:0.85rem;font-weight:600;display:block;margin-bottom:4px;">Prix promo (TND, opt.)</label>
                        <input type="number" name="promo_price_tnd" step="0.1" min="0.1" placeholder="Ex: 9.900" style="width:100%;">
                    </div>
                    <div>
                        <label style="font-size:0.85rem;font-weight:600;display:block;margin-bottom:4px;">Début promo</label>
                        <input type="datetime-local" name="promo_starts_at" style="width:100%;">
                    </div>
                    <div>
                        <label style="font-size:0.85rem;font-weight:600;display:block;margin-bottom:4px;">Fin promo</label>
                        <input type="datetime-local" name="promo_ends_at" style="width:100%;">
                    </div>
                </div>

                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;">
                    <label class="ck" style="font-size:0.85rem;">
                        <input type="checkbox" name="is_available" value="1" checked>
                        Disponible immédiatement pour les clients
                    </label>
                    <button type="submit" class="btn olive glow">+ Enregistrer le plat</button>
                </div>
            </form>
        @endif
    </x-card>
</div>

{{-- ── AFFICHAGE DU MENU COMPLET DU RESTAURANT ── --}}
@forelse ($store->categories as $category)
    <x-card style="margin-bottom:18px;">
        <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--line);padding-bottom:10px;margin-bottom:14px;">
            <h2 style="margin:0;color:var(--olive);">
                📁 {{ $category->name }} ({{ $category->products->count() }} plat{{ $category->products->count() > 1 ? 's' : '' }})
            </h2>
            <form method="POST" action="{{ route('partner.categories.destroy', $category->id) }}" onsubmit="return confirm('Supprimer cette catégorie et tous les plats associés ?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn ghost sm" style="color:#C41317;font-size:0.75rem;" title="Supprimer la catégorie">
                    🗑️ Supprimer catégorie
                </button>
            </form>
        </div>

        @if($category->products->isNotEmpty())
            <div style="display:flex;flex-direction:column;gap:12px;">
                @foreach ($category->products as $item)
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 14px;background:var(--bg2, #FAF8F5);border-radius:12px;flex-wrap:wrap;gap:10px;">
                        <div style="flex:2;min-width:220px;">
                            <div style="display:flex;align-items:center;gap:8px;">
                                <strong style="font-size:1.05rem;">{{ $item->name }}</strong>
                                @if($item->hasActivePromo())
                                    <span class="mut" style="text-decoration:line-through;font-size:0.85rem">{{ \App\Support\Money::tnd($item->price_millimes) }}</span>
                                    <span class="bd r" style="font-size:0.9rem;font-weight:700;">🔥 {{ \App\Support\Money::tnd($item->promo_price_millimes) }}</span>
                                @else
                                    <span class="bd g" style="font-size:0.9rem;font-weight:700;">
                                        {{ \App\Support\Money::tnd($item->price_millimes) }}
                                    </span>
                                @endif
                            </div>
                            @if ($item->description)
                                <div class="mut" style="font-size:0.85rem;margin-top:2px;">{{ $item->description }}</div>
                            @endif
                        </div>

                        <div style="display:flex;align-items:center;gap:10px;">
                            {{-- Bouton bascule disponibilité --}}
                            <form method="POST" action="{{ route('partner.products.toggle', $item) }}">
                                @csrf
                                <button class="sw glow" type="submit"
                                        aria-pressed="{{ $item->is_available ? 'true' : 'false' }}"
                                        data-on="Disponible" data-off="En rupture">
                                    <i></i><span class="lbl">{{ $item->is_available ? 'Disponible' : 'En rupture' }}</span>
                                </button>
                            </form>

                            {{-- Formulaire modal/inline édition rapide --}}
                            <details style="position:relative;">
                                <summary class="btn ghost sm" style="padding:4px 8px;font-size:0.8rem;cursor:pointer;">✏️ Modifier</summary>
                                <div style="position:absolute;right:0;top:100%;background:#FFFDF9;border:1.5px solid var(--line);border-radius:12px;padding:16px;box-shadow:0 8px 24px rgba(0,0,0,0.12);z-index:50;width:min(320px, 86vw);max-width:100%;margin-top:6px;">
                                    <form method="POST" action="{{ route('partner.products.update', $item->id) }}">
                                        @csrf
                                        <div style="margin-bottom:8px;">
                                            <label style="font-size:0.8rem;font-weight:700;">Nom :</label>
                                            <input type="text" name="name" value="{{ $item->name }}" required style="width:100%;">
                                        </div>
                                        <div style="margin-bottom:8px;">
                                            <label style="font-size:0.8rem;font-weight:700;">Prix TND :</label>
                                            <input type="number" name="price_tnd" step="0.1" value="{{ $item->price_millimes / 1000 }}" required style="width:100%;">
                                        </div>
                                        <div style="margin-bottom:8px;">
                                            <label style="font-size:0.8rem;font-weight:700;">Catégorie :</label>
                                            <select name="category_id" required style="width:100%;">
                                                @foreach($store->categories as $cOpt)
                                                    <option value="{{ $cOpt->id }}" {{ $item->category_id == $cOpt->id ? 'selected' : '' }}>{{ $cOpt->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div style="margin-bottom:10px;">
                                            <label style="font-size:0.8rem;font-weight:700;">Description :</label>
                                            <input type="text" name="description" value="{{ $item->description }}" style="width:100%;">
                                        </div>
                                        <button type="submit" class="btn olive sm block">Enregistrer</button>
                                    </form>
                                </div>
                            </details>

                            {{-- Bouton suppression --}}
                            <form method="POST" action="{{ route('partner.products.destroy', $item->id) }}" onsubmit="return confirm('Supprimer définitivement le plat « {{ addslashes($item->name) }} » ?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn ghost sm" style="color:#C41317;padding:4px 8px;font-size:0.8rem;" title="Supprimer ce plat">
                                    🗑️
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p class="mut" style="padding:14px 0;margin:0;">Aucun plat dans cette catégorie. Utilisez le formulaire en haut pour ajouter vos spécialités.</p>
        @endif
    </x-card>
@empty
    <x-card style="text-align:center;padding:36px 16px;">
        <div style="font-size:2.5rem;margin-bottom:8px;">🍽️</div>
        <h2>Votre menu est actuellement vide</h2>
        <p class="mut" style="max-width:500px;margin:0 auto 16px auto;">
            Créez vos premières catégories (ex: <i>Plats chauds</i>, <i>Sandwichs</i>, <i>Desserts</i>) puis ajoutez vos plats avec leurs prix. Ils seront instantanément visibles par les clients sur l'application.
        </p>
    </x-card>
@endforelse
@endsection
