<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $user?->active ? $user->only('id', 'name', 'role') : null,
            'csrf' => $request->session()->token(),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        if (! Auth::attempt($data + ['active' => true])) {
            return response()->json(['message' => 'Correo o contraseña incorrectos.'], 422);
        }

        $request->session()->regenerate();
        $login = bin2hex(random_bytes(32));
        $request->user()->forceFill(['active_login_hash' => hash('sha256', $login)])->save();
        $request->session()->put('active_login', $login);

        return $this->show($request);
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->show($request);
    }
}
