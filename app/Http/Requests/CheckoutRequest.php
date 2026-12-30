<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100', 'phone' => 'required|regex:/^[0-9+ ()-]{8,20}$/',
            'address' => 'required|string|max:255', 'note' => 'nullable|string|max:1000', 'method' => 'required|in:cod,vnpay,bank',
            'checkout_token' => 'required|string|max:64',
        ];
    }
}
