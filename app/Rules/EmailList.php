<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;

/**
 * Comma-separated list of valid emails (legacy `valid_emails`).
 */
class EmailList implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        foreach (explode(',', $value) as $email) {
            if (Validator::make(['email' => trim($email)], ['email' => ['required', 'email:rfc']])->fails()) {
                $fail('cms.validation.email_list')->translate();

                return;
            }
        }
    }
}
