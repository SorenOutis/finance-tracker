<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CompleteOnboardingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'account_name' => ['required', 'string', 'max:100'],
            'account_type' => ['nullable', 'string', 'in:cash,gcash,maya,paypal,bank,credit_card,crypto,other'],
            'initial_balance' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'currency' => ['required', 'string', 'in:PHP,USD,EUR,JPY,GBP'],
            'monthly_income' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'monthly_budget' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
        ];
    }
}
