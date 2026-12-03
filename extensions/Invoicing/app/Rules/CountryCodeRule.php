<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use League\ISO3166\ISO3166;
use Throwable;

/**
 * ISO 3166-1 alpha-2 country code (upper case, for example "AT").
 */
class CountryCodeRule implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^[A-Z]{2}$/', $value) !== 1) {
            $fail(__('invoicing::validation.country'));

            return;
        }

        try {
            (new ISO3166)->alpha2($value);
        } catch (Throwable) {
            $fail(__('invoicing::validation.country'));
        }
    }
}
