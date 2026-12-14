<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CustomerGuest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->check()) {
            $customer = Auth::guard('web')->user();
            if ($customer && ! $customer->trashed() && $customer->isActive()) {
                return redirect()->route('dashboard');
            }

            Auth::guard('web')->logout();
        }

        return $next($request);
    }
}
