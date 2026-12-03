<?php

namespace App\Domain\Identity\Http\Controllers\Auth;

use App\Domain\Identity\Http\Requests\ForgotPasswordRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        $status = Password::sendResetLink(
            $request->safe()->only(['email'])
        );

        if ($status === Password::RESET_THROTTLED) {
            return back()
                ->withErrors(['email' => __($status)])
                ->onlyInput('email');
        }

        return back()->with('status', __('passwords.sent'));
    }
}
