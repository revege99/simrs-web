<?php

namespace App\Support;

use Closure;
use PDOException;

trait ObservesDevDebugQueries
{
    protected function run($query, $bindings, Closure $callback)
    {
        $debugger = app(DevDebugger::class);
        if (! $debugger->collecting()) {
            return parent::run($query, $bindings, $callback);
        }

        try {
            $result = parent::run($query, $bindings, $callback);
        } catch (PDOException $error) {
            $debugger->exception($error, $this->getName(), $query);

            throw $error;
        }

        if ($result === [] && config('dev-debug.sql')) {
            $debugger->emptyQuery($this->getName(), $query);
        }

        return $result;
    }
}
