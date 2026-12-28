<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Chatbot\AccountAssistant;
use App\Services\Chatbot\GiftAdvisor;
use App\Services\Chatbot\OrderCard;
use App\Services\Chatbot\ProductQuestions;
use App\Services\Chatbot\ProductSearch;
use App\Services\Chatbot\Reply;
use App\Services\Chatbot\Vocabulary;
use App\Support\ChatMessage;
use App\Support\Shipping;
use App\Support\ShopSettings;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Chatbot theo kịch bản (không dùng AI): hiểu câu bằng từ khoá + từ vựng của shop, trả lời bằng dữ liệu thật.
 *
 * Mỗi câu đi qua: chuẩn hoá (bỏ dấu, teencode) → sửa lỗi gõ → lần lượt các bộ xử lý, bộ nào nhận thì trả lời:
 * tài khoản (huỷ đơn, giỏ hàng, yêu thích, gợi ý riêng) → câu hỏi thường gặp (cách đặt hàng, chính hãng, tài khoản)
 * → đơn hàng / đổi trả / thanh toán / ship / hotline → trả lời câu bot đang hỏi dở (tư vấn quà) → hỏi về 1 sản phẩm
 * → bắt đầu tư vấn quà → "xem mẫu khác" → tìm sản phẩm → chào hỏi → không hiểu (nói thẳng, gợi ý hotline).
 *
 * `context` là trí nhớ của cuộc trò chuyện (bộ lọc, danh sách vừa hiện, món đang bàn, câu đang hỏi dở);
 * frontend gửi lại nguyên vẹn ở tin sau.
 */
class ChatbotService
{
    /** @var array<string, list<string>> */
    private const INTENTS = [
        'orders' => ['don hang', 'don cua', 'ma don', 'tra don', 'kiem tra don', 'theo doi don', 'don minh', 'don toi',
            'don em', 'toi dau', 'den dau', 'giao chua', 'da giao', 'bao gio giao', 'khi nao giao', 'nhan duoc hang chua', 'order'],
        'returns' => ['doi tra', 'tra hang', 'tra lai', 'doi hang', 'hoan tien', 'hoan hang', 'khong ung', 'bi loi',
            'bi hong', 'hu hong', 'bi vo', 'bao hanh'],
        'payment' => ['thanh toan', 'chuyen khoan', 'cod', 'qr', 'tra tien', 'tien mat', 'quet ma', 'so tai khoan', 'stk', 'tra gop'],
        'shipping' => ['ship', 'phi giao', 'phi van chuyen', 'van chuyen', 'giao hang', 'tien giao', 'freeship', 'giao mat',
            'giao trong', 'bao lau'],
        'hotline' => ['hotline', 'so dien thoai', 'lien he', 'goi dien', 'nhan vien', 'zalo', 'gap nguoi', 'nguoi that'],
    ];

    /** @var array<string, list<string>> */
    private const FAQ = [
        'how_to_order' => ['cach dat hang', 'dat hang nhu the nao', 'dat hang sao', 'dat hang the nao', 'mua hang nhu the nao',
            'cach mua', 'lam sao de mua', 'lam sao dat', 'lam sao mua', 'huong dan dat', 'huong dan mua', 'mua the nao', 'dat nhu the nao'],
        'authentic' => ['chinh hang', 'hang that', 'hang gia', 'hang fake', 'fake', 'hang nhai', 'hang auth', 'hang real'],
        // Không dùng "tài khoản" trơn: "số tài khoản" là câu hỏi thanh toán.
        'account' => ['doi mat khau', 'quen mat khau', 'mat khau', 'doi ten', 'tao tai khoan', 'tai khoan cua toi', 'tai khoan cua minh',
            'thong tin tai khoan', 'sua tai khoan', 'doi so dien thoai', 'doi thong tin', 'dang ky'],
    ];

    private const GREETINGS = ['xin chao', 'chao', 'hello', 'hi', 'hey', 'alo', 'shop oi'];

    private const THANKS = ['cam on', 'thank', 'thanks', 'ok'];

    public function __construct(
        private Vocabulary $vocabulary,
        private ProductSearch $search,
        private ProductQuestions $questions,
        private GiftAdvisor $gift,
        private AccountAssistant $account,
    ) {}

