<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class PaymentWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        $secret = (string) config('services.payment_webhook_secret');
        $signature = (string) $this->header('X-Signature');

        return $secret !== ''
            && $signature !== ''
            && hash_equals(hash_hmac('sha256', $this->getContent(), $secret), $signature);
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Invalid webhook signature.',
        ], 401));
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'transaction_id' => ['required', 'string', 'max:255'],
        ];
    }
}
