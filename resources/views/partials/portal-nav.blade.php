@php
    // role => [titre, [groupe => [[route, libellé, paramètres?]]]]
    $navs = [
        'partner' => ['Espace Partenaire', [
            'Service' => [
                ['partner.dashboard', 'Tableau de bord'],
                ['partner.orders', 'Commandes'],
                ['partner.products', 'Gestion du Menu'],
                ['partner.couriers', 'Livreurs & Courses'],
            ],
            'Finance' => [['partner.statements', 'Relevés et versements']],
        ]],
        'courier' => ['Espace Livreur', [
            'Service' => [['courier.dashboard', 'Ma course'], ['courier.delivery', 'Étapes de livraison', ['id' => 1041]], ['courier.incident', 'Signaler un incident']],
            'Finance' => [['courier.earnings', 'Cash et gains'], ['courier.cash', 'Remise d’espèces']],
        ]],
        'ops' => ['Espace Ops', [
            'Exploitation' => [['ops.dashboard', 'Tableau de bord'], ['ops.orders', 'Commandes'], ['ops.dispatch', 'Dispatch']],
            'Catalogue' => [['ops.stores', 'Restaurants'], ['ops.zones', 'Zone et tarifs']],
            'Équipes' => [['ops.couriers', 'Livreurs'], ['ops.customers', 'Clients et incidents']],
            'Finance' => [['ops.ledger', 'Grand livre'], ['ops.payouts', 'Versements']],
            'Administration' => [['ops.users', 'Utilisateurs et rôles'], ['ops.audit', 'Journal d’audit']],
        ]],
    ];
    [$title, $groups] = $navs[$role] ?? $navs['ops'];
@endphp

<aside class="side" aria-label="Navigation du portail">
    <a class="brand" href="{{ route('home') }}"><span class="logo" role="img" aria-label="Logo Cooked by Us"></span>Cooked by Us</a>
    <div class="role">{{ $title }}</div>

    @if(auth()->check() && auth()->user()->isOps() && $role === 'partner')
        <div style="padding:8px 12px;background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.15);border-radius:8px;margin:8px 10px;font-size:0.8rem;">
            <div style="color:var(--accent,#d08035);font-weight:700;margin-bottom:2px;">👑 Mode Admin</div>
            <a href="{{ route('ops.stores') }}" style="color:#fff;text-decoration:underline;font-size:0.75rem;">← Retour Console Ops</a>
        </div>
    @endif

    @foreach ($groups as $group => $items)
        <div class="sg">{{ $group }}</div>
        @foreach ($items as $item)
            @php $active = request()->routeIs($item[0] . '*') && ! ($item[0] === 'ops.dashboard' && ! request()->routeIs('ops.dashboard')); @endphp
            <a class="sl {{ $active ? 'on' : '' }}" href="{{ route($item[0], $item[2] ?? ($item[0] === 'courier.delivery' ? ['id' => 1041] : [])) }}" @if ($active) aria-current="page" @endif>{{ $item[1] }}</a>
        @endforeach
    @endforeach

    <a class="sl" href="{{ route('logout') }}" style="margin-top:auto">
        🚪 Se déconnecter
    </a>
</aside>