    /**
     * @param  array<string, mixed>  $context  trí nhớ từ lần trả lời trước
     * @param  string|null  $productSlug  sản phẩm khách đang mở (trang chi tiết)
     * @return array<string, mixed>
     */
    public function reply(string $message, array $context, ?User $user, ?string $productSlug = null): array
    {
        $chat = new ChatMessage($message);
        $corrections = $this->vocabulary->correct($chat, $this->intentWords());

        $page = $productSlug
            ? Product::query()->active()->with(['brand', 'category.parent', 'images' => fn ($q) => $q->limit(2)])->where('slug', $productSlug)->first()
            : null;
        // Vừa mở trang sản phẩm khác → "cái này" là sản phẩm đó.
        if ($page && ($context['page'] ?? null) !== $page->slug) {
            $context['focus'] = $page->id;
        }
        $context = Arr::except($context, $page ? [] : ['page']);

        $reply = $this->account->reply(clone $chat, $user)
            ?? $this->faq($chat)
            ?? $this->shopInfo($chat, $message, $user)
            ?? $this->gift->answer(clone $chat, $context)
            ?? $this->questions->reply(clone $chat, $context, $page)
            ?? $this->gift->start(clone $chat, $context)
            ?? $this->search->more(clone $chat, $context)
            ?? $this->search->reply(clone $chat, $context)
            ?? $this->smallTalk($chat, $page, $user);

        // Câu không đụng tới ngữ cảnh (hỏi ship, chào…) → giữ nguyên trí nhớ, chỉ bỏ câu đang hỏi dở.
        $reply['context'] ??= Arr::except($context, ['ask']);
        if ($page) {
            $reply['context']['page'] = $page->slug;
        }
        $reply['context'] = $reply['context'] ?: null;

        if ($corrections) {
            $pairs = collect($corrections)->map(fn (string $to, string $from) => "“{$from}” là “{$to}”")->implode(', ');
            $reply['text'] = "(Mình hiểu {$pairs} nhé.) ".$reply['text'];
        }

        return $reply;
    }

    /**
     * @return list<string>
     */
    private function intentWords(): array
    {
        return [...Reply::wordsOf(array_merge(...array_values(self::INTENTS))), ...ProductSearch::ignoredWords(), ...ChatMessage::STOPWORDS];
    }

    // ── Đơn hàng, chính sách, liên hệ ────────────────────────────

