<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    private const PHONE = ['required', 'string', 'max:30', 'regex:/\A(?:[0-9](?:[ -]?[0-9]){9}|\+[1-9](?:[ -]?[0-9]){9,14})\z/'];
    private const MESSAGES = [
        'phone.required' => 'El teléfono es obligatorio.',
        'phone.regex' => 'Usa 10 dígitos o de 10 a 15 con prefijo +. Puedes separar con espacios o guiones.',
    ];

    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        return response()->json(Customer::withCount('projects')->latest()->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => self::PHONE,
            'active' => ['sometimes', 'boolean'],
        ], self::MESSAGES);

        return response()->json(Customer::create($validated), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Customer $customer): JsonResponse
    {
        return response()->json($customer->loadCount('projects'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Customer $customer): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => $customer->phone ? ['sometimes', ...self::PHONE] : self::PHONE,
            'active' => ['sometimes', 'boolean'],
        ], self::MESSAGES);

        $customer->update($validated);

        return response()->json($customer);
    }
}
