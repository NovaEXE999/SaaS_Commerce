<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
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
        $businessId = $this->user()?->business_id;

        return [
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('business_id', $businessId)],
            'user_id' => ['required', Rule::exists('users', 'id')->where('business_id', $businessId)],
            'service_id' => ['required', Rule::exists('services', 'id')->where('business_id', $businessId)],
            'start_time' => ['required', 'date'],
        ];
    }
}
