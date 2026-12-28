<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShippingFeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.shipping' => self::SETTINGS]);
    }

    private const SETTINGS = [
        'province' => 'hcm', 'same_province' => 20000, 'same_region' => 30000, 'other_region' => 45000,
        'extra_same_province' => 5000, 'extra_same_region' => 7000, 'extra_other_region' => 10000,
        'free_from' => null, 'free_max' => null,
    ];

    /** Khách có giỏ gồm 1 loại sản phẩm (thuộc tính tuỳ chọn). */
    private function customerWithCart(array $product, int $quantity = 1): User
    {
        $user = User::factory()->create();
        CartItem::factory()->for($user)->for(Product::factory()->create(['price' => 100000, 'stock' => 9, ...$product]))->create(['quantity' => $quantity]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function order(string $province)
    {
        return $this->postJson('/api/v1/orders', [
            'recipient_name' => 'Nguyễn Văn A', 'phone' => '0901234567', 'address' => '12 Lê Lợi', 'province' => $province, 'payment_method' => 'cod',
        ]);
    }

    private function quote(string $province): array
    {
        return collect($this->getJson('/api/v1/cart/shipping')->assertOk()->json('data'))->firstWhere('code', $province);
    }

    /**
     * @return array<string, array{array<string, int>, int, string, int, int}>
     */
    public static function weights(): array
    {
        $big = ['weight' => 5200, 'length_cm' => 55, 'width_cm' => 38, 'height_cm' => 14]; // quy đổi 5852 g

        return [
            'nhỏ gọn' => [['weight' => 500], 1, 'ha-noi', 500, 45000],
            'vừa đúng 1kg' => [['weight' => 500], 2, 'ha-noi', 1000, 45000],
            'quá 1kg làm tròn lên' => [['weight' => 501], 2, 'ha-noi', 1002, 55000],
            'to nặng, khác miền' => [$big, 1, 'ha-noi', 5852, 95000],
            'to nặng, cùng miền' => [$big, 1, 'can-tho', 5852, 65000],
            'to nặng, cùng tỉnh' => [$big, 1, 'hcm', 5852, 45000],
            'hộp nhỏ thì lấy cân thật' => [['weight' => 2000, 'length_cm' => 10, 'width_cm' => 10, 'height_cm' => 10], 1, 'hcm', 2000, 25000],
        ];
    }

    #[DataProvider('weights')]
    public function test_fee_grows_with_weight_and_box_size(array $product, int $quantity, string $province, int $weight, int $fee): void
    {
        $this->customerWithCart($product, $quantity);

        $this->assertSame($fee, $this->quote($province)['fee']);
        $this->getJson('/api/v1/cart')->assertJsonPath('data.shipping_weight', $weight);
        $this->order($province)->assertCreated()
            ->assertJsonPath('data.shipping_weight', $weight)
            ->assertJsonPath('data.shipping_fee', $fee)
            ->assertJsonPath('data.shipping_discount', 0);
    }

    public function test_free_shipping_covers_small_orders_and_caps_heavy_ones(): void
    {
        config(['shop.shipping' => [...self::SETTINGS, 'free_from' => 2000000, 'free_max' => 50000]]);

        $this->customerWithCart(['price' => 2000000, 'weight' => 500]);
        $this->getJson('/api/v1/cart')->assertJsonPath('data.free_shipping', ['from' => 2000000, 'max' => 50000, 'remaining' => 0]);
        $this->order('ha-noi')->assertCreated()
            ->assertJsonPath('data.shipping_fee', 0)->assertJsonPath('data.shipping_discount', 45000)->assertJsonPath('data.total', 2000000);

        $this->customerWithCart(['price' => 2000000, 'weight' => 6000]);
        $this->assertSame([95000, 50000, 45000], array_values(array_intersect_key($this->quote('ha-noi'), array_flip(['original', 'discount', 'fee']))));
        $this->order('ha-noi')->assertCreated()
            ->assertJsonPath('data.shipping_fee', 45000)->assertJsonPath('data.shipping_discount', 50000)->assertJsonPath('data.total', 2045000);
    }

    public function test_free_shipping_uses_the_sale_price_and_tells_how_much_is_missing(): void
    {
        config(['shop.shipping' => [...self::SETTINGS, 'free_from' => 2000000, 'free_max' => 50000]]);
        $this->customerWithCart(['price' => 2500000, 'sale_price' => 1999000]);

        $this->getJson('/api/v1/cart')->assertJsonPath('data.free_shipping.remaining', 1000);
        $this->order('hcm')->assertJsonPath('data.shipping_fee', 20000)->assertJsonPath('data.shipping_discount', 0);
    }

    public function test_admin_can_change_uncap_and_turn_off_free_shipping(): void
    {
        $admin = User::factory()->admin()->create();
        $save = function (array $changes) use ($admin) {
            Sanctum::actingAs($admin);

            return $this->putJson('/api/v1/admin/settings/shipping', [...self::SETTINGS, ...$changes]);
        };

        // Để trống mức tối đa = miễn phí hoàn toàn.
        $save(['free_from' => 1500000, 'free_max' => null])->assertOk()->assertJsonPath('data.shipping.free_from', 1500000)->assertJsonPath('data.shipping.free_max', null);
        $this->customerWithCart(['price' => 1500000, 'weight' => 6000]);
        $this->order('ha-noi')->assertJsonPath('data.shipping_fee', 0)->assertJsonPath('data.shipping_discount', 95000);

        // Để trống mức đơn = tắt freeship (kể cả khi .env đang bật).
        config(['shop.shipping.free_from' => 1000]);
        $save(['free_from' => null, 'free_max' => 50000])->assertOk()->assertJsonPath('data.shipping.free_from', null);
        $this->customerWithCart(['price' => 9000000]);
        $this->getJson('/api/v1/cart')->assertJsonPath('data.free_shipping', null);
        $this->order('hcm')->assertJsonPath('data.shipping_fee', 20000);

        $save(['free_from' => 0])->assertUnprocessable()->assertJsonValidationErrors('free_from');
        $save(['extra_other_region' => 1])->assertUnprocessable()->assertJsonValidationErrors('extra_other_region');
    }

    public function test_cart_quotes_need_login_and_skip_unavailable_items(): void
    {
        $this->getJson('/api/v1/cart/shipping')->assertUnauthorized();

        $user = $this->customerWithCart(['weight' => 500]);
        CartItem::factory()->for($user)->for(Product::factory()->create(['weight' => 9000, 'stock' => 0]))->create(['quantity' => 1]);
        $this->assertSame(20000, $this->quote('hcm')['fee']);
    }

    public function test_admin_sets_weight_and_box_size_of_a_product(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $product = Product::factory()->create();
        $body = [
            'category_id' => $product->category_id, 'brand_id' => $product->brand_id, 'name' => 'LEGO to', 'sku' => 'BIG-1',
            'price' => 100000, 'min_age' => 6, 'status' => 'active', 'weight' => 5200, 'length_cm' => 55, 'width_cm' => 38, 'height_cm' => 14,
        ];
        $url = "/api/v1/admin/products/{$product->id}";

        $this->putJson($url, $body)->assertOk()
            ->assertJsonPath('data.weight', 5200)->assertJsonPath('data.length_cm', 55)->assertJsonPath('data.shipping_weight', 5852);
        // Kích thước: điền đủ cả 3 hoặc bỏ trống cả 3.
        $this->putJson($url, [...$body, 'height_cm' => null])->assertUnprocessable()->assertJsonValidationErrors('height_cm');
        $this->putJson($url, [...$body, 'weight' => 0])->assertUnprocessable()->assertJsonValidationErrors('weight');
        $this->putJson($url, [...$body, 'length_cm' => null, 'width_cm' => null, 'height_cm' => null])->assertOk()->assertJsonPath('data.shipping_weight', 5200);
    }

    public function test_chatbot_mentions_extra_weight_and_free_shipping(): void
    {
        config(['shop.shipping' => [...self::SETTINGS, 'free_from' => 2000000, 'free_max' => 50000]]);
        $text = $this->postJson('/api/v1/chat', ['message' => 'có freeship không'])->assertJsonPath('data.intent', 'shipping')->json('data.text');

        foreach (['1kg', '10.000đ', '2.000.000đ', 'tối đa 50.000đ'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
    }

    private function placeTo(?string $province, array $overrides = [])
    {
        $user = User::factory()->create();
        CartItem::factory()->for($user)->for(Product::factory()->create(['price' => 100000, 'stock' => 9]))->create(['quantity' => 2]);
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/orders', [
            'recipient_name' => 'Nguyễn Văn A', 'phone' => '0901234567', 'address' => '12 Lê Lợi, P. Bến Thành',
            'province' => $province, 'payment_method' => 'cod', ...$overrides,
        ]);
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function zones(): array
    {
        return [
            'cùng tỉnh' => ['hcm', 20000, 'same_province'],
            'cùng miền' => ['can-tho', 30000, 'same_region'],
            'khác miền' => ['ha-noi', 45000, 'other_region'],
        ];
    }

    #[DataProvider('zones')]
    public function test_order_fee_depends_on_destination(string $province, int $fee, string $zone): void
    {
        $this->placeTo($province)
            ->assertCreated()
            ->assertJsonPath('data.shipping_fee', $fee)
            ->assertJsonPath('data.total', 200000 + $fee);

        $quote = collect($this->getJson('/api/v1/shipping/provinces')->assertOk()->json('data'))->firstWhere('code', $province);
        $this->assertSame([$fee, $zone], [$quote['fee'], $quote['zone']['value']]);
    }

    public function test_province_list_has_all_34_provinces(): void
    {
        $this->getJson('/api/v1/shipping/provinces')->assertOk()->assertJsonCount(34, 'data');
    }

    public function test_address_shown_includes_the_province(): void
    {
        $this->placeTo('ha-noi')
            ->assertJsonPath('data.address', '12 Lê Lợi, P. Bến Thành, Hà Nội')
            ->assertJsonPath('data.province', ['code' => 'ha-noi', 'name' => 'Hà Nội']);
    }

    public function test_province_is_required_and_must_be_known(): void
    {
        $this->placeTo(null)->assertUnprocessable()->assertJsonValidationErrors(['province' => 'Vui lòng chọn tỉnh/thành nhận hàng.']);
        $this->placeTo('atlantis')->assertUnprocessable()->assertJsonValidationErrors('province');
        $this->assertSame(0, Order::count());
    }

    public function test_fee_sent_by_client_is_ignored(): void
    {
        $this->placeTo('ha-noi', ['shipping_fee' => 0])->assertCreated()->assertJsonPath('data.shipping_fee', 45000);
    }

    public function test_admin_changes_fees_without_touching_old_orders(): void
    {
        $this->placeTo('ha-noi');
        $old = Order::sole();

        Sanctum::actingAs(User::factory()->admin()->create());
        $new = [...self::SETTINGS, 'province' => 'ha-noi', 'same_province' => 15000, 'same_region' => 25000, 'other_region' => 50000];
        $this->putJson('/api/v1/admin/settings/shipping', $new)->assertOk()->assertJsonPath('data.shipping', $new);

        $this->placeTo('ha-noi')->assertJsonPath('data.shipping_fee', 15000);
        $this->placeTo('hcm')->assertJsonPath('data.shipping_fee', 50000);
        $this->assertSame(45000, $old->refresh()->shipping_fee);
    }

    public function test_admin_fee_validation_and_access(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $valid = [...self::SETTINGS, 'same_province' => 1, 'same_region' => 2, 'other_region' => 3];
        $this->putJson('/api/v1/admin/settings/shipping', [...$valid, 'province' => 'x', 'same_region' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors(['province', 'same_region']);

        // Càng xa không được rẻ hơn càng gần.
        $this->putJson('/api/v1/admin/settings/shipping', [...$valid, 'other_region' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('other_region');

        Sanctum::actingAs(User::factory()->create());
        $this->putJson('/api/v1/admin/settings/shipping', $valid)->assertForbidden();
    }

    public function test_chatbot_quotes_the_province_in_the_question(): void
    {
        $ask = fn (string $m) => $this->postJson('/api/v1/chat', ['message' => $m])->assertJsonPath('data.intent', 'shipping')->json('data.text');

        $this->assertStringContainsString('Đà Nẵng là 45.000đ', $ask('ship ve da nang bao nhieu'));
        $this->assertStringContainsString('TP. Hồ Chí Minh là 20.000đ', $ask('phí ship sài gòn'));
        $general = $ask('phí ship bao nhiêu');
        foreach (['20.000đ', '30.000đ', '45.000đ'] as $fee) {
            $this->assertStringContainsString($fee, $general);
        }
    }
}
