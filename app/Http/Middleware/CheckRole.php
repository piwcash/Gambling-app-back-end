<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): mixed
    {
        try {
            $authUser = Auth::user();

            if (!$authUser) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            $isAdmin = $authUser instanceof \App\Models\Admin;
            $isUser     = $authUser instanceof \App\Models\User;

            $allowed = false;

            foreach ($roles as $role) {
                if ($role == 'admin' && $authUser instanceof \App\Models\Admin) {
                    $allowed = true;
                }
            
                if ($authUser instanceof \App\Models\User) {
                    if (($authUser->role ?? 'user') == $role) {
                        $allowed = true;
                    }
                }
            }

            if (!$allowed) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Access denied. This endpoint is not accessible with your account type.',
                ], 403);
            }

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 0,
                'message' => 'Unauthenticated. ' . $e->getMessage(),
            ], 401);
        }

        return $next($request);
    }
}