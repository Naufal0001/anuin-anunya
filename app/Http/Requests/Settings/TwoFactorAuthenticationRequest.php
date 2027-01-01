<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Laravel\Fortify\InteractsWithTwoFactorState;

class TwoFactorAuthenticationRequest extends FormRequest
{
    use InteractsWithTwoFactorState {
        ensureStateIsValid as private checkFortifyState;
    }

    public function ensureStateIsValid(): void
    {
        // Keep the current QR code on a retry without flashing the submitted OTP.
        if (! $this->session()->pull('two_factor_retry', false)) {
            $this->checkFortifyState();
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
