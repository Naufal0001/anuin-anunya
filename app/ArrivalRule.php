<?php

namespace App;

use Illuminate\Validation\ValidationException;

final class ArrivalRule
{
    public const TIME = '/^(?:[01]\d|2[0-3]):[0-5]\d$/D';

    public static function cutoff(string $field = 'arrival'): string
    {
        $value = config('attendance.arrival_cutoff');
        if (! is_string($value) || ! preg_match(self::TIME, $value)) {
            throw ValidationException::withMessages([$field => 'Periksa konfigurasi batas masuk (HH:mm).']);
        }

        return $value;
    }

    public static function status(string $arrival, string $cutoff): string
    {
        return $arrival > $cutoff ? 'late' : 'present';
    }
}
