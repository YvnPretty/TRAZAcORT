<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\NewPassword;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(User::latest()->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => NewPassword::rules(),
            'role' => ['required', 'in:administrador,gestor,colaborador,cliente,auditor,usuario'],
            'customer_id' => [
                Rule::excludeIf($request->input('role') !== 'cliente'),
                'nullable', 'integer', Rule::exists('customers', 'id')->where('active', true),
            ],
            'active' => ['sometimes', 'boolean'],
        ], NewPassword::MESSAGES);
        $validated['password'] = Hash::make($validated['password']);

        return response()->json(User::create($validated), 201);
    }
}
