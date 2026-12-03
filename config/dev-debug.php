<?php

return [
    'enabled' => (bool) env('DEV_DEBUG_ENABLED', false),
    'request' => (bool) env('DEV_DEBUG_REQUEST', true),
    'sql' => (bool) env('DEV_DEBUG_SQL', true),
    'livewire' => (bool) env('DEV_DEBUG_LIVEWIRE', true),
    'performance' => (bool) env('DEV_DEBUG_PERFORMANCE', true),
    'slow_query_ms' => (float) env('DEV_DEBUG_SLOW_QUERY_MS', 500),
];
