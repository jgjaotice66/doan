<?php

namespace App\Services\Chatbot;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\ChatMessage;
use Illuminate\Support\Str;

/**
 * Từ vựng của shop (tên danh mục, thương hiệu, sản phẩm) — để nhận ra danh mục/thương hiệu trong câu
 * và sửa lỗi gõ ("gundum" → "gundam", "lufy" → "luffy").
 */
class Vocabulary
{
    /** Tên gọi khác của danh mục (theo slug) ngoài tên/slug có sẵn. */
    private const CATEGORY_ALIASES = [
        'gundam' => ['gunpla', 'gundam'],
        'board-game' => ['boardgame', 'tro choi ban', 'board game'],
        'mo-hinh-xe' => ['xe mo hinh', 'mo hinh xe', 'o to', 'oto', 'xe'],
        'anime-figure' => ['anime'],
        'funko-pop' => ['funko'],
        'phu-kien' => ['phu kien', 'dung cu'],
        'lego' => ['lap rap', 'xep hinh'],
    ];

    /** Từ tiếng Việt thường gặp dài ≥ 4 ký tự — không bao giờ "sửa" chúng thành tên sản phẩm. */
    private const COMMON_WORDS = [
        'khong', 'duoc', 'nhieu', 'nhung', 'nguoi', 'trieu', 'nghin', 'tuoi', 'thich', 'thuong', 'hieu', 'danh', 'khuyen',
        'giam', 'tuong', 'giong', 'sanh', 'thoi', 'truoc', 'thang', 'trong', 'ngoai', 'khac', 'cung', 'biet', 'luon', 'chua',
        'xong', 'tien', 'phai', 'thanh', 'toan', 'chuyen', 'khoan', 'giao', 'hang', 'nhanh', 'muon', 'minh', 'shop', 'chao',
        'xinh', 'dep', 'tot', 'nhat', 'thiet', 'thong', 'tin', 'gioi', 'thieu', 'chi', 'tiet', 'nhu', 'nao', 'theo', 'trai',
        'tang', 'mua', 'chon', 'dang', 'hong', 'loai', 'lieu', 'size', 'phan', 'tram', 'cuoi', 'dau', 'tien', 'hai', 'nhan',
        'ship', 'hotline', 'hello', 'thanks', 'order', 'sale', 'review', 'combo', 'quan', 'huyen', 'tinh', 'gian', 'ngay',
        'tuan', 'nam', 'bao', 'lau', 'gium', 'giup', 'dum', 'voi', 'nua', 'them', 'kiem', 'tham', 'khao', 'xuat', 'chinh',
        'sach', 'doi', 'tra', 'hoan', 'loi', 'nhat', 'sinh', 'nhat', 'thich', 'chau', 'chong', 'con', 'trai', 'gai', 'be',
        'nhe', 'nha', 'oke', 'okie', 'thoi', 'tuy', 'sao', 'chu', 'thui', 'luon', 'gioi', 'hinh', 'anh', 'video', 'nhan',
        'vien', 'goi', 'dien', 'thoai', 'zalo', 'facebook', 'tieu', 'chuan', 'chat', 'luong', 'ben', 'manh', 'yeu', 'mong',
        'duoi', 'tren', 'khoang', 'choi', 'dong', 'ngan', 'mien', 'lien', 'tieng', 'hiem', 'qua', 'nhanh', 'thich', 'quen',
        'muon', 'hoac', 'tung', 'mang', 'tuoi', 'nhung', 'thay', 'thuc', 'that', 'giao', 'dung', 'sung', 'xanh', 'hong',
    ];

    /** @var array<string, string>|null */
    private ?array $categories = null;

    /** @var array<string, string>|null */
    private ?array $brands = null;

    /** @var array<string, string>|null từ (bỏ dấu, chữ thường) => cách viết để hiện cho khách */
    private ?array $words = null;

