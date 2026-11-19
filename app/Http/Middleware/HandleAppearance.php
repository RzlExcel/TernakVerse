<?php

namespace App\Http\Middleware;

use App\Services\SystemGovernanceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (app(SystemGovernanceService::class)->isFeatureEnabled('dark_mode_forced')) {
            View::share('appearance', 'dark');

            return $next($request);
        }

        $appearance = $request->cookie('appearance');
        $allowedAppearances = ['light', 'dark', 'system'];

        View::share(
            'appearance',
            in_array($appearance, $allowedAppearances, true) ? $appearance : 'system'
        );

        return $next($request);
    }
}
