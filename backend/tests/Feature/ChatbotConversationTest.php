<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Chatbot "thông minh hơn": sửa lỗi gõ/teencode, hỏi về 1 sản phẩm cụ thể, nhớ ngữ cảnh nhiều lượt, tư vấn quà theo từng bước.
 */
class ChatbotConversationTest extends TestCase
{
    use RefreshDatabase;

    private Category $gundam;

    private Category $figure;

    private Brand $bandai;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.hotline' => '0123456789', 'shop.shipping' => ['province' => 'hcm', 'same_province' => 20000, 'same_region' => 30000, 'other_region' => 45000]]);

        $this->gundam = Category::factory()->create(['name' => 'Gundam / Gunpla', 'slug' => 'gundam']);
        $this->figure = Category::factory()->create(['name' => 'Figure', 'slug' => 'figure']);
        $this->bandai = Brand::factory()->create(['name' => 'Bandai', 'slug' => 'bandai']);
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    private function ask(string $message, ?array $context = null, ?string $product = null): TestResponse
    {
        return $this->postJson('/api/v1/chat', array_filter(['message' => $message, 'context' => $context, 'product' => $product]))
            ->assertOk();
    }

    /** @param array<string, mixed> $attributes */
    private function product(array $attributes = []): Product
    {
        return Product::factory()->create($attributes + ['category_id' => $this->figure->id, 'stock' => 50]);
    }

    // ── Lỗi gõ & teencode ────────────────────────────────────────

    public function test_corrects_typos_against_category_names(): void
    {
        $this->product(['category_id' => $this->gundam->id, 'price' => 500000]);

        $response = $this->ask('co gundum duoi 1tr ko')
            ->assertJsonPath('data.intent', 'products')
            ->assertJsonPath('data.context.category', 'gundam')
            ->assertJsonPath('data.context.price_max', 1000000)
            ->assertJsonCount(1, 'data.products');

        $this->assertStringContainsString('“Gundam”', $response->json('data.text'));
    }

    public function test_corrects_typos_against_product_names(): void
    {
        $luffy = $this->product(['name' => 'Luffy Gear Five']);
        $this->product(['name' => 'Zoro Wano']);

        $this->ask('lufy')
            ->assertJsonPath('data.context.q', 'luffy')
            ->assertJsonPath('data.products.0.id', $luffy->id);
    }

    public function test_teencode_k_after_a_number_still_means_thousand(): void
    {
        $this->ask('figure dưới 500 k')->assertJsonPath('data.context.price_max', 500000);
    }

    public function test_understands_teencode_question_words(): void
    {
        $product = $this->product(['price' => 450000]);

        $text = $this->ask('cai nay bn tien v', product: $product->slug)
            ->assertJsonPath('data.intent', 'product_info')
            ->json('data.text');

        $this->assertStringContainsString('450.000đ', $text);
    }

    // ── Hỏi về một sản phẩm cụ thể ───────────────────────────────

    public function test_answers_stock_of_the_product_being_viewed_and_only_that(): void
    {
        $product = $this->product(['stock' => 2, 'price' => 300000]);

        $response = $this->ask('còn hàng không shop', product: $product->slug)
            ->assertJsonPath('data.intent', 'product_info')
            ->assertJsonPath('data.products.0.id', $product->id)
            ->assertJsonPath('data.context.focus', $product->id)
            ->assertJsonPath('data.link.to', "/products/{$product->slug}");

        $text = $response->json('data.text');
        $this->assertStringContainsString('chỉ còn 2', $text);
        $this->assertStringNotContainsString('300.000đ', $text);
    }

    public function test_out_of_stock_product_suggests_similar_items(): void
    {
        $product = $this->product(['stock' => 0]);

        $response = $this->ask('cái này còn không', product: $product->slug);

        $this->assertStringContainsString('hết hàng', $response->json('data.text'));
        $this->assertContains('Có món nào tương tự không?', $response->json('data.suggestions'));
    }

    public function test_answers_price_with_discount(): void
    {
        $product = $this->product(['price' => 1000000, 'sale_price' => 700000]);

        $text = $this->ask('giá bao nhiêu', product: $product->slug)->json('data.text');

        $this->assertStringContainsString('700.000đ', $text);
        $this->assertStringContainsString('giảm 30%', $text);
    }

    public function test_answers_age_compared_to_the_childs_age_from_context(): void
    {
        $product = $this->product(['min_age' => 8]);

        $text = $this->ask('nó hợp bé mấy tuổi', ['focus' => $product->id, 'min_age' => 6])
            ->assertJsonPath('data.intent', 'product_info')
            ->json('data.text');

        $this->assertStringContainsString('từ 8 tuổi', $text);
        $this->assertStringContainsString('bé 6 tuổi', $text);
    }

