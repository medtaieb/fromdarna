{{-- Parcours client : barre du haut (bureau) + barre d'onglets (mobile) --}}
@extends('layouts.base')

@section('bodyclass', 'app')

@section('body')
<nav>
    <div class="wrap">
        <a class="brand" href="{{ route('home') }}"><span class="logo" role="img" aria-label="Logo Cooked by Us"></span>Cooked by Us</a>
        <ul>
            <li><a href="{{ route('feed') }}">Restaurants</a></li>
            <li><a href="{{ route('orders.index') }}">Mes commandes</a></li>
            <li><a href="{{ route('account') }}">Compte</a></li>
        </ul>
        <a class="btn glow" href="{{ route('cart') }}">🛒 Panier @if(!empty($globalCartCount) && $globalCartCount > 0)<span class="badge-count" style="display:inline-block;background:var(--rust);color:#fff;border-radius:99px;padding:1px 7px;font-size:12px;margin-left:6px;font-weight:700;">{{ $globalCartCount }}</span>@endif</a>
    </div>
</nav>

<main class="wrap stack site-main">@yield('content')</main>

<div class="tabbar" role="navigation" aria-label="Navigation">
    @php
        $tabs = [
            ['feed', ['feed', 'store'], '🍲', 'Restaurants'],
            ['cart', ['cart', 'checkout'], '🛒', 'Panier' . (!empty($globalCartCount) && $globalCartCount > 0 ? " ($globalCartCount)" : '')],
            ['orders.index', ['orders.*'], '🧾', 'Commandes'],
            ['account', ['account', 'help'], '👤', 'Compte'],
        ];
    @endphp
    @foreach ($tabs as [$route, $patterns, $icon, $label])
        <a href="{{ route($route) }}" class="{{ request()->routeIs(...$patterns) ? 'on' : '' }}"><span>{{ $icon }}</span>{{ $label }}</a>
    @endforeach
</div>

@include('partials.footer')
@endsection
