<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\SendOrderConfirmation;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderManagementApiTest extends TestCase
{
    use RefreshDatabase;
    // adding test for Registration and Login to Ensure that a customer is always created and login returns a token
    public function test_registration_always_creates_a_customer_and_login_returns_a_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'New customer',
            'email' => 'new@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'role' => 'admin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.role', 'customer')
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'role'], 'token']);

        $this->postJson('/api/login', [
            'email' => 'new@example.com',
            'password' => 'secret-password',
        ])->assertOk()
            ->assertJsonPath('data.role', 'customer')
            ->assertJsonStructure(['data', 'token']);
    }

    public function test_placing_an_order_reduces_stock_and_queues_confirmation(): void
    {
        Queue::fake();
        $customer = User::factory()->create();
        $product = Product::factory()->create([
            'price' => '12.50',
            'stock_quantity' => 5,
        ]);
        Sanctum::actingAs($customer);

        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total', '25.00')
            ->assertJsonPath('data.items.0.unit_price', '12.50');
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock_quantity' => 3,
        ]);
        Queue::assertPushed(SendOrderConfirmation::class);
    }

    public function test_ordering_more_than_available_stock_returns_422_without_changing_stock(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create(['stock_quantity' => 1]);
        Sanctum::actingAs($customer);

        $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ])->assertUnprocessable();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock_quantity' => 1,
        ]);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_customers_only_see_active_products_while_admins_can_list_inactive_products(): void
    {
        $customer = User::factory()->create();
        Product::factory()->create(['name' => 'Visible item', 'status' => 'active']);
        Product::factory()->create(['name' => 'Hidden item', 'status' => 'inactive']);
        Sanctum::actingAs($customer);

        $this->getJson('/api/products?search=item')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Visible item');

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->getJson('/api/products?search=item')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_customer_cannot_view_another_customers_order(): void
    {
        $owner = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $owner->id,
            'status' => OrderStatus::Pending,
        ]);
        Sanctum::actingAs($otherCustomer);

        $this->getJson("/api/orders/{$order->id}")
            ->assertForbidden();
    }

    public function test_payment_webhook_rejects_bad_signatures_and_is_idempotent(): void
    {
        config(['services.payment_webhook_secret' => 'test-secret']);
        $order = Order::factory()->create([
            'status' => OrderStatus::Pending,
            'transaction_id' => null,
        ]);
        $payload = [
            'order_id' => $order->id,
            'transaction_id' => 'txn-test-1',
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        $this->call('POST', '/api/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => 'invalid',
        ], $body)->assertUnauthorized();

        $signature = hash_hmac('sha256', $body, 'test-secret');

        $this->call('POST', '/api/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $signature,
        ], $body)->assertOk()
            ->assertJsonPath('data.status', 'paid');

        $paidOrder = $order->fresh();
        $updatedAt = $paidOrder->updated_at;

        $this->call('POST', '/api/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $signature,
        ], $body)->assertOk()
            ->assertJsonPath('data.status', 'paid');

        $this->assertSame('txn-test-1', $paidOrder->fresh()->transaction_id);
        $this->assertEquals($updatedAt, $paidOrder->fresh()->updated_at);
    }

    public function test_stale_pending_orders_are_cancelled_and_stock_is_restored_once(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 0]);
        $order = Order::factory()->create([
            'created_at' => now()->subMinutes(31),
            'updated_at' => now()->subMinutes(31),
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_price' => '10.00',
            'subtotal' => '30.00',
        ]);

        $this->artisan('orders:cancel-stale')->assertSuccessful();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock_quantity' => 3]);

        $this->artisan('orders:cancel-stale')->assertSuccessful();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock_quantity' => 3]);
    }
}
