<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductGenderTest extends TestCase
{
    use RefreshDatabase;

    private function seedThree(): void
    {
        foreach (['boy', 'girl', 'unisex'] as $gender) {
            Product::factory()->create(['name' => "Mon {$gender}", 'slug' => $gender, 'gender' => $gender, 'min_age' => 3]);
        }
    }

    /** @return list<string> */
    private function slugs(array $products): array
    {
        return collect($products)->pluck('slug')->sort()->values()->all();
    }

    public function test_filter_includes_unisex_products(): void
    {
        $this->seedThree();
        $list = fn (string $query) => $this->slugs($this->getJson("/api/v1/products{$query}")->assertOk()->json('data'));

        $this->assertSame(['boy', 'unisex'], $list('?gender=boy'));
        $this->assertSame(['girl', 'unisex'], $list('?gender=girl'));
        $this->assertSame(['boy', 'girl', 'unisex'], $list(''));
        $this->getJson('/api/v1/products?gender=robot')->assertUnprocessable()->assertJsonValidationErrors('gender');
    }

    public function test_admin_sets_gender_and_default_is_unisex(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $payload = [
            'category_id' => Category::factory()->create()->id, 'brand_id' => Brand::factory()->create()->id,
            'name' => 'Búp bê', 'sku' => 'BB-1', 'price' => 100000, 'stock' => 1, 'min_age' => 3, 'status' => 'active',
        ];

        $this->postJson('/api/v1/admin/products', $payload)->assertCreated()->assertJsonPath('data.gender', ['value' => 'unisex', 'label' => 'Cả bé trai và bé gái']);
        $this->postJson('/api/v1/admin/products', [...$payload, 'sku' => 'BB-2', 'gender' => 'girl'])
            ->assertCreated()->assertJsonPath('data.gender.value', 'girl');
        $this->postJson('/api/v1/admin/products', [...$payload, 'sku' => 'BB-3', 'gender' => 'x'])->assertJsonValidationErrors('gender');
    }

    public function test_chatbot_gift_advice_skips_toys_for_the_other_gender(): void
    {
        $this->seedThree();

        $reply = $this->postJson('/api/v1/chat', ['message' => 'quà cho bé gái 6 tuổi'])->assertOk();

        $this->assertSame(['girl', 'unisex'], $this->slugs($reply->json('data.products')));
    }

    public function test_chatbot_more_keeps_the_gender(): void
    {
        $girl = Product::factory()->create(['gender' => 'girl', 'min_age' => 3]);
        Product::factory()->create(['gender' => 'boy', 'min_age' => 3]);

        $this->postJson('/api/v1/chat', ['message' => 'xem mẫu khác', 'context' => ['min_age' => 6, 'gender' => 'girl', 'seen' => [$girl->id]]])
            ->assertOk()->assertJsonPath('data.products', []);
    }

    public function test_chosen_category_wins_over_gender(): void
    {
        $gundam = Category::factory()->create(['name' => 'Gundam', 'slug' => 'gundam']);
        Product::factory()->create(['category_id' => $gundam->id, 'slug' => 'rx', 'gender' => 'boy', 'min_age' => 6]);

        $reply = $this->postJson('/api/v1/chat', ['message' => 'quà gundam cho bé gái 8 tuổi'])->assertOk();

        $this->assertSame(['rx'], $this->slugs($reply->json('data.products')));
    }
}
