<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'admin' && $request->user()?->is_active, 403);
        $ready = Schema::hasTable('activity_logs');
        if (!$ready) {
            return view('audit.index', compact('ready'));
        }
        $endRules = ['nullable', 'date_format:Y-m-d'];
        if ($request->filled('start_date')) {
            $endRules[] = 'after_or_equal:start_date';
        }
        $filters = $request->validate([
            'action' => ['nullable', Rule::in(array_keys(ActivityLog::LABELS))],
            'user' => 'nullable|string|max:100',
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => $endRules,
        ]);
        $logs = ActivityLog::query()
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filters['user'] ?? null, fn ($q, $v) => $q->where('user_name', 'like', "%{$v}%"))
            ->when($filters['start_date'] ?? null, fn ($q, $v) => $q->whereDate('occurred_at', '>=', $v))
            ->when($filters['end_date'] ?? null, fn ($q, $v) => $q->whereDate('occurred_at', '<=', $v))
            ->orderByDesc('occurred_at')->orderByDesc('id')->paginate(20)->withQueryString();
        return view('audit.index', compact('ready', 'logs', 'filters') + ['labels' => ActivityLog::LABELS]);
    }
}
