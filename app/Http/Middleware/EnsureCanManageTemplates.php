<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCanManageTemplates
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $canUseAssignedUnitDesigner = $user?->isOperator()
            && $user->organizational_unit_id !== null
            && $request->routeIs(
                'templates.index',
                'templates.designer',
                'templates.designer.update',
                'templates.duplicate',
                'templates.preview',
                'templates.live-preview',
            );

        if (! $user || (! $user->canManageTemplates() && ! $canUseAssignedUnitDesigner)) {
            abort(403, 'No tiene permisos para gestionar plantillas institucionales.');
        }

        return $next($request);
    }
}
