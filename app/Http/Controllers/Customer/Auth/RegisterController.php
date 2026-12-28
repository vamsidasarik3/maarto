<?php

namespace App\Http\Controllers\Customer\Auth;

use App\Http\Controllers\Controller;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RegisterController extends Controller
{
    public function __construct(private readonly ReferralService $referralService)
    {
    }

    public function showRegistrationForm(Request $request): RedirectResponse
    {
        $captured = $this->referralService->captureReferralCode($request);

        return redirect()->route('login', $captured ? ['ref' => $captured] : []);
    }
}
