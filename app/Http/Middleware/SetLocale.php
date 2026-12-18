<?php

namespace App\Http\Middleware;

use Closure;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Choisit la langue de l'interface (fr | ar) :
 *  1. langue choisie via le bouton FR / ع (session),
 *  2. sinon la langue enregistrée dans le compte de l'utilisateur connecté,
 *  3. sinon le français.
 *
 * Les portails Partenaire et Ops ne sont traduits qu'en français : ils restent toujours en FR.
 */
class SetLocale
{
    public const SUPPORTED = ['fr', 'ar'];

    /** Routes jamais traduites (back-offices). */
    private const FRENCH_ONLY = ['partner.*', 'ops.*', 'staff.mfa*'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs(...self::FRENCH_ONLY)) {
            App::setLocale('fr');
            Carbon::setLocale('fr');

            return $next($request);
        }

        $locale = $request->session()->get('locale');

        if (! in_array($locale, self::SUPPORTED, true)) {
            $locale = $request->user()?->language;
        }

        if (! in_array($locale, self::SUPPORTED, true)) {
            $locale = config('app.locale', 'fr');
        }

        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
