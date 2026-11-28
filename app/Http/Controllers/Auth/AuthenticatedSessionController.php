<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RestrictWorkshopOnly;
use App\Http\Requests\Auth\LoginRequest;
use App\Providers\RouteServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        $view = config('branding.commercial') ? 'auth.commercial-login' : 'auth.login';
        return view($view);
    }

    /**
     * Handle an incoming authentication request.
     *
     * @param  \App\Http\Requests\Auth\LoginRequest  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(LoginRequest $request)
    {
        $request->authenticate();

        $request->session()->regenerate();

        // Mode atelier choisi explicitement au login : il l'emporte sur la page
        // mémorisée avant la connexion (url.intended), sinon une page de bureau
        // rechargée après une déconnexion renverrait l'opérateur hors de l'atelier.
        // Un opérateur « atelier seulement » y va quel que soit le mode choisi.
        if ($request->input('modeView') === 'workshop' || RestrictWorkshopOnly::applies($request->user())) {
            $request->session()->forget('url.intended');

            return redirect()->to(RouteServiceProvider::WORKSHOP);
        }

        return redirect()->intended(RouteServiceProvider::HOME);
    }

    /**
     * Destroy an authenticated session.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
