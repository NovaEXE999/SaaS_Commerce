<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAppointmentStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $appointment = $this->route('appointment');

        return $appointment instanceof Appointment
            && $this->user()?->can('update', $appointment) === true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:agendada,adelantada,reagendada,cancelada,completada'],
            'justification' => ['required_if:status,cancelada,reagendada', 'nullable', 'string', 'min:5'],
            'client_approved' => ['required_if:status,adelantada', 'boolean'],
            'payment_method' => ['required_if:status,completada', 'nullable', 'in:efectivo,transferencia,tarjeta'],
            'cash_received' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('status') === 'adelantada' && ! $this->boolean('client_approved')) {
                    $validator->errors()->add('client_approved', 'El cliente debe aprobar explícitamente el adelanto.');
                }
            },
        ];
    }
}
