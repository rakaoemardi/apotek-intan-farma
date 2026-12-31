<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class RecordActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $action = $request->route()?->getName();
        if (!isset(ActivityLog::LABELS[$action]) || $request->isMethodSafe() || !Schema::hasTable('activity_logs')) {
            return $next($request);
        }

        $actorBefore = $request->user();
        $handle = function () use ($request, $next, $action, $actorBefore): Response {
            $response = $next($request);
            if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 400) {
                return $response;
            }
            $actor = $action === 'login.authenticate' ? $request->user() : $actorBefore;
            if (!$actor || ($action === 'login.authenticate' && $actorBefore)) {
                return $response;
            }
            // Only recorded successful operations, not validation errors or denied requests.
            $flashed = (array) $request->session()->get('_flash.new', []);
            if (!in_array($action, ['login.authenticate', 'logout'], true)
                && (!in_array('success', $flashed, true) || in_array('errors', $flashed, true))) {
                return $response;
            }
            $target = $request->attributes->get('audit_target');
            if (!$target) {
                $parts = [];
                foreach ($request->route()->parameters() as $key => $value) {
                    $value = $value instanceof Model ? $value->getKey() : $value;
                    if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                        $parts[] = $key.':'.$value;
                    }
                }
                $target = $parts ? implode('; ', $parts) : null;
            }
            ActivityLog::create([
                'user_id' => $actor->id, 'user_name' => $actor->name, 'user_role' => $actor->role,
                'action' => $action, 'target' => $target, 'occurred_at' => now(),
            ]);
            return $response;
        };

        // Make audit and successful data mutation atomic. Authentication uses session
        // state instead, so it is logged only after a successful login/logout.
        if (in_array($action, ['login.authenticate', 'logout'], true)) {
            return $handle();
        }
        return DB::transaction($handle);
    }
}