    public function test_ordinal_refers_to_the_last_list_shown(): void
    {
        $first = $this->product();
        $second = $this->product(['price' => 820000]);

        $this->ask('cái thứ 2 giá bao nhiêu', ['shown' => [$first->id, $second->id]])
            ->assertJsonPath('data.intent', 'product_info')
            ->assertJsonPath('data.products.0.id', $second->id)
            ->assertJsonPath('data.context.focus', $second->id);
    }

    public function test_finds_the_product_by_name_in_a_question(): void
    {
        $rx78 = $this->product(['name' => 'RX-78-2 Gundam Ver 2.0', 'category_id' => $this->gundam->id]);
        $this->product(['name' => 'Zaku II', 'category_id' => $this->gundam->id]);

        $this->ask('RX-78 còn hàng không')
            ->assertJsonPath('data.intent', 'product_info')
            ->assertJsonPath('data.products.0.id', $rx78->id);
    }

    public function test_describes_the_product_from_its_description(): void
    {
        $product = $this->product(['description' => '<p>Mô hình <strong>tỉ lệ 1/144</strong>, khớp cử động linh hoạt.</p>']);

        $text = $this->ask('giới thiệu sản phẩm này', product: $product->slug)->json('data.text');

        $this->assertStringContainsString('tỉ lệ 1/144, khớp cử động linh hoạt', $text);
        $this->assertStringNotContainsString('<strong>', $text);
    }

    public function test_question_without_any_product_asks_which_one(): void
    {
        $this->ask('giá bao nhiêu')->assertJsonPath('data.intent', 'clarify');
    }

    public function test_compares_two_products_from_the_list(): void
    {
        $cheap = $this->product(['name' => 'Alpha', 'price' => 300000, 'min_age' => 6]);
        $pricey = $this->product(['name' => 'Beta', 'price' => 500000, 'min_age' => 14]);

        $response = $this->ask('so sánh cái 1 và cái 2', ['shown' => [$cheap->id, $pricey->id]])
            ->assertJsonPath('data.intent', 'compare')
            ->assertJsonCount(2, 'data.products');

        $this->assertStringContainsString('Alpha rẻ hơn 200.000đ', $response->json('data.text'));
    }

    public function test_similar_products_are_from_the_same_category_and_exclude_itself(): void
    {
        $base = $this->product(['category_id' => $this->gundam->id, 'price' => 500000]);
        // Rẻ hơn món gốc → hiệu giá âm (từng làm MySQL báo tràn số với cột UNSIGNED).
        $near = $this->product(['category_id' => $this->gundam->id, 'price' => 450000]);
        $far = $this->product(['category_id' => $this->gundam->id, 'price' => 900000]);
        $this->product(['category_id' => $this->figure->id, 'price' => 500000]);

        $this->ask('có món nào tương tự không', product: $base->slug)
            ->assertJsonPath('data.intent', 'similar')
            ->assertJsonCount(2, 'data.products')
            ->assertJsonPath('data.products.0.id', $near->id)
            ->assertJsonPath('data.products.1.id', $far->id);
    }

    public function test_too_expensive_suggests_cheaper_items_of_the_same_kind(): void
    {
        $base = $this->product(['category_id' => $this->gundam->id, 'price' => 800000]);
        $cheaper = $this->product(['category_id' => $this->gundam->id, 'price' => 500000]);
        $this->product(['category_id' => $this->gundam->id, 'price' => 900000]);

        $this->ask('đắt quá', product: $base->slug)
            ->assertJsonPath('data.intent', 'similar')
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.id', $cheaper->id);
    }

    public function test_short_filler_words_are_not_used_as_keywords(): void
    {
        $boardGames = Category::factory()->create(['name' => 'Board game', 'slug' => 'board-game']);
        $game = $this->product(['category_id' => $boardGames->id]);
        $this->product(['name' => 'Tomica Cars']);

        $this->ask('board game cho cả nhà')
            ->assertJsonPath('data.context.category', 'board-game')
            ->assertJsonPath('data.context.q', null)
            ->assertJsonPath('data.products.0.id', $game->id);
    }

    public function test_hidden_product_page_is_ignored(): void
    {
        $hidden = $this->product(['status' => 'hidden']);

        $this->ask('còn hàng không', product: $hidden->slug)->assertJsonPath('data.intent', 'clarify');
    }

    // ── Nhớ ngữ cảnh ─────────────────────────────────────────────

