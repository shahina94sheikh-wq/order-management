<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentWebhookService
{
    public function markPaid(int $orderId, string $transactionId): Order
    {
        return DB::transaction(function () use ($orderId, $transactionId): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if ($order->transaction_id === $transactionId) {
                return $order;
            }

            if ($order->transaction_id !== null) {
                throw ValidationException::withMessages([
                    'transaction_id' => ['This order has already been paid with another transaction.'],
                ]);
            }

            if (Order::query()->where('transaction_id', $transactionId)->exists()) {
                throw ValidationException::withMessages([
                    'transaction_id' => ['This transaction has already been processed.'],
                ]);
            }

            if ($order->status !== OrderStatus::Pending) {
                throw ValidationException::withMessages([
                    'order_id' => ['Only pending orders can be marked as paid.'],
                ]);
            }

            $order->update([
                'status' => OrderStatus::Paid,
                'transaction_id' => $transactionId,
            ]);

            return $order->refresh();
        });
    }
}
