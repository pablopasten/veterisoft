<?php
namespace App\Support;

use Illuminate\Validation\ValidationException;

final class Rut
{
    public static function normalize(string $value): string
    {
        $rut = strtoupper(preg_replace('/[.\s-]/', '', $value));
        if (!preg_match('/^[0-9]{7,8}[0-9K]$/', $rut)) self::invalid();
        $number = substr($rut, 0, -1); $sum = 0; $factor = 2;
        foreach (str_split(strrev($number)) as $digit) {
            $sum += (int) $digit * $factor; $factor = $factor === 7 ? 2 : $factor + 1;
        }
        $dv = 11 - $sum % 11;
        if (substr($rut, -1) !== ($dv === 11 ? '0' : ($dv === 10 ? 'K' : (string) $dv))) self::invalid();
        return $number.'-'.substr($rut, -1);
    }
    public static function fingerprint(string $value, int $clinicId): string
    {
        return hash_hmac('sha256', $clinicId.':'.self::normalize($value), config('app.key'));
    }
    private static function invalid(): never { throw ValidationException::withMessages(['rut'=>'El RUT no es válido.']); }
}