    public function test_refinement_keeps_previous_filters(): void
    {
        $match = $this->product(['category_id' => $this->gundam->id, 'brand_id' => $this->bandai->id, 'price' => 1500000]);
        $this->product(['category_id' => $this->figure->id, 'brand_id' => $this->bandai->id, 'price' => 1500000]);
        $this->product(['category_id' => $this->gundam->id, 'price' => 1500000]);

        $this->ask('còn của bandai không', ['category' => 'gundam', 'price_max' => 2000000])
            ->assertJsonPath('data.context.category', 'gundam')
            ->assertJsonPath('data.context.brand', 'bandai')
            ->assertJsonPath('data.context.price_max', 2000000)
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.id', $match->id);
    }

    public function test_new_topic_replaces_filters_but_remembers_the_childs_age(): void
    {
        $this->product(['min_age' => 3]);

        $this->ask('xem figure', ['category' => 'gundam', 'price_max' => 500000, 'min_age' => 6])
            ->assertJsonPath('data.context.category', 'figure')
            ->assertJsonPath('data.context.price_max', null)
            ->assertJsonPath('data.context.min_age', 6);
    }

    public function test_show_more_skips_products_already_seen(): void
    {
        $products = Product::factory()->count(6)->create(['category_id' => $this->figure->id]);
        $seen = $products->take(4)->pluck('id')->all();

        $ids = $this->ask('xem mẫu khác', ['category' => 'figure', 'shown' => $seen, 'seen' => $seen])
            ->assertJsonPath('data.intent', 'products')
            ->assertJsonCount(2, 'data.products')
            ->json('data.products.*.id');

        $this->assertEmpty(array_intersect($ids, $seen));
    }

    public function test_info_answers_keep_the_conversation_context(): void
    {
        $this->ask('phí ship bao nhiêu', ['category' => 'gundam', 'shown' => [1, 2]])
            ->assertJsonPath('data.intent', 'shipping')
            ->assertJsonPath('data.context.category', 'gundam')
            ->assertJsonPath('data.context.shown', [1, 2]);
    }

    public function test_product_cards_explain_why_they_are_suggested(): void
    {
        $this->product(['price' => 1000000, 'sale_price' => 800000]);

        $this->ask('xem figure')->assertJsonPath('data.products.0.reason', 'Giảm 20%');
    }

    public function test_sale_question_lists_discounted_products(): void
    {
        $onSale = $this->product(['price' => 1000000, 'sale_price' => 800000]);
        $this->product();

        $this->ask('có gì đang giảm giá không')
            ->assertJsonPath('data.intent', 'products')
            ->assertJsonPath('data.context.on_sale', true)
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.id', $onSale->id);
    }

    // ── Tư vấn quà từng bước ─────────────────────────────────────

    public function test_vague_gift_request_asks_the_childs_age_first(): void
    {
        $response = $this->ask('mình muốn mua đồ chơi tặng cháu')
            ->assertJsonPath('data.intent', 'ask')
            ->assertJsonPath('data.context.ask', 'age')
            ->assertJsonCount(0, 'data.products');

        $this->assertContains('6–8 tuổi', $response->json('data.suggestions'));
        $this->assertContains('Sao cũng được', $response->json('data.suggestions'));
    }

    public function test_remembers_boy_or_girl_and_mentions_it(): void
    {
        $response = $this->ask('quà cho bé gái')
            ->assertJsonPath('data.context.ask', 'age')
            ->assertJsonPath('data.context.gender', 'girl');

        $this->assertStringContainsString('bé gái', $response->json('data.text'));
    }

    public function test_answering_the_age_moves_on_to_interests(): void
    {
        $response = $this->ask('6', ['gift' => true, 'ask' => 'age', 'gender' => 'boy'])
            ->assertJsonPath('data.intent', 'ask')
            ->assertJsonPath('data.context.ask', 'interest')
            ->assertJsonPath('data.context.min_age', 6)
            ->assertJsonPath('data.context.gender', 'boy');

        $this->assertContains('Gundam / Gunpla', $response->json('data.suggestions'));
        $this->assertStringContainsString('6 tuổi', $response->json('data.text'));
    }

    public function test_skipping_a_question_moves_on(): void
    {
        $this->ask('sao cũng được', ['gift' => true, 'ask' => 'age'])
            ->assertJsonPath('data.context.ask', 'gender')
            ->assertJsonPath('data.context.min_age', null);
    }

