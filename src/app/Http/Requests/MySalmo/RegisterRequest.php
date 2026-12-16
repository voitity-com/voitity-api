<?php

namespace App\Http\Requests\MySalmo;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['name', 'email', 'country'] as $key) {
            if (is_string($value = $this->input($key))) {
                $this->merge([$key => match ($key) {
                    'email' => Str::lower(trim($value)),
                    'country' => strtoupper(trim($value)),
                    default => trim($value),
                }]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'phone' => ['required', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/D'],
            'country' => ['required', 'string', 'regex:/^[A-Z]{2}$/D'],
            'password' => ['required', 'string', 'min:10', function ($name, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password may not exceed 72 bytes.');
                }
            }],
        ];
    }
}
