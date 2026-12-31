<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class EnsureHubTablesExist
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Schema::hasTable('hub_districts')) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'status' => 'unavailable',
                    'message' => 'Modul Kabupaten Gateway Hub tidak aktif pada deployment Kecamatan ini.',
                ], 503);
            }

            return response()->view('errors.503', [
                'message' => 'Modul Kabupaten Gateway Hub tidak aktif pada deployment Kecamatan ini.',
            ], 503);
        }

        return $next($request);
    }
}
