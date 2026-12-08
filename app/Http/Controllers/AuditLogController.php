<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:80'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $query = AuditLog::query()
            ->select(['id', 'user_id', 'action', 'description', 'ip_address', 'created_at'])
            ->with('user:id,name');

        if ($action = $filters['action'] ?? null) {
            $query->where('action', $action);
        }

        if ($userId = $filters['user_id'] ?? null) {
            $query->where('user_id', $userId);
        }

        if ($date = $filters['date'] ?? null) {
            $query->whereDate('created_at', $date);
        }

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $query->where(function (Builder $searchQuery) use ($search): void {
                $searchQuery->where('description', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function (Builder $userQuery) use ($search): void {
                        $userQuery->where('name', 'like', '%'.$search.'%');
                    });
            });
        }

        $logs = $query->latest('id')->paginate(20)->withQueryString();
        $users = User::orderBy('name')->get();
        $actions = AuditLog::query()
            ->select('action')
            ->whereRaw('LOWER(action) NOT IN (?, ?, ?)', ['login', 'logout', 'certificate_download'])
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->map(fn (string $action): array => [
                'value' => $action,
                ...AuditLog::actionPresentation($action),
            ])
            ->values();
        $hasActiveFilters = ($filters['action'] ?? '') !== ''
            || ($filters['user_id'] ?? '') !== ''
            || ($filters['date'] ?? '') !== ''
            || $search !== '';

        return view('audit.index', compact('logs', 'users', 'actions', 'hasActiveFilters', 'search'));
    }
}
