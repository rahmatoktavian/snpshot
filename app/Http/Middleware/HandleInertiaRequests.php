<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [...parent::share($request), 'auth' => ['user' => $request->user()?->only(['id', 'name', 'email'])], 'flash' => ['success' => fn () => $request->session()->get('success'), 'error' => fn () => $request->session()->get('error')], 'urls' => ['home' => route('pipelines.index'), 'create' => route('pipelines.create'), 'tools' => route('tools.index'), 'logout' => route('logout')]];
    }
}
