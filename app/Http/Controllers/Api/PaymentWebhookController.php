<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentWebhookRequest;
use App\Http\Resources\OrderResource;
use App\Services\PaymentWebhookService;

class PaymentWebhookController extends Controller
{
    public function __invoke(PaymentWebhookRequest $request, PaymentWebhookService $service): OrderResource
    {
        return new OrderResource($service->markPaid(
            (int) $request->validated('order_id'),
            $request->validated('transaction_id'),
        ));
    }
}
