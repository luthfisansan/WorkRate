<?php

namespace App\Domain\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403, 'Anda harus masuk untuk mengakses fitur ini.');
        }

        foreach ($permissions as $permissionGroup) {
            $candidates = array_filter(explode('|', $permissionGroup));
            $authorized = false;

            foreach ($candidates as $permission) {
                if ($user->can(trim($permission))) {
                    $authorized = true;

                    break;
                }
            }

            if (! $authorized) {
                abort(403, 'Anda tidak memiliki izin untuk mengakses halaman atau aksi ini.');
            }
        }

        return $next($request);
    }
}
