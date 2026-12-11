<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Get locale from session, default to 'en'
        $locale = $request->session()->get('locale', 'en');
        
        // Validate locale against supported locales
        $supportedLocales = ['en', 'th'];
        if (!in_array($locale, $supportedLocales)) {
            $locale = 'en';
            // Set the default locale in session if it's invalid
            $request->session()->put('locale', $locale);
        }
        
        // Set the application locale
        app()->setLocale($locale);
        
        return $next($request);
    }
}
