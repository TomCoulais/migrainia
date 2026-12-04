<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ouvre une session web depuis l'app mobile à partir d'un lien signé
 * (généré par POST /api/app/web-session avec le token Sanctum de l'app).
 */
class AppSessionController extends Controller
{
    public function __invoke(Request $request, User $user): RedirectResponse
    {
        Auth::guard('web')->login($user, remember: true);
        $request->session()->regenerate();

        $to = in_array($request->query('to'), ['calendar', 'stats', 'settings.profile'], true)
            ? $request->query('to')
            : 'calendar';

        $theme = in_array($request->query('theme'), ['light', 'dark', 'system'], true) ? $request->query('theme') : null;

        return redirect()->route($to, array_filter(['theme' => $theme]));
    }
}
