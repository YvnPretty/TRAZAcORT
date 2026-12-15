<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RegistrationController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', 'in:cliente,colaborador'],
            'customer_id' => ['prohibited'],
        ], [
            'role.required' => 'Elige un tipo de cuenta.',
            'role.in' => 'Elige Cliente o Colaborador.',
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $user = DB::transaction(function () use ($data): User {
            $customer = $data['role'] === 'cliente'
                ? Customer::create(['name' => $data['name'], 'email' => $data['email'], 'active' => true])
                : null;

            return User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $data['role'],
                'customer_id' => $customer?->id,
                'active' => true,
            ]);
        });

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'user' => $user->only('id', 'name', 'role'),
            'csrf' => $request->session()->token(),
        ], 201)->header('Cache-Control', 'no-store');
    }
}
