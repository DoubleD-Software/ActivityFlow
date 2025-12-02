<?php

namespace App\Http\Middleware;

use App\Enums\PhaseEnum;
use App\Models\Voter;
use App\Settings\GeneralSettings;
use Closure;
use Illuminate\Http\Request;

class EnsureFlowAccess
{
    public function handle(Request $request, Closure $next)
    {
        if (app(GeneralSettings::class)->phase !== PhaseEnum::Phase1) {
            return redirect()->route('view');
        }
        $code = session('code');
        if (!$code) {
            return redirect()->route('login');
        }
        $voter = Voter::where('code', $code)->first();
        if (!$voter) {
            session()->flush();
            return redirect()->route('login');
        }
        if ($voter->priorities()->exists()) {
            return redirect()->route('view');
        }
        return $next($request);
    }
}
