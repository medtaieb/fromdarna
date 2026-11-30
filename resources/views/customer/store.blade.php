@extends('layouts.site')

@section('title', $store->name . ' · FromDarna')

@section('content')
<x-title :title="$store->name" :sub="$store->kind . ' · prêt en ≈ ' . $store->eta . ' min'">
    <x-slot name="actions">
        @if ($store->is_open)<x-badge type="g">Ouvert</x-badge>@else<x-badge type="x">Fermé pour le moment</x-badge>@endif
    </x-slot>
</x-title>

<x-card>
    @if(session('success'))<div class="flash ok" role="alert" style="margin-bottom:16px;">{{ session('success') }}</div>@endif
    @if(session('info'))<div class="flash info" role="alert" style="margin-bottom:16px;">{{ session('info') }}</div>@endif
    @if(session('warning'))<div class="flash warn" role="alert" style="margin-bottom:16px;">{{ session('warning') }}</div>@endif

    @forelse ($store->categories as $category)
        <h2>{{ $category->name }}</h2>
        @foreach ($category->products as $item)
            <div class="mi">
                <div>
                    <h3>{{ $item->name }}</h3>
                    @if ($item->description)<div class="mut">{{ $item->description }}</div>@endif
                    <strong>{{ \App\Support\Money::tnd($item->price_millimes) }}</strong>

                    {{-- Options du produit --}}
                    @if ($item->options && $item->options->count())
                        <div class="mut" style="margin-top:4px;font-size:0.85em">
                            @foreach ($item->options as $opt)
                                <span>
                                    {{ $opt->is_required ? '⚙️' : '+' }}
                                    {{ $opt->name }}
                                    @if ($opt->price_millimes > 0)
                                        (+{{ \App\Support\Money::tnd($opt->price_millimes) }})
                                    @endif
                                    @if (!$opt->is_available)
                                        <em style="color:var(--r)">· indisponible</em>
                                    @endif
                                </span>
                                @if (!$loop->last) · @endif
                            @endforeach
                        </div>
                    @endif
                </div>
                @if ($item->is_available && $store->is_open)
                    <form method="POST" action="{{ route('cart.add') }}" class="add-to-cart-form" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end;">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $item->id }}">
                        <div class="qty" style="display:inline-flex;align-items:center;gap:8px;">
                            <button type="button" class="btn-step-minus" aria-label="Diminuer la quantité">−</button>
                            <span class="qty-display" style="min-width:24px;text-align:center;font-weight:700;font-size:16px;color:var(--ink, #1F1B18);">1</span>
                            <input type="hidden" name="quantity" value="1" class="qty-input">
                            <button type="button" class="btn-step-plus" aria-label="Augmenter la quantité">+</button>
                        </div>
                        <button type="submit" class="btn olive sm btn-add-cart" style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;white-space:nowrap;">
                            <span class="btn-label">＋ Commander</span>
                        </button>
                    </form>
                @else
                    <x-badge type="x">Indisponible</x-badge>
                @endif
            </div>
        @endforeach
    @empty
        <p class="mut">Le menu de ce restaurant n'a pas encore été ajouté.</p>
    @endforelse
</x-card>

<a class="cbar grad-animate" id="cbar" href="{{ route('cart') }}" style="{{ ($cartCount ?? 0) > 0 ? 'display:flex;' : 'display:none;' }}">
    <span>🛒 <span data-count>{{ $cartCount ?? 0 }}</span> article(s)</span>
    <span>Voir le panier · <span data-total>{{ \App\Support\Money::tnd($cartTotal ?? 0) }}</span> →</span>
</a>
@endsection