    public function test_choosing_an_interest_shows_products_and_asks_the_budget(): void
    {
        $match = $this->product(['category_id' => $this->gundam->id, 'min_age' => 6]);
        $this->product(['category_id' => $this->gundam->id, 'min_age' => 14]);
        $this->product(['category_id' => $this->figure->id, 'min_age' => 3]);

        $response = $this->ask('Gundam / Gunpla', ['gift' => true, 'ask' => 'interest', 'min_age' => 6, 'gender' => 'boy'])
            ->assertJsonPath('data.intent', 'products')
            ->assertJsonPath('data.context.ask', 'budget')
            ->assertJsonPath('data.context.category', 'gundam')
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.id', $match->id);

        $this->assertContains('Dưới 300k', $response->json('data.suggestions'));
    }

    public function test_answering_the_budget_filters_the_final_list(): void
    {
        $cheap = $this->product(['category_id' => $this->gundam->id, 'min_age' => 6, 'price' => 250000]);
        $this->product(['category_id' => $this->gundam->id, 'min_age' => 6, 'price' => 900000]);

        $this->ask('Dưới 300k', ['gift' => true, 'ask' => 'budget', 'min_age' => 6, 'category' => 'gundam', 'gender' => 'boy'])
            ->assertJsonPath('data.intent', 'products')
            ->assertJsonPath('data.context.ask', null)
            ->assertJsonPath('data.context.price_max', 300000)
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.id', $cheap->id);
    }

    public function test_toys_for_a_child_with_age_show_products_then_ask_boy_or_girl(): void
    {
        $this->product(['min_age' => 6]);

        $response = $this->ask('do choi cho be 6 tuoi')
            ->assertJsonPath('data.intent', 'products')
            ->assertJsonPath('data.context.ask', 'gender')
            ->assertJsonPath('data.context.min_age', 6)
            ->assertJsonCount(1, 'data.products');

        $this->assertContains('Bé gái', $response->json('data.suggestions'));
        $this->assertContains('Bé trai', $response->json('data.suggestions'));
    }

    public function test_answering_boy_or_girl_keeps_the_known_age_and_asks_interests(): void
    {
        $this->product(['min_age' => 6]);

        $response = $this->ask('be gai thi sao', ['gift' => true, 'ask' => 'gender', 'min_age' => 6, 'done' => ['age']])
            ->assertJsonPath('data.context.ask', 'interest')
            ->assertJsonPath('data.context.gender', 'girl')
            ->assertJsonPath('data.context.min_age', 6);

        $this->assertStringContainsString('bé gái 6 tuổi', $response->json('data.text'));
        // Bé gái: Figure được gợi ý trước Gundam.
        $this->assertSame('Figure', $response->json('data.suggestions.0'));
    }

    public function test_mentioning_boy_or_girl_mid_flow_updates_instead_of_restarting(): void
    {
        $this->ask('bé gái thì sao', ['gift' => true, 'ask' => 'interest', 'min_age' => 6, 'gender' => 'boy', 'done' => ['age', 'gender']])
            ->assertJsonPath('data.context.ask', 'interest')
            ->assertJsonPath('data.context.gender', 'girl')
            ->assertJsonPath('data.context.min_age', 6);
    }

    public function test_new_gift_question_reuses_what_is_already_known(): void
    {
        $this->product(['min_age' => 6]);

        // Tư vấn xong cho bé trai thích Gundam, giờ hỏi sang bé gái → nhớ tuổi, hỏi lại sở thích (không hỏi lại tuổi).
        $this->ask('còn bé gái thì sao', ['gift' => true, 'min_age' => 6, 'gender' => 'boy', 'category' => 'gundam',
            'done' => ['age', 'gender', 'interest', 'budget']])
            ->assertJsonPath('data.context.ask', 'interest')
            ->assertJsonPath('data.context.gender', 'girl')
            ->assertJsonPath('data.context.min_age', 6)
            ->assertJsonPath('data.context.category', null);
    }

    public function test_gift_question_after_a_normal_search_reads_the_known_age(): void
    {
        $this->ask('quà cho bé gái', ['category' => 'figure', 'min_age' => 8])
            ->assertJsonPath('data.context.min_age', 8)
            ->assertJsonPath('data.context.ask', 'interest');
    }

    public function test_skipping_boy_or_girl_is_not_asked_again(): void
    {
        $this->ask('Sao cũng được', ['gift' => true, 'ask' => 'gender', 'min_age' => 6, 'done' => ['age']])
            ->assertJsonPath('data.context.ask', 'interest')
            ->assertJsonPath('data.context.gender', 'any');

        $this->ask('sao cũng được', ['gift' => true, 'ask' => 'interest', 'min_age' => 6, 'gender' => 'any', 'done' => ['age', 'gender']])
            ->assertJsonPath('data.context.ask', 'budget');
    }

