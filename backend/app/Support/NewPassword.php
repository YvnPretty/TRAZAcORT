<?php

namespace App\Support;

use Closure;

final class NewPassword
{
    public static function rules(): array
    {
        return ['bail', 'required', 'string', 'min:8', function (string $attribute, string $value, Closure $fail): void {
            if (strlen($value) > 72) {
                $fail('Máximo 72 bytes. Los acentos y emojis pueden ocupar varios bytes.');
            } elseif (str_contains($value, "\0")) {
                $fail('La contraseña contiene un carácter no válido.');
            }
        }];
    }

    public const MESSAGES = [
        'password.required' => 'Escribe una contraseña.',
        'password.string' => 'Escribe una contraseña válida.',
        'password.min' => 'Usa al menos 8 caracteres.',
        'password.confirmed' => 'Las contraseñas no coinciden.',
    ];
}
