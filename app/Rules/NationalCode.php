<?php

namespace App\Rules;

use App\Support\Digits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Iranian national code (کد ملی): 10 digits whose last digit is a checksum
 * of the first nine. Rejects the all-same-digit codes that pass the
 * checksum but are never issued.
 */
class NationalCode implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $code = Digits::onlyNumbers((string) $value);

        if (strlen($code) !== 10 || preg_match('/^(\d)\1{9}$/', $code)) {
            $fail('کد ملی باید ۱۰ رقم معتبر باشد.');

            return;
        }

        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $code[$i] * (10 - $i);
        }

        $remainder = $sum % 11;
        $check = $remainder < 2 ? $remainder : 11 - $remainder;

        if ((int) $code[9] !== $check) {
            $fail('کد ملی معتبر نیست. ارقام را دوباره بررسی کنید.');
        }
    }
}
