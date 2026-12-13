<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): RedirectResponse|View
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim($credentials['email']);
        $field = str_contains($identifier, '@') ? 'email' : 'diagonal';
        $normalizedIdentifier = $field === 'email'
            ? mb_strtolower($identifier)
            : mb_strtoupper($identifier);
        $authenticated = Auth::attempt([
            $field => $normalizedIdentifier,
            'password' => $credentials['password'],
            'account_status' => User::ACCOUNT_STATUS_APPROVED,
        ]);

        if (! $authenticated) {
            throw ValidationException::withMessages([
                'email' => 'No se pudo iniciar sesión. Revisa tus credenciales y confirma que tu cuenta ya haya sido aprobada.',
            ]);
        }

        $request->session()->regenerate();

        $user = $request->user();
        AuditLog::record('auth.login', $user, $user);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
