{{-- Bouton de langue FR / ع : visible sur toutes les pages client, connexion et livreur --}}
@php($current = app()->getLocale())
<div class="lang-switch" role="group" aria-label="{{ __('Langue') }}">
    <a href="{{ route('locale.switch', 'fr') }}" class="{{ $current === 'fr' ? 'on' : '' }}" lang="fr" @if($current === 'fr') aria-current="true" @endif>FR</a>
    <a href="{{ route('locale.switch', 'ar') }}" class="{{ $current === 'ar' ? 'on' : '' }}" lang="ar" @if($current === 'ar') aria-current="true" @endif>ع</a>
</div>
