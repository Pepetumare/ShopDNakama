<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PrivateNoStore
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('housekeeping', 'housekeeping/*', 'checkout', 'checkout/mercadopago/*', 'pedido/consulta/*', 'mi-cuenta/*')) {
            return $next($request);
        }

        $response = $next($request);

        return $response->withHeaders([
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'Vary' => 'Cookie, Authorization',
        ]);
    }
}
