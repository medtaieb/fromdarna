@extends('layouts.site')
@section('title', __('Mes commandes'))

@section('content')
<x-title :title="__('Mes commandes')" />

@if(session('success'))<div class="flash ok" role="alert">{{ session('success') }}</div>@endif
@if(session('info'))<div class="flash info" role="alert">{{ session('info') }}</div>@endif
@if(session('warning'))<div class="flash warn" role="alert">{{ session('warning') }}</div>@endif

@if(isset($notifications) && $notifications->isNotEmpty())
    <x-card style="margin-bottom:16px;border-inline-start:4px solid var(--olive);background:#F8FBF6">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
            <h2 style="margin:0;font-size:16px">🔔 {{ __('Notifications') }} ({{ $notifications->count() }})</h2>
            <form method="POST" action="{{ route('notifications.readAll') }}">
                @csrf
                <button class="btn ghost sm" type="submit">{{ __('Tout marquer comme lu') }}</button>
            </form>
        </div>
        <div style="display:flex;flex-direction:column;gap:8px">
            @foreach($notifications as $notif)
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:8px 10px;background:#fff;border:1px solid var(--line);border-radius:8px;font-size:13px">
                    <div>
                        <strong>{{ $notif->title }}</strong>
                        <div class="mut" style="font-size:12px">{{ $notif->body }} · {{ $notif->created_at->diffForHumans() }}</div>
                    </div>
                    @if($notif->order_id)
                        <a href="{{ route('orders.show', $notif->order_id) }}" class="btn sm ghost">{{ __('Voir') }}</a>
                    @endif
                </div>
            @endforeach
        </div>
    </x-card>
@endif

<x-card>
@if(Auth::check() && $orders->count())
    <x-table :headers="[__('Réf.'), __('Restaurant'), __('Livreur'), __('Total'), __('Statut'), '']">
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
                            <div class="mut" style="font-size:12px"><a href="tel:{{ $o->courier->phone }}" dir="ltr">📞 {{ $o->courier->phone }}</a></div>
                        @endif
                    @else
                        <span class="mut" style="font-size:12.5px">{{ __('En attente d\'affectation') }}</span>
                    @endif
                </td>
                <td><b>{{ \App\Support\Money::tnd($o->total_millimes) }}</b></td>
                <td><x-badge :type="$o->statusBadgeType()">{{ $o->statusLabel() }}</x-badge></td>
                <td style="text-align:end;white-space:nowrap">
                    <div style="display:inline-flex;gap:6px;align-items:center">
                        <x-btn variant="ghost" size="sm" :href="route('orders.show', $o->id)">{{ __('Suivre') }}</x-btn>
                        <form method="POST" action="{{ route('orders.reorder', $o->id) }}" style="display:inline">
                            @csrf
                            <button type="submit" class="btn sm olive" title="{{ __('Commander à nouveau') }}">🔄 {{ __('Recommander') }}</button>
                        </form>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>
    <div style="margin-top:16px">{{ $orders->links() }}</div>
@elseif(!Auth::check())
    <div style="text-align:center;padding:24px">
        <p class="mut">{{ __('Connectez-vous pour voir vos commandes.') }}</p>
        <x-btn :href="route('login')" style="margin-top:12px">{{ __('Se connecter') }}</x-btn>
    </div>
@else
    <div style="text-align:center;padding:24px">
        <span style="font-size:36px">📦</span>
        <p class="mut" style="margin-top:8px">{{ __('Vous n\'avez pas encore passé de commande.') }}</p>
        <x-btn :href="route('feed')" style="margin-top:12px" class="glow">{{ __('Voir les restaurants') }}</x-btn>
    </div>
@endif
</x-card>
@endsection
