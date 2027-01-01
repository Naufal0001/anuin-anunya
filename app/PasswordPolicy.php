<?php

namespace App;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

final class PasswordPolicy
{
    public static function minimum(?User $user): int
    {
        return $user?->hasEnabledTwoFactorAuthentication() ? 12 : 15;
    }

    public static function strength(?User $user): Password
    {
        $rule = Password::min(self::minimum($user));

        return app()->isProduction() ? $rule->uncompromised() : $rule;
    }

    /** @return array<int, string|Password|Closure> */
    public static function rules(?User $user = null): array
    {
        return ['bail', 'required', 'string', 'confirmed', function (string $attribute, mixed $value, Closure $fail) use ($user) {
            // bcrypt only processes the first 72 bytes.
            if (strlen($value) > 72 || str_contains($value, "\0")) {
                $fail('Kata sandi maksimal 72 byte dan tidak boleh berisi karakter nol.');

                return;
            }
            $compact = preg_replace('/[^\pL\pN]/u', '', mb_strtolower($value)) ?? '';
            if (mb_strlen(trim($value)) < self::minimum($user)) {
                $fail('Kata sandi minimal '.self::minimum($user).' karakter.');
            } elseif (preg_match('/^(.{1,6})\1+$/u', $value)
                || preg_match('/^(?:password|passw0rd|katasandi|qwerty(?:uiop)?|administrator|admin|iloveyou|letmein|1234567890|sekolah|anuinaja|welcome|changeme|abc123|rahasia)[0-9]*$/u', $compact)
                || in_array($compact, ['123456789012345', '1234567890123456', 'qwertyuiopasdfghjkl', 'passwordpassword', 'correcthorsebatterystaple'], true)) {
                $fail('Kata sandi terlalu umum. Gunakan frasa yang unik.');
            } elseif ($user && Hash::check($value, $user->password)) {
                $fail('Kata sandi baru harus berbeda dari kata sandi saat ini.');
            }
        }, self::strength($user)];
    }
}
