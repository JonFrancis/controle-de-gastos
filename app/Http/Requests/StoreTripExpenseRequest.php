<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTripExpenseRequest extends FormRequest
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
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'is_equal_split' => ['required', 'boolean'],
            'user_share' => ['nullable', 'required_if:is_equal_split,0', 'numeric', 'decimal:0,2', 'min:0', 'lte:amount'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => is_string($this->input('amount')) ? str_replace(',', '.', $this->input('amount')) : $this->input('amount'),
            'user_share' => is_string($this->input('user_share')) ? str_replace(',', '.', $this->input('user_share')) : $this->input('user_share'),
        ]);
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'O valor deve ser maior que zero.',
            'user_share.required_if' => 'Informe a parte que será reembolsada.',
            'user_share.lte' => 'Sua parte não pode ser maior que o valor total.',
        ];
    }
}
