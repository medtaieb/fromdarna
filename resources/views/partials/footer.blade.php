<footer>
    <div class="wrap">
        <span class="logo" role="img" aria-label="FromDarna"></span>
        <span>FromDarna · <span class="ar">من دارنا</span></span>
        <span>Grombalia · Béni Khalled · Soliman · Bou Argoub</span>
        @auth
            @if(!Auth::user()->isCustomer())
                <span><a href="{{ route('staff.login') }}">Espace pro</a></span>
            @endif
        @endauth
    </div>
</footer>