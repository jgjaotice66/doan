<?php

namespace Tests\Feature;

use App\Enums\DeliveryFailReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Giao tới nơi nhưng khách không nhận ("bom hàng"): ghi nhận thất bại → giao lại hoặc nhận hàng về kho; bom nhiều lần thì khoá COD.
 */
class DeliveryFailedTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.cod_max_failed' => 2]);
        $this->admin = User::factory()->admin()->create();
        $this->customer = User::factory()->create();
        $this->product = Product::factory()->create(['stock' => 8]);
        Sanctum::actingAs($this->admin);
    }

    private function order(array $attributes = []): Order
    {
        $order = Order::factory()->for($this->customer)->create([
            'status' => OrderStatus::Shipping, 'payment_method' => PaymentMethod::Cod, 'delivery_attempts' => 1, ...$attributes,
        ]);
        OrderItem::factory()->for($order)->for($this->product)->create(['quantity' => 2]);

        return $order;
    }

    private function moveTo(Order $order, string $status, array $extra = [])
    {
        return $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => $status, ...$extra]);
    }

    private function boom(array $attributes = []): Order
    {
        return $this->order([
            'status' => OrderStatus::Cancelled, 'delivery_fail_reason' => DeliveryFailReason::Refused, 'delivery_failed_at' => now()->subDay(), ...$attributes,
        ]);
    }

    private function placeAs(User $user, string $method)
    {
        CartItem::factory()->for($user)->for($this->product)->create(['quantity' => 1]);
        Sanctum::actingAs($user->fresh());

        return $this->postJson('/api/v1/orders', [
            'recipient_name' => 'A', 'phone' => '0901234567', 'address' => '1 Lê Lợi', 'province' => 'hcm', 'payment_method' => $method,
        ]);
    }

    public function test_failed_delivery_records_reason_and_keeps_stock_until_goods_are_back(): void
    {
        $order = $this->order();

        $this->moveTo($order, 'delivery_failed', ['reason' => 'refused', 'note' => 'Khách nói không đặt'])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'delivery_failed')
            ->assertJsonPath('data.delivery.attempts', 1)
            ->assertJsonPath('data.delivery.fail_reason.value', 'refused')
            ->assertJsonPath('data.delivery.fail_note', 'Khách nói không đặt')
            ->assertJsonPath('data.allowed_next.*.value', ['shipping', 'cancelled']);

        $this->assertSame(8, $this->product->refresh()->stock);
        $this->assertSame(PaymentStatus::Unpaid, $order->refresh()->payment_status);
    }

    public function test_reason_is_required(): void
    {
        $order = $this->order();

        $this->moveTo($order, 'delivery_failed')->assertUnprocessable()->assertJsonValidationErrors(['reason' => 'Vui lòng chọn lý do giao thất bại.']);
        $this->moveTo($order, 'delivery_failed', ['reason' => 'aliens'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertSame(OrderStatus::Shipping, $order->refresh()->status);
    }

    public function test_only_a_shipping_order_can_fail(): void
    {
        $this->moveTo($this->order(['status' => OrderStatus::Confirmed]), 'delivery_failed', ['reason' => 'refused'])->assertUnprocessable();
    }

    public function test_goods_returned_restores_stock_once(): void
    {
        $order = $this->order(['status' => OrderStatus::DeliveryFailed, 'delivery_fail_reason' => DeliveryFailReason::Refused]);

        $this->moveTo($order, 'cancelled')->assertOk();
        $this->moveTo($order, 'cancelled')->assertUnprocessable();

        $this->assertSame(10, $this->product->refresh()->stock);
    }

    public function test_prepaid_order_needs_refund_after_goods_return(): void
    {
        $order = $this->order([
            'status' => OrderStatus::DeliveryFailed, 'payment_method' => PaymentMethod::BankQr, 'payment_status' => PaymentStatus::Paid,
        ]);

        $this->moveTo($order, 'cancelled')->assertOk()->assertJsonPath('data.can_mark_refunded', true);
    }

    public function test_redelivery_counts_attempts_up_to_three_then_must_return(): void
    {
        $order = $this->order(['status' => OrderStatus::Confirmed, 'delivery_attempts' => 0]);

        foreach ([1, 2, 3] as $attempt) {
            $this->moveTo($order, 'shipping')->assertOk()->assertJsonPath('data.delivery.attempts', $attempt);
            $this->moveTo($order, 'delivery_failed', ['reason' => 'unreachable'])->assertOk();
        }

        $this->moveTo($order, 'shipping')->assertUnprocessable()->assertJsonValidationErrors(['status' => 'Đã giao 3 lần']);
        $this->getJson("/api/v1/admin/orders/{$order->id}")->assertJsonPath('data.allowed_next.*.value', ['cancelled']);
    }

    public function test_successful_redelivery_is_not_counted_against_the_customer(): void
    {
        $order = $this->order();
        $this->moveTo($order, 'delivery_failed', ['reason' => 'refused']);
        $this->moveTo($order, 'shipping');
        $this->moveTo($order, 'completed')->assertOk()->assertJsonPath('data.payment_status.value', 'paid');

        $this->assertSame(0, $this->customer->failedCodOrders()->count());
    }

    public function test_cod_is_blocked_after_two_refused_orders_but_transfer_still_works(): void
    {
        $this->boom();
        $this->placeAs($this->customer, 'cod')->assertCreated();

        $this->boom();
        $this->placeAs($this->customer, 'cod')->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->assertSame(1, $this->customer->cartItems()->count());
        $this->getJson('/api/v1/cart')->assertJsonPath('data.cod_allowed', false);

        $this->customer->cartItems()->delete();
        $this->placeAs($this->customer, 'bank_qr')->assertCreated();
    }

    public function test_only_customer_fault_cod_orders_count(): void
    {
        $this->boom(['delivery_fail_reason' => DeliveryFailReason::WrongAddress]);
        $this->boom(['delivery_fail_reason' => DeliveryFailReason::Rescheduled]);
        $this->boom(['payment_method' => PaymentMethod::BankQr]);
        $this->boom(['status' => OrderStatus::DeliveryFailed]);
        $this->boom(['delivery_fail_reason' => null, 'delivery_failed_at' => null]);

        $this->placeAs($this->customer, 'cod')->assertCreated();
    }

    public function test_admin_sees_count_and_can_unlock_cod(): void
    {
        $this->boom();
        $this->boom();
        $current = $this->order(['status' => OrderStatus::Pending]);

        $this->getJson("/api/v1/admin/orders/{$current->id}")
            ->assertJsonPath('data.customer.failed_deliveries', 2)
            ->assertJsonPath('data.customer.cod_blocked', true);
        $this->getJson('/api/v1/admin/users?q='.$this->customer->email)
            ->assertJsonPath('data.0.failed_deliveries', 2)
            ->assertJsonPath('data.0.cod_blocked', true);

        $this->patchJson("/api/v1/admin/users/{$this->customer->id}/unlock-cod")
            ->assertOk()
            ->assertJsonPath('data.failed_deliveries', 2)
            ->assertJsonPath('data.cod_blocked', false);
        $this->placeAs($this->customer, 'cod')->assertCreated();

        // Mở lại rồi mà bom tiếp đủ 2 lần thì khoá lại.
        $this->boom(['delivery_failed_at' => now()->addHour()]);
        $this->boom(['delivery_failed_at' => now()->addHour()]);
        $this->assertTrue($this->customer->refresh()->isCodBlocked());
    }

    public function test_customer_cannot_unlock_cod(): void
    {
        Sanctum::actingAs($this->customer);
        $this->patchJson("/api/v1/admin/users/{$this->customer->id}/unlock-cod")->assertForbidden();
    }

    public function test_customer_sees_why_delivery_failed_but_not_the_internal_note(): void
    {
        $order = $this->order([
            'status' => OrderStatus::DeliveryFailed, 'delivery_fail_reason' => DeliveryFailReason::Unreachable, 'delivery_fail_note' => 'Ghi chú nội bộ',
        ]);
        Sanctum::actingAs($this->customer);

        $this->getJson("/api/v1/orders/{$order->code}")
            ->assertJsonPath('data.delivery.fail_reason.label', 'Không liên lạc được với khách')
            ->assertJsonMissing(['fail_note' => 'Ghi chú nội bộ']);
        $this->postJson("/api/v1/orders/{$order->code}/cancel")->assertUnprocessable();
    }
}
