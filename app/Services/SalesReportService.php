<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SalesReportService
{
    public function topProducts(string $startDate, string $endDate): Collection
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('orders.status', ['paid', 'shipped'])
            ->whereBetween('orders.created_at', [
                $startDate.' 00:00:00',
                $endDate.' 23:59:59.999999',
            ])
            ->select('products.id', 'products.name', 'products.sku')
            ->selectRaw('SUM(order_items.quantity) AS quantity_sold')
            ->groupBy('products.id', 'products.name', 'products.sku')
            ->orderByDesc('quantity_sold')
            ->limit(5)
            ->get();
    }
}