    /**
     * @return array<string, mixed>|null
     */
    private function shopInfo(ChatMessage $chat, string $message, ?User $user): ?array
    {
        foreach (self::INTENTS as $intent => $phrases) {
            if ($chat->has($phrases) || ($intent === 'orders' && (clone $chat)->orderCode())) {
                return match ($intent) {
                    'orders' => $this->orders(new ChatMessage($message), $user),
                    'returns' => $this->returns(),
                    'payment' => $this->payment(),
                    'shipping' => $this->shipping($chat),
                    'hotline' => $this->hotline(),
                };
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function orders(ChatMessage $chat, ?User $user): array
    {
        if (! $user) {
            return Reply::make('orders', 'Bạn đăng nhập để mình tra đơn hàng giúp nhé.',
                link: ['label' => 'Đăng nhập', 'to' => '/login']);
        }

        $orders = $user->orders()->withSum('items as item_count', 'quantity');
        $code = $chat->orderCode();

        if ($code) {
            $order = $orders->where('code', $code)->first();
            if (! $order) {
                return Reply::make('orders', "Mình không thấy đơn {$code} trong tài khoản của bạn. Bạn kiểm tra lại mã đơn nhé.",
                    link: ['label' => 'Xem đơn của tôi', 'to' => '/orders']);
            }

            $text = "Đơn {$order->code} đang ở trạng thái: {$order->status->label()}.";
            if ($order->awaitsTransfer()) {
                $text .= ' Shop chưa nhận được tiền chuyển khoản — mã QR có trong trang chi tiết đơn.';
            }

            return Reply::make('orders', $text, orders: [OrderCard::from($order)],
                link: ['label' => 'Xem chi tiết đơn', 'to' => "/orders/{$order->code}"]);
        }

        /** @var Collection<int, Order> $latest */
        $latest = $orders->latest()->orderByDesc('id')->limit(3)->get();

        if ($latest->isEmpty()) {
            return Reply::make('orders', 'Bạn chưa có đơn hàng nào. Mình tìm vài món hay ho cho bạn nhé?',
                suggestions: ['Món bán chạy', 'Gundam dưới 1 triệu', 'Tư vấn quà cho bé']);
        }

        return Reply::make('orders', 'Đây là '.$latest->count().' đơn gần nhất của bạn:',
            orders: $latest->map(fn (Order $order) => OrderCard::from($order))->all(),
            link: ['label' => 'Xem tất cả đơn', 'to' => '/orders']);
    }

    /**
     * Câu hỏi thường gặp — chỉ trả lời điều đúng với shop (quy trình có thật, không hứa chính sách không có).
     *
     * @return array<string, mixed>|null
     */
    private function faq(ChatMessage $chat): ?array
    {
        $hotline = ShopSettings::hotline();

        return match (true) {
            $chat->has(self::FAQ['how_to_order']) => Reply::make('how_to_order',
                "Đặt hàng chỉ mất 4 bước:\n1. Đăng nhập (hoặc đăng ký tài khoản).\n2. Chọn sản phẩm → “Thêm vào giỏ”.\n"
                ."3. Vào giỏ hàng → “Thanh toán”, nhập người nhận, số điện thoại, địa chỉ.\n"
                .'4. Chọn COD (trả tiền khi nhận) hoặc chuyển khoản QR → “Đặt hàng”. Bạn theo dõi đơn trong mục Đơn hàng.',
                link: ['label' => 'Mở giỏ hàng', 'to' => '/cart'],
                suggestions: ['Phí ship bao nhiêu?', 'Thanh toán bằng gì?', 'Huỷ đơn được không?', 'Tư vấn quà cho bé']),
            $chat->has(self::FAQ['authentic']) => Reply::make('authentic',
                'Toy Store chỉ bán đồ chơi sưu tầm chính hãng'
                .(($brands = Brand::query()->orderBy('name')->limit(5)->pluck('name'))->isNotEmpty() ? ' ('.$brands->join(', ').'…)' : '')
                .', nhập trực tiếp từ hãng và đóng gói kỹ. Nếu hàng có vấn đề, bạn yêu cầu trả hàng trong '
                .(int) config('shop.return_days').' ngày kể từ khi đơn hoàn thành.',
                suggestions: ['Chính sách đổi trả', 'Món bán chạy', 'Đang giảm giá']),
            $chat->has(self::FAQ['account']) => Reply::make('account',
                'Bạn đổi họ tên, số điện thoại và mật khẩu trong trang Tài khoản (email dùng để đăng nhập nên không đổi được). '
                .'Quên mật khẩu thì '.($hotline ? 'gọi hotline '.Reply::phone($hotline) : 'liên hệ shop').' để được hỗ trợ nhé.',
                link: ['label' => 'Mở trang Tài khoản', 'to' => '/account']),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function returns(): array
    {
        $days = (int) config('shop.return_days');

        return Reply::make('returns',
            "Bạn được yêu cầu trả hàng trong {$days} ngày kể từ khi đơn hoàn thành. Vào Đơn hàng → chọn đơn → “Yêu cầu trả hàng”, "
            .'chọn sản phẩm, lý do, kèm ảnh/video tình trạng hàng và số tài khoản nhận tiền hoàn. Shop duyệt xong sẽ chuyển khoản hoàn tiền cho bạn.',
            link: ['label' => 'Đơn hàng của tôi', 'to' => '/orders']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payment(): array
    {
        return Reply::make('payment',
            'Shop nhận 2 cách thanh toán: COD (trả tiền mặt khi nhận hàng) và chuyển khoản bằng mã QR. '
            .'Chọn chuyển khoản thì mã QR hiện ngay sau khi đặt, có sẵn số tiền và nội dung là mã đơn; shop xác nhận khi nhận được tiền.');
    }

    /**
     * @return array<string, mixed>
     */
    private function shipping(ChatMessage $chat): array
    {
        $fees = ShopSettings::shipping();
        $province = Shipping::mentionedIn($chat);
        // Câu có nêu tỉnh/thành → báo đúng phí tới đó; không thì nêu cả 3 mức.
        if ($province) {
            $zone = Shipping::zone($province);
            $text = 'Phí giao tới '.Shipping::name($province).' là '.Reply::money($fees[$zone]).' cho đơn tới 1kg, mỗi kg thêm '
                .Reply::money($fees["extra_{$zone}"]).'.';
        } else {
            $text = 'Phí giao hàng tính theo nơi nhận và cân nặng, shop gửi từ '.Shipping::name($fees['province']).'. Đơn tới 1kg: cùng tỉnh/thành '
                .Reply::money($fees['same_province']).', cùng miền '.Reply::money($fees['same_region']).', khác miền '.Reply::money($fees['other_region'])
                .'. Hàng to, nặng hơn thì mỗi kg thêm '.Reply::money($fees['extra_same_province']).' đến '.Reply::money($fees['extra_other_region']).'.';
        }
        if ($fees['free_from']) {
            $text .= ' Đơn từ '.Reply::money($fees['free_from']).' được '
                .($fees['free_max'] ? 'giảm phí ship tối đa '.Reply::money($fees['free_max']) : 'miễn phí ship').'.';
        }
        $text .= $province ? '' : ' Bạn ở tỉnh nào để mình báo đúng phí?';
        $hotline = ShopSettings::hotline();
        if ($hotline) {
            $text .= ' Muốn hỏi thời gian giao tới chỗ bạn thì gọi hotline '.Reply::phone($hotline).' nhé.';
        }

        return Reply::make('shipping', $text);
    }

    /**
     * @return array<string, mixed>
     */
    private function hotline(): array
    {
        $hotline = ShopSettings::hotline();

        return $hotline
            ? Reply::make('hotline', 'Bạn gọi hotline '.Reply::phone($hotline).' để gặp nhân viên tư vấn nhé.',
                link: ['label' => 'Gọi '.Reply::phone($hotline), 'to' => "tel:{$hotline}"])
            : Reply::make('hotline', 'Hiện shop chưa có số hotline. Bạn cứ hỏi mình về sản phẩm, đơn hàng hay chính sách nhé.');
    }

    // ── Chào hỏi & không hiểu ────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private function smallTalk(ChatMessage $chat, ?Product $page, ?User $user): array
    {
        $hello = $user ? "Chào {$user->name}!" : 'Chào bạn!';
        $pageSuggestions = $page ? ['Còn hàng không?', 'Hợp bé mấy tuổi?', 'Giới thiệu sản phẩm này', 'Có món nào tương tự không?'] : null;

        if ($chat->has(self::THANKS)) {
            return Reply::make('thanks', Reply::pick(['Không có gì ạ! Bạn cần gì cứ hỏi mình nhé.', 'Rất vui được giúp bạn! Cần gì cứ nhắn mình nha.'], $chat->text),
                suggestions: $pageSuggestions);
        }

        if ($chat->has(self::GREETINGS)) {
            return Reply::make('greeting',
                ($page ? "{$hello} Bạn đang xem {$page->name} — muốn hỏi giá, còn hàng hay hợp bé mấy tuổi thì cứ hỏi mình nhé." :
                "{$hello} Mình là trợ lý của Toy Store. Mình tìm đồ chơi theo tên, giá, độ tuổi, tư vấn quà, so sánh sản phẩm, "
                .'xem giỏ hàng, tra đơn hàng và trả lời về đổi trả, phí ship, thanh toán.'),
                suggestions: $pageSuggestions);
        }

        if ($page) {
            return Reply::make('fallback',
                "Mình chưa hiểu câu này lắm. Bạn đang xem {$page->name} — bạn có thể hỏi mình giá, còn hàng không, hợp bé mấy tuổi hoặc món tương tự nhé.",
                suggestions: $pageSuggestions);
        }

        $hotline = ShopSettings::hotline();

        return Reply::make('fallback',
            'Xin lỗi, mình chưa hiểu câu này. Bạn thử hỏi kiểu “Gundam dưới 1 triệu”, “quà cho bé 6 tuổi” hoặc chọn một gợi ý bên dưới'
            .($hotline ? ', hay gọi hotline '.Reply::phone($hotline).' để gặp nhân viên' : '').' nhé.');
    }
}
