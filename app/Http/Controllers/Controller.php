<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function saved(Request $request, string $route, string $message, mixed $parameters = []): RedirectResponse|JsonResponse
    {
        return $request->expectsJson() ? response()->json(['message' => $message, 'redirect' => route($route, $parameters)])
            : to_route($route, $parameters)->with('status', $message);
    }
}
