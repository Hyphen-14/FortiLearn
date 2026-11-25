<?php

declare(strict_types=1);

namespace App\Core;

final class Validator
{
    public static function validatePasswordStrength(string $password): ?string
    {
        $len = strlen($password);
        if ($len < 8) {
            return 'Kata sandi minimal 8 karakter.';
        }
        if ($len > 72) {
            return 'Kata sandi maksimal 72 karakter.';
        }
        if (! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password)) {
            return 'Kata sandi wajib mengandung huruf besar dan huruf kecil.';
        }
        if (! preg_match('/[0-9]/', $password)) {
            return 'Kata sandi wajib mengandung minimal satu angka.';
        }
        if (! preg_match('/[^A-Za-z0-9]/', $password)) {
            return 'Kata sandi wajib mengandung minimal satu simbol karakter khusus.';
        }

        return null;
    }

    public static function uuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function slugify(string $text): string
    {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');

        return substr($slug !== '' ? $slug : 'course', 0, 100);
    }

    public static function randomAlnum(int $length = 10): string
    {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $max = strlen($chars) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $chars[random_int(0, $max)];
        }

        return $out;
    }
}
