<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AdminGuest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('admin')->check()) {
            $admin = Auth::guard('admin')->user();
            if ($admin && ! $admin->trashed() && $admin->isActive()) {
                return redirect()->route('admin.dashboard');
            }

            Auth::guard('admin')->logout();
        }

        return $next($request);
    }
}
