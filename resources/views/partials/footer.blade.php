<footer>
    <div class="wrap">
        <span class="logo" role="img" aria-label="FromDarna"></span>
        <span>FromDarna · <span class="ar">من دارنا</span></span>
        <span>Grombalia · Béni Khalled · Soliman · Bou Argoub</span>
        <span><a href="{{ route('courier.apply') }}" style="color:var(--rust);font-weight:600">{{ __('Devenir livreur') }}</a></span>
        @auth
            @if(!Auth::user()->isCustomer())
                <span><a href="{{ route('staff.login') }}">{{ __('Espace pro') }}</a></span>
            @endif
        @endauth
    </div>
</footer>