    /**
     * Tên/slug/tên gọi khác của danh mục (bỏ dấu) => slug. "Gundam / Gunpla" tách thành "gundam" và "gunpla".
     *
     * @return array<string, string>
     */
    public function categoryAliases(): array
    {
        if ($this->categories === null) {
            $this->categories = [];
            foreach (Category::query()->get(['name', 'slug']) as $category) {
                $names = [$category->name, str_replace('-', ' ', $category->slug), ...explode('/', $category->name)];
                foreach ([...$names, ...(self::CATEGORY_ALIASES[$category->slug] ?? [])] as $name) {
                    $this->categories[(new ChatMessage($name))->text] = $category->slug;
                }
            }
        }

        return $this->categories;
    }

    /**
     * @return array<string, string> tên thương hiệu (bỏ dấu) => slug
     */
    public function brandAliases(): array
    {
        return $this->brands ??= Brand::query()->get(['name', 'slug'])
            ->mapWithKeys(fn (Brand $brand) => [(new ChatMessage($brand->name))->text => $brand->slug])
            ->all();
    }

    /**
     * Danh mục gốc (trừ phụ kiện) để làm nút "bé thích loại nào?".
     *
     * @return array<string, string> slug => tên
     */
    public function interestCategories(): array
    {
        return Category::query()->whereNull('parent_id')->where('slug', '!=', 'phu-kien')
            ->orderBy('id')->pluck('name', 'slug')->all();
    }

    /**
     * Sửa các từ gõ sai trong câu theo từ vựng của shop. Trả về [từ gõ => từ đúng (để hiện)].
     *
     * Chỉ sửa khi chắc: từ dài ≥ 4, không phải từ tiếng Việt thông dụng, cùng chữ cái đầu,
     * lệch 1 ký tự (2 nếu từ dài ≥ 7) và chỉ có đúng một từ gần nhất.
     *
     * @param  list<string>  $knownWords  từ khoá ý định của bot — không sửa
     * @return array<string, string>
     */
    public function correct(ChatMessage $chat, array $knownWords = []): array
    {
        $dictionary = $this->words();
        $known = array_flip([...self::COMMON_WORDS, ...$knownWords]);
        $corrections = [];

        foreach (array_unique($chat->words()) as $word) {
            if (strlen($word) < 4 || ! ctype_alpha($word) || isset($dictionary[$word]) || isset($known[$word])) {
                continue;
            }

            $limit = strlen($word) >= 7 ? 2 : 1;
            $best = null;
            $bestDistance = PHP_INT_MAX;
            $tie = false;

            foreach ($dictionary as $candidate => $display) {
                if ($candidate[0] !== $word[0] || abs(strlen($candidate) - strlen($word)) > $limit) {
                    continue;
                }
                $distance = levenshtein($word, $candidate);
                if ($distance < $bestDistance) {
                    [$best, $bestDistance, $tie] = [$candidate, $distance, false];
                } elseif ($distance === $bestDistance) {
                    $tie = true;
                }
            }

            if ($best !== null && $bestDistance <= $limit && ! $tie) {
                $chat->replaceWord($word, $best);
                $corrections[$word] = $dictionary[$best];
            }
        }

        return $corrections;
    }

    /**
     * @return array<string, string>
     */
    private function words(): array
    {
        if ($this->words !== null) {
            return $this->words;
        }

        $names = [
            ...Category::query()->pluck('name'),
            ...Brand::query()->pluck('name'),
            ...Product::query()->active()->pluck('name'),
            ...array_merge(...array_values(self::CATEGORY_ALIASES)),
        ];

        $this->words = [];
        foreach ($names as $name) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) as $original) {
                // Bỏ dấu thô, KHÔNG qua teencode: thương hiệu "DC" không được thành "duoc".
                $key = Str::lower(Str::ascii($original, 'vi'));
                if (strlen($key) >= 4 && ctype_alpha($key)) {
                    $this->words[$key] ??= $original;
                }
            }
        }

        return $this->words;
    }
}
