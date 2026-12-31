<?php

namespace App\Http\Middleware;

use App\Models\User;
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
        if (($user && ! $user->is_active) || ($pending && $request->routeIs('two-factor.login*') && ! User::whereKey($pending)->where('is_active', true)->exists())) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->withErrors(['email' => __('auth.failed')]);
        }

        return $next($request);
    }
}
