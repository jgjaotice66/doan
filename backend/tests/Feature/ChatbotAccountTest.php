<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Chatbot làm việc với tài khoản khách (giống chatbot các sàn): giỏ hàng, yêu thích, gợi ý riêng, huỷ đơn,
 * và các câu hỏi thường gặp.
 */
class ChatbotAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.hotline' => '0123456789', 'shop.shipping' => ['province' => 'hcm', 'same_province' => 20000, 'same_region' => 30000, 'other_region' => 45000]]);
        $this->me = User::factory()->create(['name' => 'Lan']);
    }

    private function ask(string $message): TestResponse
    {
        return $this->postJson('/api/v1/chat', ['message' => $message])->assertOk();
    }

    // ── Giỏ hàng ─────────────────────────────────────────────────

    public function test_cart_requires_login(): void
    {
        $this->ask('giỏ hàng của tôi có gì')
            ->assertJsonPath('data.intent', 'cart')
            ->assertJsonPath('data.link.to', '/login');
    }

    public function test_cart_lists_items_with_quantity_and_subtotal(): void
    {
        $product = Product::factory()->create(['price' => 200000, 'stock' => 10]);
        CartItem::factory()->create(['user_id' => $this->me->id, 'product_id' => $product->id, 'quantity' => 2]);
        CartItem::factory()->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs($this->me);

        $response = $this->ask('trong gio hang cua minh co gi')
            ->assertJsonPath('data.intent', 'cart')
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.id', $product->id)
            ->assertJsonPath('data.products.0.reason', 'Số lượng: 2')
            ->assertJsonPath('data.link.to', '/checkout');

        $text = $response->json('data.text');
        $this->assertStringContainsString('2 sản phẩm', $text);
        $this->assertStringContainsString('400.000đ', $text);
    }

    public function test_cart_warns_about_items_that_cannot_be_bought(): void
    {
        $soldOut = Product::factory()->create(['stock' => 0]);
        CartItem::factory()->create(['user_id' => $this->me->id, 'product_id' => $soldOut->id, 'quantity' => 1]);
        Sanctum::actingAs($this->me);

        $response = $this->ask('giỏ hàng')->assertJsonPath('data.link.to', '/cart');

        $this->assertStringContainsString('không mua được', $response->json('data.text'));
    }

    public function test_empty_cart_suggests_shopping(): void
    {
        Sanctum::actingAs($this->me);

        $response = $this->ask('xem giỏ hàng')->assertJsonCount(0, 'data.products');

        $this->assertStringContainsString('trống', $response->json('data.text'));
    }

    // ── Yêu thích ────────────────────────────────────────────────

    public function test_wishlist_lists_saved_products_and_points_out_discounts(): void
    {
        $onSale = Product::factory()->create(['name' => 'Alpha', 'price' => 500000, 'sale_price' => 400000]);
        $plain = Product::factory()->create();
        $this->me->wishlist()->attach([$onSale->id, $plain->id]);
        Sanctum::actingAs($this->me);

        $response = $this->ask('sản phẩm yêu thích của tôi')
            ->assertJsonPath('data.intent', 'wishlist')
            ->assertJsonCount(2, 'data.products')
            ->assertJsonPath('data.link.to', '/wishlist');

        $this->assertStringContainsString('Alpha đang giảm giá', $response->json('data.text'));
    }

    public function test_wishlist_requires_login(): void
    {
        $this->ask('danh sách yêu thích')->assertJsonPath('data.link.to', '/login');
    }

    // ── Gợi ý riêng ──────────────────────────────────────────────

    public function test_for_you_recommends_unbought_items_from_categories_the_customer_likes(): void
    {
        $gundam = Category::factory()->create(['slug' => 'gundam']);
        $bought = Product::factory()->create(['category_id' => $gundam->id]);
        $suggestion = Product::factory()->create(['category_id' => $gundam->id]);
        Product::factory()->create();
        $order = Order::factory()->create(['user_id' => $this->me->id]);
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $bought->id]);
        Sanctum::actingAs($this->me);

        $this->ask('gợi ý cho tôi vài món')
            ->assertJsonPath('data.intent', 'for_you')
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.id', $suggestion->id);
    }

    public function test_for_you_without_history_falls_back_to_best_sellers(): void
    {
        Product::factory()->count(2)->create();

        $response = $this->ask('có gì hợp với mình không')
            ->assertJsonPath('data.intent', 'for_you')
            ->assertJsonCount(2, 'data.products');

        $this->assertStringContainsString('bán chạy', $response->json('data.text'));
    }

    // ── Huỷ đơn ──────────────────────────────────────────────────

    public function test_cancel_question_explains_rule_and_lists_cancellable_orders(): void
    {
        $pending = Order::factory()->create(['user_id' => $this->me->id]);
        Order::factory()->status(OrderStatus::Shipping)->create(['user_id' => $this->me->id]);
        Sanctum::actingAs($this->me);

        $response = $this->ask('mình muốn huỷ đơn')
            ->assertJsonPath('data.intent', 'cancel')
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.code', $pending->code);

        $this->assertStringContainsString('Chờ xác nhận', $response->json('data.text'));
    }

    // ── Câu hỏi thường gặp ───────────────────────────────────────

    public function test_how_to_order(): void
    {
        $response = $this->ask('đặt hàng như thế nào vậy')->assertJsonPath('data.intent', 'how_to_order');

        $this->assertStringContainsString('giỏ', $response->json('data.text'));
    }

    public function test_authentic_goods(): void
    {
        $this->ask('hàng có chính hãng không shop')->assertJsonPath('data.intent', 'authentic');
    }

    public function test_account_help_links_to_account_page(): void
    {
        $this->ask('đổi mật khẩu ở đâu')
            ->assertJsonPath('data.intent', 'account')
            ->assertJsonPath('data.link.to', '/account');
    }

    public function test_greets_logged_in_customer_by_name(): void
    {
        Sanctum::actingAs($this->me);

        $response = $this->ask('xin chào')->assertJsonPath('data.intent', 'greeting');

        $this->assertStringContainsString('Lan', $response->json('data.text'));
    }
}
