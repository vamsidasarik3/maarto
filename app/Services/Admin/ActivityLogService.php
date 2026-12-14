<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogService
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'password_confirmation',
        'current_password',
        'new_password',
        'remember_token',
        'token',
        '_token',
        'csrf_token',
        'session_id',
        'authorization',
        'secret',
        'api_key',
    ];

    public function log(
        string $module,
        string $description,
        ?Model $subject = null,
        array $properties = [],
        ?AdminUser $causer = null,
        ?string $event = null
    ): void {
        $causer = $causer ?? (Auth::guard('admin')->user() instanceof AdminUser ? Auth::guard('admin')->user() : null);

        $safeProperties = $this->sanitize($properties);

        if (request()) {
            $safeProperties['ip_address'] = request()->ip();
        }

        $logger = activity($module)
            ->withProperties($safeProperties);

        if ($causer) {
            $logger->causedBy($causer);
        }

        if ($subject) {
            $logger->performedOn($subject);
        }

        if ($event) {
            $logger->event($event);
        }

        $logger->log($description);
    }

    private function sanitize(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitize($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
