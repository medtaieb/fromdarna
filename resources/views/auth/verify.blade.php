@extends('layouts.auth')
@section('title', __('Code de vérification') . ' · FromDarna')
@section('headline', __('Vérification de sécurité'))
@section('tagline', __('Nous protégeons votre compte et vos commandes avec une authentification simple et sécurisée.'))

@section('form')
    <form method="POST" action="{{ route('otp.check') }}" id="verifyForm">
        @csrf
        <h1>{{ __('Entrez le code reçu') }}</h1>

        <p class="mut" style="font-size:14.5px;line-height:1.5">
            {{ __('Un code SMS à 6 chiffres a été envoyé au') }} <strong
                style="color:var(--tx)" dir="ltr">{{ $phone ?? session('auth_phone', '+216 XX XXX XXX') }}</strong>.
        </p>

        @if(session('info'))
            <div class="al g" role="status" style="padding:10px 14px;font-size:13.5px">
                <span>{{ session('info') }}</span>
            </div>
        @endif

        @error('otp')
            <div class="al r" role="alert" style="padding:10px 14px;font-size:13.5px">
                <span>{{ $message }}</span>
            </div>
        @enderror

        {{-- Cases OTP --}}
        <div style="display:flex;flex-direction:column;gap:8px">
            <label style="font-weight:700;font-size:14px;color:var(--tx)">{{ __('Code de confirmation') }}</label>
            <div class="otp" role="group" aria-label="{{ __('Code à 6 chiffres') }}" id="otpGroup" dir="ltr">
                @for ($i = 1; $i <= 6; $i++)
                    <input type="text" name="otp[]" inputmode="numeric" maxlength="1" aria-label="{{ __('Chiffre :n', ['n' => $i]) }}"
                        autocomplete="one-time-code" required
                        style="font-size:24px;font-weight:800;height:54px;border-radius:12px;text-align:center">
                @endfor
            </div>
        </div>

        <div
            style="display:flex;justify-content:space-between;align-items:center;font-size:13px;color:var(--mut);margin-top:6px;">
            <span>{{ __('Valable encore :') }} <b id="otpCountdown" style="color:var(--rust)">09:59</b></span>
            <a href="{{ route('login') }}" style="color:var(--rust);text-decoration:none;font-weight:600">{{ __('Renvoyer') }}</a>
        </div>

        <button class="btn block" type="submit" style="margin-top:4px">
            {{ __('Valider et continuer') }} {{ app()->getLocale() === 'ar' ? '⬅' : '➔' }}
        </button>

        <div style="border-top:1px solid var(--line);padding-top:14px;margin-top:6px;text-align:center">
            <a class="mut" href="{{ route('login') }}" style="font-size:13.5px">
                {{ app()->getLocale() === 'ar' ? '→' : '←' }} {{ __('Changer de numéro de téléphone') }}
            </a>
        </div>
    </form>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const inputs = document.querySelectorAll('#otpGroup input');
                if (!inputs.length) return;

                // Focus automatique sur le premier champ
                inputs[0].focus();

                // Gestion du copier/coller d'un code complet
                inputs[0].addEventListener('paste', (e) => {
                    const text = (e.clipboardData || window.clipboardData).getData('text').trim();
                    if (/^\d{6}$/.test(text)) {
                        e.preventDefault();
                        inputs.forEach((input, idx) => {
                            input.value = text[idx];
                        });
                        inputs[inputs.length - 1].focus();
                    }
                });

                // Compte à rebours 10 min
                let secondsLeft = 599;
                const countdownEl = document.getElementById('otpCountdown');
                if (countdownEl) {
                    const timer = setInterval(() => {
                        secondsLeft--;
                        if (secondsLeft <= 0) {
                            clearInterval(timer);
                            countdownEl.textContent = @js(__('Expiré'));
                            return;
                        }
                        const mins = String(Math.floor(secondsLeft / 60)).padStart(2, '0');
                        const secs = String(secondsLeft % 60).padStart(2, '0');
                        countdownEl.textContent = `${mins}:${secs}`;
                    }, 1000);
                }
            });
        </script>
    @endpush
@endsection