<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->isEnabled()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Your account has been disabled.'], 403);
            }

            return redirect()->route('login')->withErrors(['email' => 'Your account has been disabled.']);
        }

        return $next($request);
    }
}
