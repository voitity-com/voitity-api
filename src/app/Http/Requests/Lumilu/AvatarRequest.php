<?php

namespace App\Http\Requests\Lumilu;

use App\Support\Lumilu\Store;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class AvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = ['name' => 'required|string|min:1|max:24', 'age' => 'required|integer|min:1|max:12', 'size' => 'required|in:small,medium,large', 'gender' => 'required|in:boy,girl'];
        if ($this->isMethod('POST')) {
            $rules += ['consent' => 'required|accepted', 'requestId' => 'required|uuid', 'photo' => 'required|string|max:2800000'];
        }

        return $rules;
    }

    protected function failedValidation(Validator $validator): never
    {
        $code = $validator->errors()->has('consent') ? 'CONSENT_REQUIRED' : ($validator->errors()->has('photo') ? 'INVALID_PHOTO' : 'INVALID_PROFILE');
        Store::fail($code);
    }
}
