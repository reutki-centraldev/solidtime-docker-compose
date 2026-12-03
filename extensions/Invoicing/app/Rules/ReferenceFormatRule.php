<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Rules;

use Closure;
use Extensions\Invoicing\App\Service\InvoiceReferenceGenerator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class ReferenceFormatRule implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! InvoiceReferenceGenerator::isValidFormat($value)) {
            $fail(__('invoicing::validation.reference_format'));
        }
    }
}
