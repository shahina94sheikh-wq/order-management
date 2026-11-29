<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Jobs\SendOrderConfirmation;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function place(User $user, array $items): Order
    {
        $order = DB::transaction(function () use ($user, $items): Order {
            $requested = collect($items)->keyBy('product_id');
            $products = Product::query()
                ->whereIn('id', $requested->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $requested->count()) {
                throw ValidationException::withMessages([
                    'items' => ['One or more products are unavailable.'],
                ]);
            }

            $totalCents = 0;
            $lineItems = [];

            foreach ($requested as $productId => $item) {
                $product = $products->get($productId);
                $quantity = (int) $item['quantity'];

                if ($product->status !== 'active') {
                    throw ValidationException::withMessages([
                        'items' => ["Product {$product->sku} is not available."],
                    ]);
                }

                if ($product->stock_quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => ["Insufficient stock for product {$product->sku}."],
                    ]);
                }

                $unitCents = (int) str_replace('.', '', (string) $product->price);
                $subtotalCents = $unitCents * $quantity;
                $totalCents += $subtotalCents;
                $lineItems[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'unit_price' => number_format($unitCents / 100, 2, '.', ''),
                    'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
                ];
            }

            $order = Order::create([
                'user_id' => $user->id,
                'total' => number_format($totalCents / 100, 2, '.', ''),
                'status' => OrderStatus::Pending,
            ]);

            foreach ($lineItems as $line) {
                $line['product']->decrement('stock_quantity', $line['quantity']);
                $order->items()->create([
                    'product_id' => $line['product']->id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'subtotal' => $line['subtotal'],
                ]);
            }

            return $order;
        });

        SendOrderConfirmation::dispatch($order->id);

        return $order->load('items.product');
    }
}
