<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->hasVerifiedEmail() && ! $user->hasVerifiedPhone()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Your email or mobile number is not verified.'], 403);
            }

            return redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
