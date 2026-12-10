<?php

namespace App\Services;

use App\Models\ErrorLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ErrorReportingService
{
    private const MAX_TRACE_LENGTH = 8000;

    /**
     * Capture and persist an unhandled or caught exception with sanitized request context.
     *
     * @param  array<string, mixed>  $extraContext
     */
    public function report(
        \Throwable $exception,
        ?Request $request = null,
        array $extraContext = [],
        string $level = 'error',
        ?string $module = null
    ): ?ErrorLog {
        $req = $request ?? (app()->bound('request') ? request() : null);

        return $this->persistRecord([
            'level' => strtolower($level),
            'module' => strtoupper($module ?: $this->detectModule($req)),
            'exception_class' => $exception::class,
            'message' => $exception->getMessage() !== '' ? $exception->getMessage() : $exception::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'stack_trace' => Str::limit($exception->getTraceAsString(), self::MAX_TRACE_LENGTH),
            'context' => array_merge($extraContext, ['code' => $exception->getCode()]),
        ], $req);
    }

    /**
     * Record a custom operational error, warning, or security event into the Error Reporting Service.
     *
     * @param  array<string, mixed>  $context
     */
    public function logMessage(
        string $level,
        string $message,
        array $context = [],
        ?Request $request = null,
        ?string $module = null
    ): ?ErrorLog {
        $req = $request ?? (app()->bound('request') ? request() : null);

        return $this->persistRecord([
            'level' => strtolower($level),
            'module' => strtoupper($module ?: $this->detectModule($req)),
            'exception_class' => 'EventReport',
            'message' => $message,
            'context' => $context,
        ], $req);
    }

    /**
     * Mark an error log record as resolved.
     */
    public function markResolved(ErrorLog $errorLog): void
    {
        $errorLog->update([
            'is_resolved' => true,
            'resolved_at' => now(),
        ]);
    }

    /**
     * Infer the application module name from the incoming request path.
     */
    private function detectModule(?Request $request): string
    {
        if (! $request) {
            return app()->runningInConsole() ? 'CLI' : 'GENERAL';
        }

        $path = ltrim($request->path(), '/');

        return match (true) {
            str_starts_with($path, 'login'),
            str_starts_with($path, 'logout'),
            str_starts_with($path, 'quick-login') => 'AUTH',
            str_starts_with($path, 'pos'),
            str_starts_with($path, 'shifts') => 'POS',
            str_starts_with($path, 'products'),
            str_starts_with($path, 'inbounds'),
            str_starts_with($path, 'suppliers'),
            str_starts_with($path, 'racks') => 'WAREHOUSE',
            str_starts_with($path, 'reports') => 'REPORTS',
            str_starts_with($path, 'users'),
            str_starts_with($path, 'settings'),
            str_starts_with($path, 'system') => 'SYSTEM',
            default => 'GENERAL',
        };
    }

    /**
     * Fail-safe DB persistence so reporting never crashes the exception handler itself.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function persistRecord(array $attributes, ?Request $request): ?ErrorLog
    {
        try {
            if (! Schema::hasTable('error_logs')) {
                return null;
            }

            $userId = Auth::check() ? Auth::id() : null;

            return ErrorLog::create([
                'level' => $attributes['level'] ?? 'error',
                'module' => $attributes['module'] ?? 'GENERAL',
                'exception_class' => $attributes['exception_class'] ?? null,
                'message' => (string) ($attributes['message'] ?? 'Unknown error'),
                'file' => isset($attributes['file']) ? Str::limit((string) $attributes['file'], 500, '') : null,
                'line' => $attributes['line'] ?? null,
                'url' => $request ? Str::limit($request->fullUrl(), 500, '') : (app()->runningInConsole() ? 'cli://artisan' : null),
                'method' => $request ? Str::limit($request->method(), 10, '') : (app()->runningInConsole() ? 'CLI' : null),
                'ip_address' => $request?->ip(),
                'user_id' => $userId,
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 500, '') : null,
                'stack_trace' => $attributes['stack_trace'] ?? null,
                'context' => $this->sanitizeContext($attributes['context'] ?? []),
                'is_resolved' => false,
            ]);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Strip sensitive keys from context before storing in the database.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $sensitiveKeys = ['password', 'password_confirmation', 'void_pin', 'default_void_pin', 'pin', '_token', 'token', 'secret'];

        foreach ($context as $key => $val) {
            if (in_array(strtolower((string) $key), $sensitiveKeys, true)) {
                $context[$key] = '[REDACTED]';
            } elseif (is_array($val)) {
                $context[$key] = $this->sanitizeContext($val);
            }
        }

        return $context;
    }
}
