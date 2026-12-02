<?php

namespace App\Http;

use Illuminate\Foundation\Vite;

class BrowserVite extends Vite
{
    public function isRunningHot(): bool
    {
        $request = request();

        return ! $request->isSecure()
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]', '::1'], true)
            && parent::isRunningHot();
    }
}
