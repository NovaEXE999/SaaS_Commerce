<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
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
            'identification' => ['nullable', 'string', 'max:30', Rule::unique('customers', 'identification')->where('business_id', $this->user()?->business_id)],
            'phone' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/', Rule::unique('customers', 'phone')->where('business_id', $this->user()?->business_id)],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => $this->normalizedPhone($this->input('phone'))]);
    }

    private function normalizedPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === '') {
            return null;
        }

        return strlen($digits) === 10 && str_starts_with($digits, '3') ? '+57'.$digits : '+'.$digits;
    }
}