    public function test_knowing_boy_or_girl_puts_preferred_kinds_first_without_hiding_others(): void
    {
        $lego = Category::factory()->create(['name' => 'LEGO', 'slug' => 'lego']);
        $gundamKit = $this->product(['category_id' => $this->gundam->id, 'min_age' => 6]);
        $legoSet = $this->product(['category_id' => $lego->id, 'min_age' => 6]);

        $girl = $this->ask('bé gái', ['gift' => true, 'ask' => 'gender', 'min_age' => 6, 'done' => ['age']])
            ->json('data.products.*.id');
        $boy = $this->ask('bé trai', ['gift' => true, 'ask' => 'gender', 'min_age' => 6, 'done' => ['age']])
            ->json('data.products.*.id');

        $this->assertSame([$legoSet->id, $gundamKit->id], $girl);
        $this->assertSame([$gundamKit->id, $legoSet->id], $boy);
    }

    public function test_gift_suggestions_leave_out_accessories(): void
    {
        $accessories = Category::factory()->create(['name' => 'Phụ kiện', 'slug' => 'phu-kien']);
        $toy = $this->product(['min_age' => 6]);
        $this->product(['category_id' => $accessories->id, 'min_age' => 6]);

        $this->ask('đồ chơi cho bé 6 tuổi')
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.id', $toy->id)
            ->assertJsonMissingPath('data.context.not_category');
    }

    public function test_either_boy_or_girl_answer_skips_both_questions(): void
    {
        $this->ask('trai gái gì cũng được', ['gift' => true, 'ask' => 'age'])
            ->assertJsonPath('data.context.gender', 'any')
            ->assertJsonPath('data.context.ask', 'interest');
    }

    public function test_late_age_answer_is_still_understood(): void
    {
        $this->ask('8', ['gift' => true, 'ask' => 'gender', 'done' => ['age']])
            ->assertJsonPath('data.context.min_age', 8)
            ->assertJsonPath('data.context.ask', 'gender');
    }

    public function test_budget_without_matches_offers_the_cheapest_alternatives(): void
    {
        $cheapest = $this->product(['category_id' => $this->gundam->id, 'min_age' => 6, 'price' => 400000]);
        $this->product(['category_id' => $this->gundam->id, 'min_age' => 6, 'price' => 900000]);

        $response = $this->ask('Dưới 300k', ['gift' => true, 'ask' => 'budget', 'min_age' => 6, 'category' => 'gundam', 'gender' => 'boy'])
            ->assertJsonPath('data.products.0.id', $cheapest->id)
            ->assertJsonPath('data.context.price_max', 300000);

        $this->assertStringContainsString('rẻ nhất', $response->json('data.text'));
    }

    public function test_a_number_after_the_gift_list_changes_the_budget(): void
    {
        $match = $this->product(['min_age' => 6, 'price' => 450000]);
        $this->product(['min_age' => 6, 'price' => 900000]);

        $this->ask('500', ['gift' => true, 'min_age' => 6, 'gender' => 'any', 'done' => ['age', 'gender', 'interest', 'budget']])
            ->assertJsonPath('data.context.price_max', 500000)
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.id', $match->id);
    }

    public function test_a_different_question_during_the_gift_flow_is_answered_normally(): void
    {
        $this->ask('phí ship bao nhiêu', ['gift' => true, 'ask' => 'age'])
            ->assertJsonPath('data.intent', 'shipping')
            ->assertJsonPath('data.context.ask', null);
    }

    public function test_gift_request_with_age_shows_products_and_offers_interests(): void
    {
        $this->product(['min_age' => 6]);

        $response = $this->ask('quà cho bé trai 6 tuổi')
            ->assertJsonPath('data.intent', 'products')
            ->assertJsonPath('data.context.ask', 'interest')
            ->assertJsonPath('data.context.gender', 'boy');

        $this->assertContains('Gundam / Gunpla', $response->json('data.suggestions'));
    }

    // ── Validate ─────────────────────────────────────────────────

    public function test_rejects_bad_context_values(): void
    {
        $this->postJson('/api/v1/chat', ['message' => 'hi', 'context' => ['ask' => 'hack']])->assertUnprocessable();
        $this->postJson('/api/v1/chat', ['message' => 'hi', 'context' => ['shown' => ['x']]])->assertUnprocessable();
        $this->postJson('/api/v1/chat', ['message' => 'hi', 'product' => str_repeat('a', 300)])->assertUnprocessable();
    }
}
