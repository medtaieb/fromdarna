@extends('layouts.site')
@section('title', 'Mes commandes')

@section('content')
<x-title title="Mes commandes" />

@if(session('success'))<div class="flash ok" role="alert">{{ session('success') }}</div>@endif

<x-card>
@if(Auth::check() && $orders->count())
    <x-table :headers="['Ref.', 'Restaurant', 'Livreur', 'Total', 'Statut', '']">
        @foreach($orders as $o)
            <tr>
                <td>
                    <b>{{ $o->ref }}</b>
                    <div class="mut" style="font-size:12px">{{ $o->created_at->format('d/m H:i') }}</div>
                </td>
                <td><b>{{ $o->store->name }}</b></td>
                <td>
                    @if($o->courier)
                        <b>🛵 {{ $o->courier->name }}</b>
                        @if($o->courier->phone)
                            <div class="mut" style="font-size:12px"><a href="tel:{{ $o->courier->phone }}">📞 {{ $o->courier->phone }}</a></div>
                        @endif
                    @else
                        <span class="mut" style="font-size:12.5px">En attente d'affectation</span>
                    @endif
                </td>
                <td><b>{{ \App\Support\Money::tnd($o->total_millimes) }}</b></td>
                <td><x-badge :type="$o->statusBadgeType()">{{ $o->statusLabel() }}</x-badge></td>
                <td style="text-align:right">
                    <x-btn variant="ghost" size="sm" :href="route('orders.show', $o->id)">Suivre</x-btn>
                </td>
            </tr>
        @endforeach
    </x-table>
    <div style="margin-top:16px">{{ $orders->links() }}</div>
@elseif(!Auth::check())
    <div style="text-align:center;padding:24px">
        <p class="mut">Connectez-vous pour voir vos commandes.</p>
        <x-btn :href="route('login')" style="margin-top:12px">Se connecter</x-btn>
    </div>
@else
    <div style="text-align:center;padding:24px">
        <span style="font-size:36px">📦</span>
        <p class="mut" style="margin-top:8px">Vous n'avez pas encore passé de commande.</p>
        <x-btn :href="route('feed')" style="margin-top:12px" class="glow">Voir les restaurants</x-btn>
    </div>
@endif
</x-card>
@endsection
