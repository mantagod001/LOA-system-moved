<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\LoaRequest;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDepartmentScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        $loa = $request->route('loaRequest');

        if (! $loa instanceof LoaRequest) {
            return $next($request);
        }

        if ($user->role->is(UserRole::ProgramCoordinator)) {
            if ($user->program_id && $loa->requiresProgramCoordinator() && (int) $loa->program_id === (int) $user->program_id) {
                return $next($request);
            }

            abort(403, 'You may only access LOA requests from your assigned program.');
        }

        if ($user->role->is(UserRole::DepartmentHead)) {
            if ($user->department_id && (int) $loa->department_id === (int) $user->department_id) {
                return $next($request);
            }

            abort(403, 'You may only access LOA requests from your own department.');
        }

        return $next($request);
    }
}
