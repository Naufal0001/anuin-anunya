<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\SecurityAudit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckSchoolSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $pending = $request->session()->get('login.id');
        $challenge = $pending && $request->routeIs('two-factor.login*');
        $challenged = $challenge ? User::whereKey($pending)->first() : null;
        if (($user && ! $user->is_active) || ($challenge && (! $challenged?->is_active || ! $challenged->hasEnabledTwoFactorAuthentication()))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->withErrors(['email' => __('auth.failed')]);
        }

        if ($challenged && $request->routeIs('two-factor.login.store')) {
            Auth::guard()->setRememberDuration((int) ($challenged->idleSeconds() / 60));
        }
        if ($user) {
            $now = now()->getTimestamp();
            $last = $request->session()->get('school.last_activity', $now);
            if ($now - $last >= $user->idleSeconds()) {
                SecurityAudit::record('session.expired', $user, $user);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $request->expectsJson()
                    ? response()->json(['message' => 'Sesi berakhir.'], 401)
                    : to_route('login')->with('status', 'Sesi berakhir karena tidak ada aktivitas. Silakan masuk kembali.');
            }
            if (! $request->routeIs('session.status') || ! $request->session()->has('school.last_activity')) {
                $request->session()->put('school.last_activity', $now);
            }
        }

        if ($user?->requiresTwoFactorSetup() && ! $request->routeIs(
            'two-factor.setup', 'two-factor.enable', 'two-factor.qr-code', 'two-factor.secret-key',
            'two-factor.confirm', 'password.confirm', 'password.confirm.store',
            'passkey.confirm-options', 'passkey.confirm', 'session.status', 'session.continue', 'logout'
        )) {
            return to_route('two-factor.setup');
        }

        if ($user?->role?->code === 'admin') {
            abort_if($request->routeIs('two-factor.disable'), 403);
            abort_if($request->routeIs('two-factor.enable') && $user->hasEnabledTwoFactorAuthentication(), 403);
            if (Auth::viaRemember()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return to_route('login');
            }
        }

        return $next($request);
    }
}
