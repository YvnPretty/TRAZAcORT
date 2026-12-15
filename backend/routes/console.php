<?php

use App\Models\User;
use App\Support\MariaDbCutover;
use App\Support\MariaDbTransferCommand;
use Illuminate\Support\Facades\DB;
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


Artisan::command('trazacost:verify-mariadb', function () {
    try {
        MariaDbCutover::verify(DB::connection(), true);
        $this->info('MariaDB y TLS verificados.');

        return 0;
    } catch (Throwable) {
        $this->error('El motor de base de datos no es MariaDB o la conexión TLS no se pudo verificar.');

        return 1;
    }
})->purpose('Comprobar la conexión MariaDB de producción antes de iniciar la aplicación');

Artisan::command('trazacost:transfer-mariadb {--copy} {--verify}', function () {
    return MariaDbTransferCommand::run($this);
})->purpose('Preparar, copiar o verificar datos de PostgreSQL a un destino MariaDB vacío');

Artisan::command('trazacost:rotate-admin-once', function () {
    $hash = base64_decode((string) getenv('TRAZACOST_ROTATION_ONCE'), true);
    if (!$hash || !preg_match('~^\$2y\$12\$[./A-Za-z0-9]{53}$~D', $hash)) {
        $this->warn('Rotation skipped: no applicable configuration.');
        return 0;
    }
    $result = DB::transaction(function () use ($hash) {
        $email = 'admin@trazacost.local';
        $user = DB::table('users')->where('email', $email)->where('role', 'administrador')
            ->where('active', true)->lockForUpdate()->first();
        if (!$user || $user->email !== $email) {
            return 'target unavailable';
        }
        if (hash_equals($hash, $user->password)) {
            return 'already applied';
        }
        DB::table('users')->where('id', $user->id)->update([
            'password' => $hash, 'remember_token' => null,
            'active_login_hash' => bin2hex(random_bytes(32)), 'updated_at' => now(),
        ]);
        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('password_reset_tokens')->where('email', $email)->delete();
        if (!hash_equals($hash, DB::table('users')->where('id', $user->id)->value('password'))) {
            throw new RuntimeException('Rotation verification failed');
        }
        return 'verified';
    });
    $this->info('Admin rotation: '.$result);
    return 0;
});
