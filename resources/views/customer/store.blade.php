@extends('layouts.site')

@section('title', $store->name . ' · FromDarna')

@section('content')
    <x-title :title="$store->emoji . ' ' . $store->name" :sub="$store->kind . ' · ⏱️ ≈ ' . $store->eta . ' ' . __('min') . ' · 🕒 ' . ($store->opening_time ?? '09:00') . '–' . ($store->closing_time ?? '23:30')">
        <x-slot name="actions">
            <span class="bd" style="background:#FFF7DF;color:#7B5300;font-weight:700">
                ★ {{ number_format((float) $store->rating_avg, 1) }} ({{ $store->reviews_count ?? 0 }} {{ __('avis') }})
            </span>
            @if ($store->is_open)
                <x-badge type="g">{{ __('Ouvert') }}</x-badge>
            @else
                <x-badge type="x">{{ __('Fermé (Commande programmable)') }}</x-badge>
            @endif
            @auth
                <form method="POST" action="{{ route('favorites.store.toggle', $store) }}" style="display:inline">
                    @csrf
                    <button type="submit" class="btn ghost sm">
                        {{ $isFavoriteStore ? '❤️ ' . __('En favoris') : '🤍 ' . __('Ajouter aux favoris') }}
                    </button>
                </form>
            @endauth
        </x-slot>
    </x-title>

    <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:14px;font-size:13px" class="mut">
        <span>📍 {{ $store->zone?->localized_name ?? 'Cap Bon' }} · {{ $store->address }}</span>
        <span>🛵 {{ __('Livraison') }} : <strong>{{ \App\Support\Money::tnd($store->zone?->delivery_fee_millimes ?? 3000) }}</strong></span>
        @if($store->min_order_millimes > 0)
            <span>💵 {{ __('Min. commande') }} : <strong>{{ \App\Support\Money::tnd($store->min_order_millimes) }}</strong></span>
        @endif
        @if($store->allows_takeaway)
            <span>🛍️ {{ __('À emporter disponible') }}</span>
        @endif
    </div>

    @if($store->promoCodes && $store->promoCodes->isNotEmpty())
        <div class="al g" style="margin-bottom:14px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <span>🎟️ <strong>{{ __('Promos actives :') }}</strong></span>
            @foreach($store->promoCodes as $pc)
                <span class="bd g">{{ __('Code') }} <b>{{ $pc->code }}</b> ({{ $pc->summaryLabel() }})</span>
            @endforeach
        </div>
    @endif

    @if(!$store->is_open)
        <div class="al" style="margin-bottom:14px;background:#FFF8EA;border-inline-start:4px solid var(--accent)">
            <span>🕒 <strong>{{ __('Ce restaurant est actuellement fermé') }}</strong> ({{ __('horaires') }} : {{ $store->opening_time ?? '09:00' }} – {{ $store->closing_time ?? '23:30' }}). {{ __('Vous pouvez consulter le menu et programmer votre commande pour un créneau d\'ouverture.') }}</span>
        </div>
    @endif

    <x-card>
        @if(session('success'))
            <div class="flash ok" role="alert" style="margin-bottom:16px;">{{ session('success') }}</div>
        @endif
        @if(session('info'))
            <div class="flash info" role="alert" style="margin-bottom:16px;">{{ session('info') }}</div>
        @endif
        @if(session('warning'))
            <div class="flash warn" role="alert" style="margin-bottom:16px;">{{ session('warning') }}</div>
        @endif

        @forelse ($store->categories as $category)
            <h2>{{ $category->name }}</h2>
            @foreach ($category->products as $item)
                @php
                    $hasPromo = $item->hasActivePromo();
                    $effPrice = $item->effectivePriceMillimes();
                    $isFavProd = in_array($item->id, $favoriteProductIds ?? []);
                @endphp
                <div class="mi" style="align-items:flex-start;gap:14px">
                    <div style="flex:1">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                            <h3 style="margin:0">{{ $item->name }}</h3>
                            @if($hasPromo)
                                <span class="bd r" style="font-size:11px">🔥 {{ __('PROMO') }}</span>
                            @endif
                            @auth
                                <form method="POST" action="{{ route('favorites.product.toggle', $item) }}" style="display:inline">
                                    @csrf
                                    <button type="submit" style="border:none;background:transparent;cursor:pointer;font-size:14px" title="{{ __('Favori') }}">
                                        {{ $isFavProd ? '❤️' : '🤍' }}
                                    </button>
                                </form>
                            @endauth
                        </div>
                        @if ($item->description)
                            <div class="mut">{{ $item->description }}</div>
                        @endif
                        <div style="margin-top:4px">
                            @if($hasPromo)
                                <span class="mut" style="text-decoration:line-through;margin-inline-end:6px">{{ \App\Support\Money::tnd($item->price_millimes) }}</span>
                                <strong style="color:#C41317">{{ \App\Support\Money::tnd($effPrice) }}</strong>
                            @else
                                <strong>{{ \App\Support\Money::tnd($item->price_millimes) }}</strong>
                            @endif
                        </div>
                    </div>

                    @if ($item->is_available && ($store->is_open || $store->allows_scheduled))
                        <form method="POST" action="{{ route('cart.add') }}" class="add-to-cart-form" style="display:flex;flex-direction:column;align-items:flex-end;gap:8px;">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $item->id }}">

                            @if ($item->options && $item->options->where('is_available', true)->count())
                                <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;font-size:12px">
                                    @foreach ($item->options->where('is_available', true) as $opt)
                                        <label style="display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border:1px solid var(--line);border-radius:8px;background:var(--bg2);cursor:pointer">
                                            <input type="checkbox" name="options[]" value="{{ $opt->id }}">
                                            <span>{{ $opt->name }}@if($opt->price_millimes > 0) (+{{ \App\Support\Money::tnd($opt->price_millimes) }})@endif</span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif

                            <div style="display:flex;align-items:center;gap:10px;">
                                <div class="qty glow" style="display:inline-flex;align-items:center;">
                                    <button type="button" class="btn-step-minus" aria-label="{{ __('Diminuer la quantité') }}">−</button>
                                    <input type="number" name="quantity" value="1" min="1" max="20" class="qty-input"
                                        style="width:36px;text-align:center;border:none;background:transparent;font-weight:700;font-size:15px;color:inherit;"
                                        readonly>
                                    <button type="button" class="btn-step-plus" aria-label="{{ __('Augmenter la quantité') }}">+</button>
                                </div>
                                <button type="submit" class="btn olive sm glow btn-add-cart"
                                    style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;white-space:nowrap;">
                                    <span class="btn-label">＋ {{ __('Commander') }}</span>
                                </button>
                            </div>
                        </form>
                    @else
                        <x-badge type="x">{{ __('Indisponible') }}</x-badge>
                    @endif
                </div>
            @endforeach
        @empty
            <p class="mut">{{ __('Le menu de ce restaurant n\'a pas encore été ajouté.') }}</p>
        @endforelse
    </x-card>

    {{-- ── Avis & Évaluations Clients ── --}}
    <x-card style="margin-top:16px">
        <h2>⭐ {{ __('Avis clients') }} ({{ $store->reviews->count() }})</h2>
        @forelse($store->reviews->take(8) as $rev)
            <div style="padding:10px 0;border-bottom:1px solid var(--line);font-size:13.5px">
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <strong>{{ $rev->user?->name ?? __('Client') }} · ★ {{ $rev->store_rating }}/5</strong>
                    <span class="mut" style="font-size:12px">{{ $rev->created_at->format('d/m/Y') }}</span>
                </div>
                @if($rev->comment)
                    <p style="margin:4px 0 0">{{ $rev->comment }}</p>
                @endif
                @if($rev->photo_path)
                    <img src="{{ asset('storage/' . $rev->photo_path) }}" alt="{{ __('Photo avis') }}" style="max-width:140px;border-radius:8px;margin-top:6px">
                @endif
            </div>
        @empty
            <p class="mut">{{ __('Aucun avis publié pour le moment. Commandez et laissez la première note !') }}</p>
        @endforelse
    </x-card>

    <a class="cbar grad-animate" id="cbar" href="{{ route('cart') }}" style="{{ ($cartCount ?? 0) > 0 ? 'display:flex;' : 'display:none;' }}">
        <span>🛒 <span data-count>{{ $cartCount ?? 0 }}</span> {{ __('article(s)') }}</span>
        <span>{{ __('Voir le panier') }} · <span data-total>{{ \App\Support\Money::tnd($cartTotal ?? 0) }}</span> →</span>
    </a>
@endsection
