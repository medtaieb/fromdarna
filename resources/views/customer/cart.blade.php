@extends('layouts.site')
@section('title', 'Panier · FromDarna')

@section('content')
    <x-title title="Votre panier" :sub="$store ? $store->name . ' · un seul restaurant par commande' : 'Panier vide'" />

    @if(session('success'))<div class="flash ok" role="alert">{{ session('success') }}</div>@endif
    @if(session('info'))<div class="flash info" role="alert">{{ session('info') }}</div>@endif
    @if(session('warning'))<div class="flash warn" role="alert">{{ session('warning') }}</div>@endif

    @if($items->isEmpty())
        <x-card>
            <div style="text-align:center;padding:36px">
                <span style="font-size:40px">🛒</span>
                <p class="mut" style="margin-top:12px">Votre panier est vide.</p>
                <x-btn :href="route('feed')" style="margin-top:16px">Voir les restaurants</x-btn>
            </div>
        </x-card>
    @else
        <div class="cols">
            <div class="stack">
                <x-card>
                    <h2>Articles sélectionnés</h2>
                    @foreach($items as $item)
                        <div class="mi" data-line>
                            <div style="flex:1">
                                <h3 style="margin:0">{{ $item->product->name }}</h3>
                                <span class="mut" style="font-size:13px">
                                    {{ \App\Support\Money::tnd($item->unit_price_with_options) }} l'unité
                                </span>
                                @if(!empty($item->options_json))
                                    <div class="mut" style="font-size:12px;margin-top:3px">
                                        @foreach($item->options_json as $opt)
                                            <span class="bd x" style="font-size:11px;margin-right:4px">
                                                + {{ $opt['name'] ?? '' }}
                                                @if(($opt['price_millimes'] ?? 0) > 0)
                                                    (+{{ \App\Support\Money::tnd($opt['price_millimes']) }})
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <div class="row" style="gap:14px;align-items:center;">
                                <form method="POST" action="{{ route('cart.update', $item) }}" class="cart-update-form" style="display:inline-flex;align-items:center;">
                                    @csrf @method('PATCH')
                                    <div class="qty glow" style="display:inline-flex;align-items:center;">
                                        <button type="button" class="btn-cart-minus" aria-label="Diminuer la quantité">−</button>
                                        <input type="number" name="quantity" value="{{ $item->quantity }}" min="0" max="20"
                                            class="cart-qty-val"
                                            style="width:36px;text-align:center;border:none;background:transparent;font-weight:700;font-size:15px;color:inherit;"
                                            readonly>
                                        <button type="button" class="btn-cart-plus" aria-label="Augmenter la quantité">+</button>
                                    </div>
                                </form>

                                <strong data-line-total style="min-width:90px;text-align:right">{{ \App\Support\Money::tnd($item->line_total) }}</strong>

                                <form method="POST" action="{{ route('cart.remove', $item) }}" class="cart-remove-form">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn ghost sm" aria-label="Supprimer" onclick="return confirm('Retirer cet article du panier ?')">🗑</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </x-card>

                <x-card>
                    <h3>🎟️ Code promo</h3>
                    @if(!empty($promo))
                        <div class="al g" style="display:flex;justify-content:space-between;align-items:center;gap:10px">
                            <span>Code <strong>{{ $promo->code }}</strong> appliqué ({{ $promo->summaryLabel() }} · −{{ \App\Support\Money::tnd($discount) }})</span>
                            <form method="POST" action="{{ route('cart.promo.remove') }}">
                                @csrf
                                <button type="submit" class="btn ghost sm">Retirer</button>
                            </form>
                        </div>
                    @else
                        <form method="POST" action="{{ route('cart.promo.apply') }}" style="display:flex;gap:8px;align-items:center">
                            @csrf
                            <input type="text" name="code" placeholder="Ex: BIENVENUE10" style="flex:1;text-transform:uppercase" required>
                            <button type="submit" class="btn olive sm">Appliquer</button>
                        </form>
                        @if(!empty($promoError))
                            <p class="mut" style="color:#C41317;font-size:12.5px;margin:6px 0 0">{{ $promoError }}</p>
                        @endif
                    @endif
                </x-card>
            </div>

            <x-card>
                <h2>Résumé de la commande</h2>
                <div class="sum"><span>Sous-total</span><span data-total>{{ \App\Support\Money::tnd($subtotal) }}</span></div>
                <div class="sum"><span>Livraison estimée</span><span>{{ \App\Support\Money::tnd($fee) }}</span></div>
                @if(($discount ?? 0) > 0)
                    <div class="sum" style="color:#2E7D32"><span>Remise ({{ $promo?->code }})</span><span>− {{ \App\Support\Money::tnd($discount) }}</span></div>
                @endif
                <div class="sum t"><span>Total estimé</span><span data-grand data-fee="{{ $fee }}">{{ \App\Support\Money::tnd($total) }}</span></div>
                <p class="mut" style="font-size:12.5px">
                    Vous pourrez choisir l'horaire (immédiat / programmé) ou le retrait sur place (0 TND de livraison) à l'étape suivante.
                </p>
                @if($store && $store->min_order_millimes > 0 && $subtotal < $store->min_order_millimes)
                    <p class="mut" style="color:#C41317;font-weight:700">
                        ⚠️ Commande minimum chez {{ $store->name }} : {{ \App\Support\Money::tnd($store->min_order_millimes) }}
                    </p>
                @endif
                <x-btn :href="route('checkout')" block class="glow grad-animate">Continuer vers la livraison →</x-btn>
                <a href="{{ route('store', $store->id) }}" class="btn ghost sm block" style="margin-top:8px">+ Ajouter d'autres articles</a>
                <form method="POST" action="{{ route('cart.clear') }}" style="margin-top:8px">
                    @csrf
                    <button type="submit" class="btn ghost sm block">Vider le panier</button>
                </form>
            </x-card>
        </div>
    @endif
@endsection
