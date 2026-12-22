<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($this->user()->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            // Changing the sign-in email needs the current password, so a session
            // left open on a shared PC can't be used to take over the account.
            'current_password' => [
                Rule::requiredIf(fn () => $this->emailIsChanging()),
                'nullable',
                'string',
                'current_password',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Enter your current password to change your email.',
            'current_password.current_password' => 'The current password is incorrect.',
        ];
    }

    private function emailIsChanging(): bool
    {
        $new = strtolower(trim((string) $this->input('email')));

        return $new !== '' && $new !== strtolower((string) $this->user()->email);
    }
}
