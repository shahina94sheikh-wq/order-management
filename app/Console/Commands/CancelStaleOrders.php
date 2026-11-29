<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CancelStaleOrders extends Command
{
    protected $signature = 'orders:cancel-stale';

    protected $description = 'Cancel pending orders older than 30 minutes and restore product stock';

    public function handle(): int
    {
        Order::query()
            ->where('status', OrderStatus::Pending->value)
            ->where('created_at', '<', now()->subMinutes(30))
            ->select('id')
            ->chunkById(100, function ($orders): void {
                foreach ($orders as $candidate) {
                    DB::transaction(function () use ($candidate): void {
                        $order = Order::query()->lockForUpdate()->find($candidate->id);

                        if (! $order
                            || $order->status !== OrderStatus::Pending
                            || $order->created_at->gte(now()->subMinutes(30))) {
                            return;
                        }

                        $items = $order->items()->orderBy('product_id')->get();

                        foreach ($items as $item) {
                            $product = Product::withTrashed()
                                ->lockForUpdate()
                                ->find($item->product_id);

                            if ($product) {
                                $product->increment('stock_quantity', $item->quantity);
                            }
                        }

                        $order->update(['status' => OrderStatus::Cancelled]);
                    });
                }
            });

        $this->info('Stale pending orders have been processed.');

        return self::SUCCESS;
    }
}
