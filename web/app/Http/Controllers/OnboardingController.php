<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The guided tour is shown once; finishing or skipping it marks the user as onboarded. */
class OnboardingController extends Controller
{
    public function complete(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['onboarded_at' => now()])->save();

        return back();
    }
}
