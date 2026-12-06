<?php

namespace App\Rules;

use App\Support\Digits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Iranian mobile number in the 09xxxxxxxxx form. Persian digits, spaces and
 * a leading +98 / 0098 are accepted here; the form stores the normalised form.
 */
class IranianMobile implements ValidationRule
{
    public static function normalise(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $digits = Digits::onlyNumbers($value);

        if (str_starts_with($digits, '0098')) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/^09\d{9}$/', (string) self::normalise((string) $value))) {
            $fail('شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.');
        }
    }
}
