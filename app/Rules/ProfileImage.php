<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ProfileImage implements ValidationRule
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->valid($value)) {
            $fail('validation.image')->translate();
        }
    }

    private function valid(mixed $value): bool
    {
        if (! is_string($value) || strlen($value) > 4 * ceil(self::MAX_BYTES / 3) + 32
            || ! preg_match('~\Adata:(image/(?:jpeg|png|gif|webp|bmp));base64,~', $value, $match)) {
            return false;
        }

        $bytes = base64_decode(substr($value, strlen($match[0])), true);
        if ($bytes === false || strlen($bytes) > self::MAX_BYTES) {
            return false;
        }

        $image = @getimagesizefromstring($bytes);

        return $image !== false && $image['mime'] === $match[1];
    }
}
