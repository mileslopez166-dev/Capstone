<?php

namespace App\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WriteRequestLimits
{
    public static function forRequest(Request $request): array
    {
        $route = $request->route();
        $name = $route?->getName() ?? $route?->uri() ?? $request->path();
        $actor = $request->user() ? 'user:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip();
        $profile = match (true) {
            $request->is('login') => 'login_per_ip',
            $request->is('confirm-password') || in_array($name, ['password.email', 'password.store', 'password.confirm'], true) => 'recovery_per_ip',
            Str::endsWith($name, ['.progress', '.save']) => 'autosave',
            Str::endsWith($name, '.submit') => 'submission',
            $name === 'notifications.mark-read' => 'notification',
            Str::startsWith($name, 'admin.ai-models.') => 'evaluation',
            default => 'default',
        };
        $limits = [
            Limit::perMinute(config('request_limits.total_per_minute'))->by('total:'.$actor),
            Limit::perMinute(config('request_limits.'.$profile.'_per_minute'))->by('route:'.$name.':'.$actor),
        ];
        if ($request->is('login') || in_array($name, ['password.email', 'password.store'], true)) {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower(trim($email)) : '';
            // The account bucket is independent of IP, including forwarded headers.
            // Cache keys never contain the email address itself.
            $limit = $request->is('login') ? 'login_per_email_per_minute' : 'recovery_per_email_per_minute';
            $limits[] = Limit::perMinute(config('request_limits.'.$limit))
                ->by('account:'.$name.':'.hash('sha256', $email));
        }

        return $limits;
    }
}
