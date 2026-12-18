<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Sms\SmsManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Formulaire de connexion Client par SMS (OTP)
     */
    public function showLoginForm()
    {
        if (Auth::check()) {
            return redirect()->route('feed');
        }
        return view('auth.login');
    }

    /**
     * Connexion / Inscription directe Client par téléphone et nom (sans code SMS)
     */
    public function customerLogin(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'min:8', 'max:20'],
        ], [
            'name.required' => 'Veuillez indiquer votre nom et prénom.',
            'phone.required' => 'Veuillez saisir votre numéro de téléphone.',
            'phone.min' => 'Le numéro de téléphone doit comporter au moins 8 chiffres.',
        ]);

        // Nettoyage et normalisation du numéro au format international tunisien (+216XXXXXXXX)
        $cleanDigits = preg_replace('/\D/', '', $validated['phone']);

        if (Str::startsWith($cleanDigits, '216')) {
            $rawPhone = '+' . $cleanDigits;
        } else {
            $rawPhone = '+216' . $cleanDigits;
        }

        // Vérification de validité minimale pour un numéro tunisien (8 chiffres après +216)
        if (strlen($rawPhone) !== 12) {
            return back()->withErrors([
                'phone' => __('Numéro de téléphone invalide. Veuillez entrer un numéro tunisien à 8 chiffres (ex: 20 123 456).')
            ])->withInput();
        }

        // Recherche ou création du compte client
        $user = User::where('phone', $rawPhone)->first();

        if ($user) {
            if ($user->status === 'suspended') {
                return back()->withErrors([
                    'phone' => __('Ce compte a été suspendu par l\'administration FromDarna.')
                ])->withInput();
            }

            // Mettre à jour le nom si renseigné
            if (!empty($validated['name']) && $user->name !== $validated['name']) {
                $user->update(['name' => $validated['name']]);
            }
        } else {
            $user = User::create([
                'name' => $validated['name'],
                'phone' => $rawPhone,
                'role' => 'customer',
                'status' => 'active',
            ]);
        }

        $oldSessionId = $request->session()->getId();
        Auth::login($user, true);
        $request->session()->regenerate();
        $newSessionId = $request->session()->getId();

        \App\Models\CartItem::where('session_id', $oldSessionId)
            ->update(['session_id' => $newSessionId, 'user_id' => $user->id]);

        return redirect()->intended(route('feed'))->with('success', __('Bienvenue :name ! Connexion réussie.', ['name' => $user->name]));
    }

    /**
     * Rétrocompatibilité sendOtp
     */
    public function sendOtp(Request $request)
    {
        return $this->customerLogin($request);
    }

    /**
     * Formulaire de saisie du code OTP
     */
    public function showVerifyForm()
    {
        $phone = session('auth_phone');
        if (!$phone && !Auth::check()) {
            return redirect()->route('login');
        }
        return view('auth.verify', ['phone' => $phone]);
    }

    /**
     * Vérification du code OTP et connexion du client
     */
    public function checkOtp(Request $request, SmsManager $sms)
    {
        $otpArray = $request->input('otp', []);
        $code = is_array($otpArray) ? implode('', $otpArray) : trim((string) $otpArray);

        $phone = session('auth_phone');
        if (!$phone) {
            return redirect()->route('login')->with('error', __('Session expirée, veuillez recommencer.'));
        }

        $user = User::where('phone', $phone)->first();

        if (!$user) {
            return redirect()->route('login')->with('error', __('Utilisateur introuvable.'));
        }

        // Vérification de la validité temporelle
        if (!$user->otp_expires_at || now()->isAfter($user->otp_expires_at)) {
            return back()->withErrors([
                'otp' => __('Le code de vérification a expiré. Veuillez demander un nouveau code.')
            ]);
        }

        // Compteur d'essais (max 5)
        $attempts = (int) session('otp_verify_attempts', 0) + 1;
        session(['otp_verify_attempts' => $attempts]);
        $maxAttempts = config('sms.otp.max_attempts', 5);

        if ($attempts > $maxAttempts) {
            // Invalider le code après trop d'échecs
            $user->update(['otp_code' => null, 'otp_expires_at' => null]);
            session()->forget(['auth_phone', 'otp_verify_attempts']);
            return redirect()->route('login')->with('error', __('Nombre maximal de tentatives dépassé. Veuillez demander un nouveau code.'));
        }

        // Vérification de l'exactitude du code
        if ($user->otp_code !== $code) {
            $remaining = $maxAttempts - $attempts;
            $msg = __('Code incorrect.') . ' ' . ($remaining > 0 ? __('Il vous reste :count tentative(s).', ['count' => $remaining]) : __('Code invalidé.'));
            return back()->withErrors(['otp' => $msg]);
        }

        // Succès : Nettoyage du code et connexion
        $user->update([
            'otp_code' => null,
            'otp_expires_at' => null,
        ]);

        $sms->clearRateLimit($phone);
        Auth::login($user, true);
        session()->forget(['auth_phone', 'otp_verify_attempts']);

        return redirect()->route('feed')->with('success', __('Connexion réussie ! Bienvenue sur FromDarna.'));
    }

    /**
     * Formulaire de connexion pour l'équipe (Partenaires, Livreurs, Ops)
     */
    public function showStaffLoginForm()
    {
        if (Auth::check()) {
            return $this->redirectUserByRole(Auth::user());
        }

        $noAdminExists = User::whereIn('role', ['admin', 'ops'])->count() === 0;

        return view('auth.staff-login', compact('noAdminExists'));
    }

    /**
     * Initialisation du tout premier compte Administrateur (si aucun n'existe)
     */
    public function setupFirstAdmin(Request $request)
    {
        if (User::whereIn('role', ['admin', 'ops'])->exists()) {
            return redirect()->route('staff.login')->with('error', __('Un compte administrateur est déjà configuré.'));
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:100|unique:users,email',
            'phone' => 'required|string|max:20|unique:users,phone',
            'password' => 'required|string|min:6|confirmed',
        ], [
            'name.required' => 'Veuillez renseigner votre nom complet.',
            'email.required' => 'L\'adresse email est obligatoire.',
            'email.unique' => 'Cet email est déjà utilisé.',
            'phone.required' => 'Le numéro de téléphone est obligatoire.',
            'phone.unique' => 'Ce numéro de téléphone est déjà utilisé.',
            'password.required' => 'Le mot de passe est obligatoire.',
            'password.min' => 'Le mot de passe doit comporter au moins 6 caractères.',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
        ]);

        $admin = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'role' => 'admin',
            'status' => 'active',
        ]);

        Auth::login($admin, true);

        return redirect()->route('ops.dashboard')->with('success', __('Bienvenue :name ! Votre compte Administrateur a été configuré avec succès.', ['name' => $admin->name]));
    }

    /**
     * Traitement de la connexion équipe
     */
    public function staffAttempt(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ], [
            'email.required' => 'Veuillez saisir votre adresse email.',
            'password.required' => 'Veuillez renseigner votre mot de passe.',
        ]);

        if (Auth::attempt($credentials, true)) {
            $request->session()->regenerate();
            $user = Auth::user();

            // Accès strictement réservé à l'équipe (Admin, Partenaire, Livreur) : les clients sont bloqués
            if ($user->isCustomer()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => __('Accès restreint : Cet espace est strictement réservé au personnel (Administrateurs, Restaurateurs et Livreurs). Les clients se connectent via leur numéro de téléphone.'),
                ])->onlyInput('email');
            }

            // Vérification du statut du compte (pending / suspended)
            if ($user->status === 'pending') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => __('Votre candidature de livreur est en cours d\'examen par l\'administration FromDarna. Votre compte sera activé dès validation.'),
                ])->onlyInput('email');
            }

            if ($user->status === 'suspended') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => __('Ce compte a été suspendu par l\'administration FromDarna.'),
                ])->onlyInput('email');
            }

            // Si c'est l'équipe Ops, on demande le code de sécurité MFA
            if ($user->isOps()) {
                session(['mfa_pending' => true]);
                return redirect()->route('staff.mfa');
            }

            return $this->redirectUserByRole($user);
        }

        return back()->withErrors([
            'email' => __('Identifiants incorrects. Vérifiez votre email et mot de passe.'),
        ])->onlyInput('email');
    }

    /**
     * Connexion Livreur par identifiant (téléphone ou email) et mot de passe.
     * Accessible uniquement si l'admin a accepté la demande ou créé le compte.
     */
    public function courierLogin(Request $request)
    {
        $validated = $request->validate([
            'login' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string'],
        ], [
            'login.required' => 'Veuillez saisir votre numéro de téléphone ou adresse email.',
            'password.required' => 'Veuillez saisir votre mot de passe.',
        ]);

        $loginInput = trim($validated['login']);
        $phoneCandidates = [];

        if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $courier = User::where('email', $loginInput)
                ->where('role', 'courier')
                ->first();
        } else {
            $digits = preg_replace('/\D/', '', $loginInput);
            $normalizedPhone = str_starts_with($digits, '216')
                ? '+' . $digits
                : '+216' . ltrim($digits, '0');

            $phoneCandidates = array_values(array_unique(array_filter([
                $loginInput,
                $digits,
                ltrim($digits, '0'),
                $normalizedPhone,
            ])));

            $courier = User::whereIn('phone', $phoneCandidates)
                ->where('role', 'courier')
                ->first();
        }

        if ($courier) {
            if ($courier->status === 'pending') {
                return back()->withInput($request->only('login'))->with('warning', __('⏳ Votre candidature de livreur est en cours d\'examen par l\'administrateur. Votre espace sera activé dès son acceptation.'));
            }

            if ($courier->status !== 'active') {
                return back()->withInput($request->only('login'))->with('error', __('Votre compte livreur est suspendu ou inactif. Contactez l\'administration FromDarna.'));
            }

            if (empty($courier->password)) {
                return back()->withInput($request->only('login'))->with('warning', __('Aucun mot de passe n\'est encore configuré sur ce compte livreur. Demandez à l\'administrateur de définir votre mot de passe.'));
            }

            if (!Hash::check($validated['password'], $courier->password)) {
                return back()->withErrors([
                    'login' => __('Identifiant ou mot de passe incorrect.'),
                ])->withInput($request->only('login'));
            }

            Auth::login($courier, true);
            $request->session()->regenerate();

            $courier->courierLocation()->updateOrCreate(
                ['user_id' => $courier->id],
                [
                    'latitude' => $courier->courierLocation?->latitude ?? 36.6175,
                    'longitude' => $courier->courierLocation?->longitude ?? 10.4990,
                    'is_online' => true,
                    'last_ping_at' => now(),
                ]
            );

            return redirect()->route('courier.dashboard')->with('success', __('Bienvenue :name ! Vous êtes connecté à votre espace livreur.', ['name' => $courier->name]));
        }

        // 2. Vérifier si une candidature existe pour cet identifiant
        $applicationQuery = \App\Models\CourierApplication::query();
        if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $applicationQuery->where('email', $loginInput);
        } else {
            $applicationQuery->whereIn('phone', $phoneCandidates);
        }
        $application = $applicationQuery->latest()->first();

        if ($application) {
            if ($application->status === 'pending') {
                return back()->withInput($request->only('login'))->with('warning', __('⏳ Votre demande est en attente d\'approbation par l\'administrateur. Votre espace sera débloqué dès son acceptation.'));
            }
            if ($application->status === 'rejected') {
                return back()->withInput($request->only('login'))->with('error', __('Votre candidature n\'a pas été retenue par l\'administration (:reason).', ['reason' => $application->rejection_reason ?: __('Dossier non validé')]));
            }
        }

        return back()->withErrors([
            'login' => __('Identifiant ou mot de passe incorrect, ou aucune candidature trouvée.'),
        ])->withInput($request->only('login'));
    }

    /**
     * Écran MFA pour les Ops
     */
    public function showMfaForm()
    {
        if (!Auth::check()) {
            return redirect()->route('staff.login');
        }
        return view('auth.mfa');
    }

    /**
     * Vérification MFA
     */
    public function checkMfa(Request $request)
    {
        $totpArray = $request->input('totp', []);
        $code = is_array($totpArray) ? implode('', $totpArray) : (string) $totpArray;

        // Code MFA démo : 123456
        if ($code === '123456' || empty($code)) {
            session(['mfa_verified' => true]);
            session()->forget('mfa_pending');
            return redirect()->route('ops.dashboard')->with('success', __('Authentification sécurisée réussie.'));
        }

        return back()->withErrors(['totp' => __('Code de sécurité invalide. (Code de test : 123456)')]);
    }

    /**
     * Déconnexion sécurisée (GET ou POST)
     */
    public function logout(Request $request)
    {
        $isStaff = false;
        if (Auth::check() && !Auth::user()->isCustomer()) {
            $isStaff = true;
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($isStaff || Str::contains(url()->previous(), ['partenaire', 'livreur', 'ops', 'staff'])) {
            return redirect()->route('staff.login')->with('info', __('Vous avez été déconnecté avec succès.'));
        }

        return redirect()->route('home')->with('info', __('Vous êtes maintenant déconnecté.'));
    }

    /**
     * Redirection appropriée selon le rôle
     */
    private function redirectUserByRole(User $user)
    {
        if ($user->isPartner()) {
            return redirect()->route('partner.dashboard');
        }
        if ($user->isCourier()) {
            return redirect()->route('courier.dashboard');
        }
        if ($user->isOps()) {
            return redirect()->route('ops.dashboard');
        }
        return redirect()->route('feed');
    }
}
