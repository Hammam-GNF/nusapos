<?php

namespace App\Http\Middleware;

use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStoreSetupComplete
{
    /**
     * Ensure the initial store has been created.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasRole('owner')) {
            return $next($request);
        }

        $hasStore = Store::query()->exists();

        if (! $hasStore && $request->routeIs('dashboard')) {
            return redirect()->route('store.setup');
        }

        if ($hasStore && $request->routeIs('store.setup')) {
            return redirect()->route('dashboard');
        }

        return $next($request);
    }
}
