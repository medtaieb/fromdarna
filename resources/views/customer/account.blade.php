@extends('layouts.site')
@section('title', __('Mon compte') . ' · FromDarna')

@section('content')
<div class="wrap" style="max-width:960px;margin-top:20px">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:24px">
        <div>
            <h1 style="display:flex;align-items:center;gap:12px;margin-bottom:4px">
                {{ __('Mon compte') }}
                <span class="bd g" style="font-size:13px">{{ __('Client FromDarna') }}</span>
            </h1>
            <div class="mut" style="font-size:14.5px">
                {{ __('Gérez vos informations personnelles, vos adresses et vos préférences de livraison.') }}
            </div>
        </div>
        <a href="{{ route('feed') }}" class="btn ghost sm">
            🍲 {{ __('Commander un plat') }}
        </a>
    </div>

    @if(session('success'))
        <div class="al g" role="status" style="margin-bottom:20px;padding:12px 18px">
            <span>✓ {{ session('success') }}</span>
        </div>
    @endif

    @if(session('info'))
        <div class="al" role="status" style="margin-bottom:20px;padding:12px 18px">
            <span>ℹ️ {{ session('info') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="al r" role="alert" style="margin-bottom:20px;padding:12px 18px">
            <div>
                <strong>{{ __('Veuillez corriger les erreurs suivantes :') }}</strong>
                <ul style="margin-block:4px 0;margin-inline:18px 0;padding:0;font-size:13.5px">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <div class="grid g2" style="align-items:start">
        {{-- 1. Carte Profil & Coordonnées --}}
        <x-card>
            <h2>{{ __('Profil & Contact') }}</h2>
            <form method="POST" action="{{ route('account.profile') }}" style="display:flex;flex-direction:column;gap:14px">
                @csrf
                <div style="display:flex;flex-direction:column;gap:6px">
                    <label for="profileName" style="font-weight:700;font-size:14px;color:var(--tx)">{{ __('Prénom et nom') }}</label>
                    <input id="profileName" type="text" name="name" value="{{ old('name', $user->name) }}" required placeholder="{{ __('Ex :') }} Sana Mansour">
                </div>

                <div style="display:flex;flex-direction:column;gap:6px">
                    <div style="display:flex;justify-content:space-between;align-items:center">
                        <label style="font-weight:700;font-size:14px;color:var(--tx)">{{ __('Téléphone de connexion') }}</label>
                        <span class="bd g" style="font-size:11.5px">✓ {{ __('Vérifié par SMS') }}</span>
                    </div>
                    <input type="tel" value="{{ $user->phone }}" disabled style="background:var(--bg2);cursor:not-allowed;color:var(--mut)">
                    <small class="mut" style="font-size:12px">{{ __('Le numéro est vérifié par SMS pour sécuriser vos commandes.') }}</small>
                </div>

                <div style="display:flex;flex-direction:column;gap:6px">
                    <label for="profileEmail" style="font-weight:700;font-size:14px;color:var(--tx)">{{ __('Email (optionnel)') }}</label>
                    <input id="profileEmail" type="email" name="email" value="{{ old('email', $user->email) }}" placeholder="votre.email@exemple.tn">
                </div>

                <h3 style="margin-top:10px;font-size:16px">{{ __('Langue et alertes') }}</h3>
                <div style="display:flex;gap:14px;flex-wrap:wrap">
                    <label class="ck" style="flex:1">
                        <input type="radio" name="language" value="fr" onchange="location.href=@js(route('locale.switch', 'fr'))" {{ old('language', app()->getLocale()) === 'fr' ? 'checked' : '' }}>
                        <span>Français</span>
                    </label>
                    <label class="ck" style="flex:1">
                        <input type="radio" name="language" value="ar" onchange="location.href=@js(route('locale.switch', 'ar'))" {{ old('language', app()->getLocale()) === 'ar' ? 'checked' : '' }}>
                        <span class="ar" style="font-size:17px">العربية</span>
                    </label>
                </div>

                <label class="ck">
                    <input type="checkbox" name="notify_orders" value="1" {{ old('notify_orders', $user->notify_orders ?? true) ? 'checked' : '' }}>
                    <span>{{ __('Être notifié(e) par SMS de l\'avancée de mes livraisons') }}</span>
                </label>

                <label class="ck">
                    <input type="checkbox" name="notify_marketing" value="1" {{ old('notify_marketing', $user->notify_marketing ?? false) ? 'checked' : '' }}>
                    <span>{{ __('Recevoir les plats du jour et offres locales') }}</span>
                </label>

                <button class="btn sm" type="submit" style="align-self:flex-start;margin-top:6px">
                    {{ __('Enregistrer mon profil') }}
                </button>
            </form>
        </x-card>

        {{-- 2. Carte Carnet d'Adresses --}}
        <div class="stack">
            <x-card>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                    <h2>{{ __('Mes adresses de livraison') }}</h2>
                    <button type="button" class="btn ghost sm" onclick="toggleAddressForm()" id="toggleAddressBtn" style="font-size:13px;padding:0 12px">
                        + {{ __('Nouvelle adresse') }}
                    </button>
                </div>

                <p class="mut" style="font-size:13.5px;margin-top:0">
                    {{ __('Les livreurs du Cap Bon utilisent le repère visuel pour trouver votre porte sans vous déranger.') }}
                </p>

                {{-- Liste des adresses existantes --}}
                @forelse($addresses as $addr)
                    <div style="background:var(--bg2);border:1.5px solid var(--line);border-radius:16px;padding:16px;position:relative;display:flex;flex-direction:column;gap:8px">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
                            <div style="display:flex;align-items:center;gap:8px">
                                <span style="font-size:18px">
                                    {{ $addr->label === 'Travail' ? '🏢' : ($addr->label === 'Maison' ? '🏠' : '📍') }}
                                </span>
                                <strong style="font-size:16px">{{ __($addr->label) }}</strong>
                                @if($addr->is_default)
                                    <span class="bd g" style="font-size:11px">{{ __('Adresse principale') }}</span>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('account.address.delete', $addr->id) }}" onsubmit="return confirm(@js(__('Supprimer cette adresse ?')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" style="background:none;border:0;color:var(--red);font-size:12.5px;font-weight:700;cursor:pointer;padding:4px">
                                    ✕ {{ __('Supprimer') }}
                                </button>
                            </form>
                        </div>

                        <div style="font-size:14px;line-height:1.4">
                            <strong>{{ __($addr->city) }}</strong>
                            @if($addr->street_address) · {{ $addr->street_address }} @endif
                            @if($addr->building) · {{ __('Bât.') }} {{ $addr->building }} @endif
                            @if($addr->floor) · {{ __('Étage') }} {{ $addr->floor }} @endif
                            @if($addr->door) · {{ __('Porte') }} {{ $addr->door }} @endif
                        </div>

                        <div style="background:var(--card);border-inline-start:3px solid var(--rust);padding:8px 12px;border-radius:8px;font-size:13.5px;color:var(--tx)">
                            <strong>{{ __('Repère coursier :') }}</strong> « {{ $addr->landmark }} »
                        </div>

                        @if($addr->contact_phone && $addr->contact_phone !== $user->phone)
                            <div class="mut" style="font-size:12.5px">
                                📞 {{ __('Téléphone de réception') }} : <span dir="ltr">{{ $addr->contact_phone }}</span>
                            </div>
                        @endif
                    </div>
                @empty
                    <div style="text-align:center;padding:24px;border:1.5px dashed var(--line);border-radius:16px">
                        <span style="font-size:32px">📍</span>
                        <h3 style="font-size:16px;margin:8px 0 4px">{{ __('Aucune adresse enregistrée') }}</h3>
                        <p class="mut" style="font-size:13.5px;margin:0 0 12px">{{ __('Ajoutez l\'adresse de votre domicile ou de votre bureau pour commander en 1 clic.') }}</p>
                        <button type="button" class="btn sm" onclick="toggleAddressForm()">{{ __('Ajouter mon adresse') }}</button>
                    </div>
                @endforelse

                {{-- Formulaire d'ajout d'adresse (Toggle) --}}
                <div id="addressFormWrap" style="display:{{ $errors->has('landmark') || $errors->has('label') ? 'block' : 'none' }};margin-top:14px;border-top:1.5px dashed var(--line);padding-top:16px">
                    <h3 style="font-size:16px;margin-bottom:12px;color:var(--rust)">+ {{ __('Ajouter une adresse à Grombalia') }}</h3>
                    <form method="POST" action="{{ route('account.address.store') }}" style="display:flex;flex-direction:column;gap:12px">
                        @csrf
                        <div class="grid g2" style="gap:10px">
                            <div style="display:flex;flex-direction:column;gap:4px">
                                <label style="font-weight:700;font-size:13.5px">{{ __('Nom de l\'adresse') }}</label>
                                <select name="label" required style="min-height:42px">
                                    <option value="Maison">🏠 {{ __('Maison') }}</option>
                                    <option value="Travail">🏢 {{ __('Travail / Bureau') }}</option>
                                    <option value="Famille">👨‍👩‍👧 {{ __('Famille / Amis') }}</option>
                                    <option value="Autre">📍 {{ __('Autre') }}</option>
                                </select>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:4px">
                                <label style="font-weight:700;font-size:13.5px">{{ __('Ville') }}</label>
                                <select name="city" required style="min-height:42px">
                                    <option value="Grombalia" selected>{{ __('Grombalia') }} ({{ __('Zone active') }})</option>
                                    <option value="Soliman">{{ __('Soliman') }}</option>
                                    <option value="Béni Khalled">{{ __('Béni Khalled') }}</option>
                                    <option value="Bou Argoub">{{ __('Bou Argoub') }}</option>
                                </select>
                            </div>
                        </div>

                        <div style="display:flex;flex-direction:column;gap:4px">
                            <label style="font-weight:700;font-size:13.5px">{{ __('Repère indispensable (très important en Tunisie) *') }}</label>
                            <input type="text" name="landmark" required placeholder="{{ __('Ex : En face de la pharmacie centrale, porte en fer verte, à côté de l\'épicier') }}" value="{{ old('landmark') }}">
                            <small class="mut">{{ __('Ce repère sera lu par le livreur pour vous localiser précisément.') }}</small>
                        </div>

                        <div style="display:flex;flex-direction:column;gap:4px">
                            <label style="font-weight:700;font-size:13.5px">{{ __('Rue / Quartier (optionnel)') }}</label>
                            <input type="text" name="street_address" placeholder="{{ __('Ex : Avenue Habib Bourguiba, Cité El Bassatine') }}" value="{{ old('street_address') }}">
                        </div>

                        <div class="grid g3" style="gap:8px">
                            <div style="display:flex;flex-direction:column;gap:4px">
                                <label style="font-size:13px;font-weight:600">{{ __('Bâtiment / Résidence') }}</label>
                                <input type="text" name="building" placeholder="{{ __('Ex : Bloc C') }}" value="{{ old('building') }}">
                            </div>
                            <div style="display:flex;flex-direction:column;gap:4px">
                                <label style="font-size:13px;font-weight:600">{{ __('Étage') }}</label>
                                <input type="text" name="floor" placeholder="{{ __('Ex : 2ème') }}" value="{{ old('floor') }}">
                            </div>
                            <div style="display:flex;flex-direction:column;gap:4px">
                                <label style="font-size:13px;font-weight:600">{{ __('Porte / N°') }}</label>
                                <input type="text" name="door" placeholder="{{ __('Ex : Appt 5') }}" value="{{ old('door') }}">
                            </div>
                        </div>

                        <label class="ck" style="margin-top:4px">
                            <input type="checkbox" name="is_default" value="1" checked>
                            <span>{{ __('Définir comme adresse principale de livraison') }}</span>
                        </label>

                        <div style="display:flex;gap:10px;margin-top:6px">
                            <button class="btn sm" type="submit">{{ __('Enregistrer l\'adresse') }}</button>
                            <button type="button" class="btn ghost sm" onclick="toggleAddressForm()">{{ __('Annuler') }}</button>
                        </div>
                    </form>
                </div>
            </x-card>

            {{-- 3. Mes Favoris (Restaurants & Plats) --}}
            <x-card>
                <h2>❤️ {{ __('Mes favoris') }}</h2>
                @if(isset($favoriteStores) && $favoriteStores->isNotEmpty())
                    <div style="font-size:13px;font-weight:700;margin-bottom:6px">{{ __('Restaurants favoris') }}</div>
                    <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:12px">
                        @foreach($favoriteStores as $favStore)
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 12px;background:var(--bg2);border-radius:10px;font-size:13.5px">
                                <a href="{{ route('store', $favStore->id) }}" style="font-weight:700;color:var(--tx);text-decoration:none">
                                    {{ $favStore->emoji }} {{ $favStore->name }} <span class="mut">({{ $favStore->zone?->localized_name }})</span>
                                </a>
                                <form method="POST" action="{{ route('favorites.store.toggle', $favStore) }}">
                                    @csrf
                                    <button type="submit" class="btn ghost sm">{{ __('Retirer') }}</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if(isset($favoriteProducts) && $favoriteProducts->isNotEmpty())
                    <div style="font-size:13px;font-weight:700;margin-bottom:6px">{{ __('Plats favoris') }}</div>
                    <div style="display:flex;flex-direction:column;gap:8px">
                        @foreach($favoriteProducts as $favProd)
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 12px;background:var(--bg2);border-radius:10px;font-size:13.5px">
                                <span>
                                    <b>{{ $favProd->name }}</b>
                                    <span class="mut">· {{ \App\Support\Money::tnd($favProd->effectivePriceMillimes()) }}</span>
                                </span>
                                @if($favProd->category?->store_id)
                                    <a href="{{ route('store', $favProd->category->store_id) }}" class="btn sm olive">{{ __('Commander') }}</a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if((!isset($favoriteStores) || $favoriteStores->isEmpty()) && (!isset($favoriteProducts) || $favoriteProducts->isEmpty()))
                    <p class="mut" style="font-size:13px;margin:0">{{ __('Vous n\'avez pas encore ajouté de restaurant ou de plat en favoris.') }}</p>
                @endif
            </x-card>

            {{-- 4. Sécurité & Suppression du compte (INPDP) --}}
            <x-card>
                <h2 style="color:var(--red)">{{ __('Supprimer mon compte') }}</h2>
                <p class="mut" style="font-size:13.5px;line-height:1.5;margin:0">
                    {{ __('Conformément à la protection des données personnelles, vos commandes archivées, numéros de téléphone et adresses enregistrées seront définitivement effacés de FromDarna.') }}
                </p>
                <form method="POST" action="{{ route('account.delete') }}" onsubmit="return confirm(@js(__('Êtes-vous sûr(e) de vouloir supprimer définitivement votre compte FromDarna ? Cette action est irréversible.')))" style="margin-top:10px">
                    @csrf
                    <button class="btn red sm" type="submit">
                        {{ __('Supprimer définitivement mon compte') }}
                    </button>
                </form>
            </x-card>
        </div>
    </div>
</div>

@push('scripts')
<script>
function toggleAddressForm() {
    const wrap = document.getElementById('addressFormWrap');
    const btn = document.getElementById('toggleAddressBtn');
    if (!wrap) return;
    const isHidden = wrap.style.display === 'none';
    wrap.style.display = isHidden ? 'block' : 'none';
    if (btn) btn.textContent = isHidden ? @js('✕ ' . __('Fermer')) : @js('+ ' . __('Nouvelle adresse'));
}
</script>
@endpush
@endsection
