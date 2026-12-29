<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiDomainException;
use App\Models\SystemSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Holds back accounts on a temporary password, and changes during maintenance. */
class EnsureAccountReady
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/v1/auth/me', 'api/v1/auth/password', 'api/v1/auth/logout')) {
            return $next($request);
        }

        $user = $request->user();
        if ($user->must_change_password) {
            throw new ApiDomainException('PASSWORD_CHANGE_REQUIRED', 'Set your own password before using Tracely.', 403);
        }
        if (! $request->isMethodSafe() && $user->role !== 'ict_admin' && SystemSetting::getBool('maintenance_mode')) {
            throw new ApiDomainException('MAINTENANCE', 'Tracely is under maintenance. You can view documents, but changes are paused.', 503);
        }

        return $next($request);
    }
}
