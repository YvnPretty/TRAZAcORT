<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

Artisan::command('trazacost:admin {email} {--name=Administrador}', function () {
    $password = $this->secret('Contraseña (mínimo 12 caracteres)');
    $data = ['email' => $this->argument('email'), 'name' => $this->option('name'), 'password' => $password];
    $validator = Validator::make($data, [
        'email' => 'required|email|max:255|unique:users,email',
        'name' => 'required|string|max:255',
        'password' => 'required|string|min:12|max:72',
    ]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    User::create($validator->validated() + ['role' => 'administrador', 'active' => true]);
    $this->info('Cuenta creada.');

    return 0;
})->purpose('Crear la primera cuenta de administración sin contraseña predefinida');

Artisan::command('trazacost:bootstrap', function () {
    if (User::exists()) {
        return 0;
    }
    $password = getenv('INITIAL_ADMIN_PASSWORD');
    if (!is_string($password) || strlen($password) < 20 || strlen($password) > 72) {
        $this->error('Configure INITIAL_ADMIN_PASSWORD con 20 a 72 caracteres.');
        return 1;
    }
    User::create(['name' => 'Administrador', 'email' => 'admin@trazacost.local',
        'password' => $password, 'role' => 'administrador', 'active' => true]);
    return 0;
});
