<?php

namespace Errly\LaravelErrly\Services;

use Errly\LaravelErrly\Support\SensitiveDataRedactor;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ErrorContextService
{
    public function gather(): array
    {
        $context = [
            'timestamp' => now()->toISOString(),
            'environment' => app()->environment(),
        ];

        if (config('errly.notifications.include_server_info')) {
            $context['server'] = gethostname();
        }

        if (config('errly.context.include_user') && $this->hasAuthenticatedUser()) {
            $context['user'] = $this->getUserContext();
        }

        if (config('errly.context.include_request') && $this->hasRequest()) {
            $context['request'] = $this->getRequestContext(request());
        }

        return $context;
    }

    protected function hasAuthenticatedUser(): bool
    {
        try {
            return Auth::check();
        } catch (Throwable) {
            return false;
        }
    }

    protected function hasRequest(): bool
    {
        try {
            return app()->bound('request') && request() instanceof Request;
        } catch (Throwable) {
            return false;
        }
    }

    protected function getUserContext(): array
    {
        $user = Auth::user();

        return array_filter([
            'id' => $user?->getAuthIdentifier(),
            'email' => $this->getUserEmail($user),
            'name' => $this->getUserName($user),
        ]);
    }

    protected function getUserEmail($user): ?string
    {
        if (! $user) {
            return null;
        }

        // Try different methods to get email
        if (isset($user->email)) {
            return $user->email;
        }

        if ($user instanceof MustVerifyEmail) {
            return $user->getEmailForVerification();
        }

        return null;
    }

    protected function getUserName($user): ?string
    {
        if (! $user) {
            return null;
        }

        return $user->name ?? $user->username ?? null;
    }

    protected function getRequestContext(Request $request): array
    {
        $context = [
            'url' => $request->fullUrl(),
            'method' => $request->method(),
        ];

        if (config('errly.context.include_client_info')) {
            $context['ip'] = $request->ip();
            $context['user_agent'] = $request->userAgent();
        }

        if (config('errly.context.include_headers')) {
            $context['headers'] = $this->getSafeHeaders($request);
        }

        if (config('errly.context.include_input')) {
            $context['input'] = $this->getSafeInput($request);
        }

        return $context;
    }

    protected function getSafeHeaders(Request $request): array
    {
        $headers = $request->headers->all();
        $sensitiveHeaders = config('errly.context.sensitive_headers', [
            'authorization',
            'cookie',
            'set-cookie',
            'x-api-key',
            'x-auth-token',
            'x-csrf-token',
            'x-xsrf-token',
        ]);

        foreach ($sensitiveHeaders as $header) {
            unset($headers[strtolower($header)]);
        }

        return $headers;
    }

    protected function getSafeInput(Request $request): array
    {
        $input = $request->all();
        $sensitiveFields = config('errly.context.sensitive_fields', []);

        return SensitiveDataRedactor::redactArray($input, $sensitiveFields);
    }
}
