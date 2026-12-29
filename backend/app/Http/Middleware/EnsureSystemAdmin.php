<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Portal actions that control accounts or the whole system are for System Admins only. */
class EnsureSystemAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = User::query()->find((string) $request->session()->get('admin_portal_user_id', ''));
        if ($admin?->role !== 'ict_admin') {
            return redirect()
                ->route($admin ? 'admin.dashboard' : 'admin.login')
                ->with('admin_error', 'Only a System Admin can do that.');
        }

        return $next($request);
    }
}
