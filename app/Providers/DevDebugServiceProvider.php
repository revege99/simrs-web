<?php

namespace App\Providers;

use App\Support\DevDebugger;
use App\Support\ObservesDevDebugQueries;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\MariaDbConnection;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Component;

use function Livewire\on;

class DevDebugServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(DevDebugger::class);
        if (! DevDebugger::enabled()) {
            return;
        }
        foreach (['mariadb', 'mysql', 'sqlite'] as $driver) {
            if (Connection::getResolver($driver) !== null) {
                continue;
            }
            Connection::resolverFor($driver, static fn (...$config): Connection => match ($driver) {
                'mariadb' => new class(...$config) extends MariaDbConnection
                {
                    use ObservesDevDebugQueries;
                },
                'mysql' => new class(...$config) extends MySqlConnection
                {
                    use ObservesDevDebugQueries;
                },
                'sqlite' => new class(...$config) extends SQLiteConnection
                {
                    use ObservesDevDebugQueries;
                },
            });
        }
    }

    public function boot(): void
    {
        if (! DevDebugger::enabled()) {
            return;
        }

        if (config('dev-debug.sql')) {
            Event::listen(QueryExecuted::class, fn (QueryExecuted $event) => app(DevDebugger::class)->query($event));
        }
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            if ($event->level === 'warning') {
                app(DevDebugger::class)->write('WARNING', 'Aplikasi mencatat peringatan.');
            } elseif (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)
                && ! ($event->context['exception'] ?? null) instanceof \Throwable) {
                app(DevDebugger::class)->write('ERROR', 'Aplikasi mencatat kesalahan.');
            }
        });

        on('mount', fn (Component $component) => app(DevDebugger::class)->livewire($component->getName(), 'mount'));
        on('hydrate', fn (Component $component) => app(DevDebugger::class)->livewire($component->getName(), 'hydrate'));
        on('call', function (Component $component, string $method): void {
            $action = method_exists($component, $method) || $method === '__dispatch' ? $method : '[method tidak ditemukan]';
            app(DevDebugger::class)->livewire($component->getName(), $action);
        });
    }
}
