<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer && $this->user()?->can('update', $customer) === true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'identification' => ['nullable', 'string', 'max:30', Rule::unique('customers', 'identification')->where('business_id', $this->user()?->business_id)->ignore($this->route('customer'))],
            'phone' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/', Rule::unique('customers', 'phone')->where('business_id', $this->user()?->business_id)->ignore($this->route('customer'))],
        ];
    }

    protected function prepareForValidation(): void
    {
        $digits = preg_replace('/\D+/', '', (string) $this->input('phone'));
        $this->merge(['phone' => $digits === '' ? null : (strlen($digits) === 10 && str_starts_with($digits, '3') ? '+57'.$digits : '+'.$digits)]);
    }
}
