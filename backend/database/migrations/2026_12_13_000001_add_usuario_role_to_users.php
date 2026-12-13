<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ROLES = ['administrador', 'gestor', 'colaborador', 'cliente', 'auditor', 'usuario'];
    private const LEGACY_ROLES = ['administrador', 'gestor', 'colaborador', 'cliente', 'auditor'];

    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE users MODIFY role ENUM('administrador','gestor','colaborador','cliente','auditor','usuario') NOT NULL DEFAULT 'gestor'");
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('administrador','gestor','colaborador','cliente','auditor','usuario'))");
        } elseif ($driver === 'sqlite') {
            Schema::table('users', fn (Blueprint $table) => $table->string('role')->default('gestor')->change());
        } else {
            throw new RuntimeException("Unsupported database driver for usuario role: {$driver}");
        }
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'usuario')->update(['role' => 'colaborador']);
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE users MODIFY role ENUM('administrador','gestor','colaborador','cliente','auditor') NOT NULL DEFAULT 'gestor'");
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('administrador','gestor','colaborador','cliente','auditor'))");
        } elseif ($driver === 'sqlite') {
            Schema::table('users', fn (Blueprint $table) => $table->enum('role', self::LEGACY_ROLES)->default('gestor')->change());
        } else {
            throw new RuntimeException("Unsupported database driver for usuario role: {$driver}");
        }
    }
};
