<?php

namespace App\Support;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\View\ViewException;
use PDOException;
use Throwable;
use WeakMap;

class DevDebugger
{
    private array $entries = [];

    private bool $truncated = false;

    private ?string $requestId = null;

    private array $route = [];

    private array $component = [];

    private array $connections = [];

    private ?WeakMap $reported = null;

    public static function enabled(): bool
    {
        return app()->environment('local') && config('dev-debug.enabled');
    }

    public function collecting(): bool
    {
        return $this->requestId !== null;
    }

    public function startRequest(): void
    {
        $this->requestId = (string) Str::uuid();
        $this->entries = [];
        $this->truncated = false;
        $this->route = [];
        $this->component = [];
        $this->connections = [];
        $this->reported = new WeakMap;
    }

    public function finishRequest(): void
    {
        $this->requestId = null;
        $this->entries = [];
        $this->route = [];
        $this->component = [];
        $this->connections = [];
        $this->reported = null;
    }

    public function route(string $method, string $uri, ?string $name): void
    {
        $this->route = ['route' => $name, 'uri' => '/'.ltrim($uri, '/')];
        if (config('dev-debug.request')) {
            $method = in_array($method, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], true) ? $method : 'OTHER';
            $this->write('REQUEST', $method.' '.$this->route['uri']);
        }
    }

    public function livewire(string $name, string $action): void
    {
        $this->component = ['component' => $name, 'action' => $action];
        if (config('dev-debug.livewire')) {
            $this->write('LIVEWIRE', $name.' · '.$action);
        }
    }

    public function query(QueryExecuted $event): void
    {
        if (! $this->collecting()) {
            return;
        }
        $connection = $event->connectionName;
        if (! isset($this->connections[$connection])) {
            $this->connections[$connection] = true;
            $this->write('DATABASE', 'Koneksi menjalankan query', ['connection' => $connection]);
        }
        $sql = $this->safeSql($event->sql);
        $context = ['connection' => $connection, 'duration_ms' => round($event->time ?? 0, 2), 'sql' => $sql];
        $this->write('SQL', 'Query selesai', $context);
        if ($event->time >= config('dev-debug.slow_query_ms')) {
            preg_match('/\b(?:FROM|INTO|UPDATE|JOIN)\s+([\x60\w.]+)/i', $sql, $table);
            $this->write('WARNING', 'Slow query detected', $context + ['table' => $table[1] ?? null]);
        }
    }

    public function emptyQuery(string $connection, string $sql): void
    {
        $this->write('SQL', 'Query berhasil, 0 baris hasil', ['connection' => $connection, 'sql' => $this->safeSql($sql)]);
    }

    public function exception(Throwable $error, ?string $connection = null, ?string $query = null): void
    {
        if (! $this->collecting()) {
            return;
        }
        $this->reported ??= new WeakMap;
        if (isset($this->reported[$error])) {
            return;
        }
        $this->reported[$error] = true;

        $database = $error;
        while (! $database instanceof PDOException && $database->getPrevious() !== null) {
            $database = $database->getPrevious();
        }
        if ($database instanceof PDOException && $database !== $error && isset($this->reported[$database])) {
            return;
        }
        $context = [
            'exception' => $error::class,
            'file' => $this->relativeFile($error->getFile()),
            'line' => $error->getLine(),
        ];
        if ($database instanceof PDOException) {
            $state = (string) ($database->errorInfo[0] ?? $database->getCode());
            $state = preg_match('/^[A-Z0-9]{5}$/D', $state) ? $state : null;
            $code = filter_var($database->errorInfo[1] ?? null, FILTER_VALIDATE_INT);
            $driverMessage = (string) ($database->errorInfo[2] ?? '');
            $sql = $this->safeSql($database instanceof QueryException ? $database->getSql() : ($query ?? ''));
            $message = match (true) {
                $state === '42S22' || $code === 1054 || str_contains($driverMessage, 'no such column') => $this->missingDatabaseObject('Kolom', $driverMessage, $sql),
                $state === '42S02' || $code === 1146 || str_contains($driverMessage, 'no such table') => $this->missingDatabaseObject('Tabel', $driverMessage, $sql),
                in_array($code, [1044, 1045, 1049, 2002, 2003, 2006, 2013], true) || str_starts_with($state ?? '', '08') => 'Koneksi database gagal atau terputus.',
                default => 'Query atau driver database gagal.',
            };
            $this->write('SQL ERROR', $message, $context + [
                'sqlstate' => $state,
                'driver_code' => $code === false ? null : $code,
                'connection' => $database instanceof QueryException ? $database->getConnectionName() : $connection,
                'sql' => $sql,
            ]);

            return;
        }

        $view = $error instanceof ViewException;
        $cause = $view ? ($error->getPrevious() ?? $error) : $error;
        $message = match (true) {
            str_contains($cause->getMessage(), 'Undefined variable') => 'Variabel yang diperlukan belum tersedia.',
            str_contains($cause::class, 'MethodNotFound') => 'Method Livewire tidak ditemukan.',
            str_contains($cause::class, 'PropertyNotFound') => 'Property Livewire tidak ditemukan.',
            $view => 'Rendering Blade gagal.',
            default => 'Terjadi exception PHP atau Laravel.',
        };
        $this->write($view ? 'VIEW ERROR' : 'ERROR', $message, $context);
    }

    private function missingDatabaseObject(string $label, string $driverMessage, string $sql): string
    {
        $pattern = $label === 'Tabel'
            ? "/(?:^Table '([A-Za-z_][A-Za-z0-9_.]{0,128})' doesn't exist|^no such table: ([A-Za-z_][A-Za-z0-9_.]{0,128})$)/i"
            : "/(?:^Unknown column '([A-Za-z_][A-Za-z0-9_.]{0,128})'|^no such column: ([A-Za-z_][A-Za-z0-9_.]{0,128})$)/i";
        if (preg_match($pattern, $driverMessage, $matches)) {
            $identifier = $matches[1] ?: ($matches[2] ?? '');
            $segments = explode('.', $identifier);
            $object = end($segments);
            if ($object !== '' && preg_match('/(?<![\w])'.preg_quote($object, '/').'(?![\w])/i', $sql)) {
                return $label.' `'.$object.'` tidak ditemukan.';
            }
        }

        return $label.' database tidak ditemukan.';
    }

    public function hasErrors(): bool
    {
        return array_intersect(['SQL ERROR', 'VIEW ERROR', 'ERROR'], array_column($this->entries, 'category')) !== [];
    }

    public function write(string $category, string $message, array $context = []): void
    {
        if (! $this->collecting()) {
            return;
        }
        $important = in_array($category, ['REQUEST', 'SQL ERROR', 'VIEW ERROR', 'ERROR', 'SUCCESS', 'PERFORMANCE'], true);
        if (count($this->entries) >= ($important ? 48 : 32)) {
            $this->truncated = true;

            return;
        }
        $this->entries[] = ['category' => $category, 'message' => $message] + $this->component + $context;
    }

    public function encode(): string
    {
        $priority = ['SQL ERROR' => 0, 'VIEW ERROR' => 0, 'ERROR' => 1, 'REQUEST' => 1, 'SUCCESS' => 2, 'PERFORMANCE' => 2];
        $ordered = $this->entries;
        uasort($ordered, fn (array $a, array $b): int => ($priority[$a['category']] ?? 3) <=> ($priority[$b['category']] ?? 3));
        $size = 0;
        $kept = [];
        foreach ($ordered as $index => $entry) {
            $cost = strlen(json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES) ?: '') + 1;
            if ($size + $cost > 2400) {
                $this->truncated = true;

                continue;
            }
            $kept[$index] = $entry;
            $size += $cost;
        }
        ksort($kept);

        return base64_encode(json_encode([
            'requestId' => $this->requestId, ...$this->route, 'entries' => array_values($kept), 'truncated' => $this->truncated,
        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES) ?: '{}');
    }

    private function safeSql(string $sql): string
    {
        if (! preg_match('/^\s*(select|insert|update|delete|replace|with|show|explain|pragma)\b/i', $sql)) {
            return '[SQL non-DML disamarkan]';
        }
        $safe = preg_replace(
            '~\/\*[\s\S]*?(?:\*\/|$)|--[^\r\n]*|\#[^\r\n]*|\x27(?:\\\\[\s\S]|\x27\x27|[^\x27\\\\])*(?:\x27|$)|"(?:\\\\[\s\S]|""|[^"\\\\])*(?:"|$)|\b(?:0[xX][a-fA-F0-9]+|[0-9]+(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?)\b~',
            '?',
            $sql,
        );

        return Str::limit(preg_replace('/[\x00-\x20\x7f]+/', ' ', trim($safe ?? '')) ?? '', 1600);
    }

    private function relativeFile(string $file): ?string
    {
        $file = str_replace('\\', '/', $file);
        $base = str_replace('\\', '/', base_path()).'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : null;
    }
}
