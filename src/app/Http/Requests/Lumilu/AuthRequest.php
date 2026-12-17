<?php

namespace App\Http\Requests\Lumilu;

use App\Support\Lumilu\Store;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class AuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $action = $this->route('action');
        $rules = $action === 'refresh' ? ['refreshToken' => 'required|string|size:64'] : ['email' => 'required|email:rfc|max:254'];
        if (in_array($action, ['register', 'reset'], true)) {
            $rules['password'] = ['required', 'string', 'min:12', 'max:72', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^a-zA-Z0-9]).+$/s'];
        }
        if ($action === 'login') {
            $rules['password'] = 'required|string|max:72';
        }
        if (in_array($action, ['verify', 'reset'], true)) {
            $rules['code'] = 'required|digits:6';
        }
        if ($action === 'register') {
            $rules['adultName'] = 'required|string|max:80';
        }

        if (isset($rules['password'])) {
            $rules['password'] = is_array($rules['password']) ? $rules['password'] : explode('|', $rules['password']);
            $rules['password'][] = function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('Password exceeds 72 bytes.');
                }
            };
        }

        return $rules;
    }

    protected function failedValidation(Validator $validator): never
    {
        Store::fail($validator->errors()->has('password') ? 'INVALID_PASSWORD' : ($validator->errors()->has('email') ? 'INVALID_EMAIL' : 'INVALID_REQUEST'));
    }
}
