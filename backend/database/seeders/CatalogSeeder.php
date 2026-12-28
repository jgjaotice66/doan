<?php

namespace Database\Seeders;

use App\Enums\StockReason;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\ProductContent;
use Database\Seeders\Concerns\TravelsInTime;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CatalogSeeder extends Seeder
{
    use TravelsInTime;

    /**
     * @var array<string, string> slug => tên thương hiệu
     */
    private const BRANDS = [
        'bandai' => 'Bandai',
        'lego' => 'LEGO',
        'hasbro' => 'Hasbro',
        'mattel' => 'Mattel',
        'good-smile' => 'Good Smile',
        'funko' => 'Funko',
        'tamiya' => 'Tamiya',
        'hot-toys' => 'Hot Toys',
        'kotobukiya' => 'Kotobukiya',
        'tomica' => 'Tomica',
    ];

    /**
     * Danh mục => danh sách [tên, thương hiệu, giá (VND), độ tuổi tối thiểu].
     *
     * @var array<string, array{name: string, products: list<array{0: string, 1: string, 2: int, 3: int}>}>
     */
    private const CATALOG = [
        'figure' => ['name' => 'Figure', 'products' => [
            ['Iron Man Mark LXXXV 1/6', 'hot-toys', 8900000, 14],
            ['Spider-Man No Way Home 1/6', 'hot-toys', 7500000, 14],
            ['Batman The Dark Knight 1/6', 'hot-toys', 8200000, 14],
            ['Marvel Legends Captain America', 'hasbro', 650000, 8],
            ['Marvel Legends Thor Love and Thunder', 'hasbro', 690000, 8],
            ['Star Wars Black Series Darth Vader', 'hasbro', 720000, 8],
            ['Masters of the Universe He-Man', 'mattel', 480000, 6],
            ['DC Multiverse Superman', 'mattel', 520000, 6],
        ]],
        'gundam' => ['name' => 'Gundam / Gunpla', 'products' => [
            ['HG 1/144 RX-78-2 Gundam', 'bandai', 290000, 8],
            ['RG 1/144 Unicorn Gundam', 'bandai', 890000, 14],
            ['MG 1/100 Freedom Gundam 2.0', 'bandai', 1350000, 14],
            ['PG Unleashed 1/60 RX-78-2', 'bandai', 6900000, 14],
            ['HG 1/144 Gundam Aerial', 'bandai', 350000, 8],
            ['MGEX 1/100 Strike Freedom', 'bandai', 4200000, 14],
            ['SD Gundam Cross Silhouette Wing Zero', 'bandai', 250000, 8],
            ['Frame Arms Girl Stylet', 'kotobukiya', 1100000, 14],
        ]],
        'lego' => ['name' => 'LEGO', 'products' => [
            ['LEGO Technic Lamborghini Sián FKP 37', 'lego', 11900000, 18],
            ['LEGO Star Wars Millennium Falcon', 'lego', 4500000, 8],
            ['LEGO Harry Potter Hogwarts Castle', 'lego', 3200000, 8],
            ['LEGO City Trạm cứu hoả', 'lego', 1250000, 6],
            ['LEGO Ideas Tree House', 'lego', 5900000, 18],
            ['LEGO Classic Hộp gạch sáng tạo', 'lego', 690000, 3],
            ['LEGO Duplo Chuyến tàu số', 'lego', 790000, 0],
            ['LEGO Icons Bonsai Tree', 'lego', 1290000, 18],
        ]],
        'mo-hinh-xe' => ['name' => 'Mô hình xe', 'products' => [
            ['Tomica No.1 Nissan GT-R', 'tomica', 120000, 3],
            ['Tomica Premium Honda NSX', 'tomica', 250000, 6],
            ['Tomica Toyota Supra A90', 'tomica', 130000, 3],
            ['Hot Wheels Bộ 5 xe Mainline', 'mattel', 199000, 3],
            ['Hot Wheels Track Builder', 'mattel', 590000, 6],
            ['Tamiya 1/24 Porsche 911 GT3', 'tamiya', 1150000, 14],
            ['Tamiya Mini 4WD Avante Mk.III', 'tamiya', 320000, 8],
        ]],
        'funko-pop' => ['name' => 'Funko Pop', 'products' => [
            ['Funko Pop! Baby Yoda Grogu', 'funko', 390000, 3],
            ['Funko Pop! Iron Man Endgame', 'funko', 350000, 3],
            ['Funko Pop! Pikachu', 'funko', 350000, 3],
            ['Funko Pop! Harry Potter', 'funko', 350000, 3],
            ['Funko Pop! Naruto Uzumaki', 'funko', 370000, 3],
            ['Funko Pop! Stranger Things Eleven', 'funko', 360000, 3],
            ['Funko Pop! Batman 85th', 'funko', 380000, 3],
        ]],
        'anime-figure' => ['name' => 'Anime Figure', 'products' => [
            ['Nendoroid Hatsune Miku', 'good-smile', 1150000, 8],
            ['Nendoroid Gojo Satoru', 'good-smile', 1250000, 8],
            ['Pop Up Parade Frieren', 'good-smile', 950000, 8],
            ['figma Link Tears of the Kingdom', 'good-smile', 2100000, 14],
            ['ARTFX J Monkey D. Luffy', 'kotobukiya', 3200000, 14],
            ['S.H.Figuarts Son Goku Ultra Instinct', 'bandai', 1350000, 8],
            ['Ichiban Kuji Roronoa Zoro', 'bandai', 890000, 8],
            ['Bishoujo Asuka Langley', 'kotobukiya', 2600000, 14],
        ]],
        'board-game' => ['name' => 'Board game', 'products' => [
            ['Monopoly Classic', 'hasbro', 590000, 8],
            ['Cờ tỷ phú Việt Nam', 'hasbro', 390000, 8],
            ['UNO Flip', 'mattel', 120000, 6],
            ['Scrabble Original', 'mattel', 650000, 8],
            ['Jenga Classic', 'hasbro', 350000, 6],
            ['Connect 4', 'hasbro', 290000, 6],
            ['Pictionary Air', 'mattel', 490000, 8],
        ]],
        'phu-kien' => ['name' => 'Phụ kiện', 'products' => [
            ['Tamiya Panel Line Accent Color Đen', 'tamiya', 95000, 14],
            ['Bộ dụng cụ lắp ráp Gunpla', 'bandai', 350000, 14],
            ['Đế trưng bày Action Base 1', 'bandai', 180000, 8],
            ['Hộp trưng bày Funko Pop acrylic', 'funko', 250000, 3],
            ['Tamiya Bút sơn Gundam Marker', 'tamiya', 75000, 14],
            ['Kìm cắt nhựa Tamiya Sharp Pointed', 'tamiya', 420000, 14],
            ['Hộp đèn LED trưng bày LEGO', 'lego', 990000, 8],
        ]],
    ];

    /**
     * Món hướng tới riêng bé trai / bé gái (slug). Không có trong danh sách = hợp cả hai.
     *
     * @var array<string, list<string>>
     */
    public const GENDERS = [
        'boy' => [
            'iron-man-mark-lxxxv-16', 'spider-man-no-way-home-16', 'batman-the-dark-knight-16', 'marvel-legends-captain-america',
            'marvel-legends-thor-love-and-thunder', 'star-wars-black-series-darth-vader', 'masters-of-the-universe-he-man', 'dc-multiverse-superman',
            'hg-1144-rx-78-2-gundam', 'rg-1144-unicorn-gundam', 'mg-1100-freedom-gundam-20', 'pg-unleashed-160-rx-78-2',
            'mgex-1100-strike-freedom', 'sd-gundam-cross-silhouette-wing-zero', 'lego-technic-lamborghini-sian-fkp-37',
            'tomica-no1-nissan-gt-r', 'tomica-premium-honda-nsx', 'tomica-toyota-supra-a90', 'hot-wheels-bo-5-xe-mainline',
            'hot-wheels-track-builder', 'tamiya-124-porsche-911-gt3', 'tamiya-mini-4wd-avante-mkiii',
            'funko-pop-iron-man-endgame', 'funko-pop-batman-85th', 'shfiguarts-son-goku-ultra-instinct',
        ],
        'girl' => [
            'frame-arms-girl-stylet', 'lego-icons-bonsai-tree', 'funko-pop-stranger-things-eleven',
            'nendoroid-hatsune-miku', 'pop-up-parade-frieren', 'bishoujo-asuka-langley',
        ],
    ];

    /**
     * Cân nặng (gram, gồm hộp) và kích thước hộp dài × rộng × cao (cm) theo tên sản phẩm.
     * Số ước lượng để demo phí ship, không phải số của nhà sản xuất. Món rất nhỏ thì bỏ kích thước.
     *
     * @var array<string, array{0: int, 1?: int, 2?: int, 3?: int}>
     */
    public const PACKAGES = [
        'Iron Man Mark LXXXV 1/6' => [3200, 40, 30, 18],
        'Spider-Man No Way Home 1/6' => [1800, 36, 26, 12],
        'Batman The Dark Knight 1/6' => [2200, 38, 28, 14],
        'Marvel Legends Captain America' => [400, 27, 17, 7],
        'Marvel Legends Thor Love and Thunder' => [420, 27, 17, 7],
        'Star Wars Black Series Darth Vader' => [420, 25, 14, 7],
        'Masters of the Universe He-Man' => [350, 27, 19, 6],
        'DC Multiverse Superman' => [400, 27, 20, 7],
        'HG 1/144 RX-78-2 Gundam' => [350, 30, 19, 6],
        'RG 1/144 Unicorn Gundam' => [600, 31, 20, 8],
        'MG 1/100 Freedom Gundam 2.0' => [1000, 39, 31, 9],
        'PG Unleashed 1/60 RX-78-2' => [4200, 58, 42, 16],
        'HG 1/144 Gundam Aerial' => [380, 30, 19, 6],
        'MGEX 1/100 Strike Freedom' => [2000, 48, 31, 12],
        'SD Gundam Cross Silhouette Wing Zero' => [250, 24, 16, 6],
        'Frame Arms Girl Stylet' => [600, 31, 20, 8],
        'LEGO Technic Lamborghini Sián FKP 37' => [5200, 55, 38, 14],
        'LEGO Star Wars Millennium Falcon' => [2400, 58, 38, 9],
        'LEGO Harry Potter Hogwarts Castle' => [2600, 58, 38, 10],
        'LEGO City Trạm cứu hoả' => [1400, 48, 28, 7],
        'LEGO Ideas Tree House' => [4000, 58, 38, 12],
        'LEGO Classic Hộp gạch sáng tạo' => [1500, 37, 18, 18],
        'LEGO Duplo Chuyến tàu số' => [900, 38, 26, 9],
        'LEGO Icons Bonsai Tree' => [1100, 38, 26, 9],
        'Tomica No.1 Nissan GT-R' => [80],
        'Tomica Premium Honda NSX' => [90],
        'Tomica Toyota Supra A90' => [80],
        'Hot Wheels Bộ 5 xe Mainline' => [300, 28, 16, 4],
        'Hot Wheels Track Builder' => [1300, 46, 30, 10],
        'Tamiya 1/24 Porsche 911 GT3' => [600, 38, 24, 8],
        'Tamiya Mini 4WD Avante Mk.III' => [250, 20, 13, 6],
        'Funko Pop! Baby Yoda Grogu' => [250, 16, 12, 9],
        'Funko Pop! Iron Man Endgame' => [250, 16, 12, 9],
        'Funko Pop! Pikachu' => [250, 16, 12, 9],
        'Funko Pop! Harry Potter' => [250, 16, 12, 9],
        'Funko Pop! Naruto Uzumaki' => [250, 16, 12, 9],
        'Funko Pop! Stranger Things Eleven' => [250, 16, 12, 9],
        'Funko Pop! Batman 85th' => [250, 16, 12, 9],
        'Nendoroid Hatsune Miku' => [350, 19, 16, 11],
        'Nendoroid Gojo Satoru' => [350, 19, 16, 11],
        'Pop Up Parade Frieren' => [450, 22, 15, 12],
        'figma Link Tears of the Kingdom' => [400, 22, 17, 8],
        'ARTFX J Monkey D. Luffy' => [1200, 30, 25, 20],
        'S.H.Figuarts Son Goku Ultra Instinct' => [400, 22, 17, 8],
        'Ichiban Kuji Roronoa Zoro' => [700, 26, 18, 14],
        'Bishoujo Asuka Langley' => [900, 30, 20, 18],
        'Monopoly Classic' => [1100, 40, 27, 5],
        'Cờ tỷ phú Việt Nam' => [900, 38, 26, 5],
        'UNO Flip' => [180, 15, 10, 3],
        'Scrabble Original' => [950, 38, 20, 5],
        'Jenga Classic' => [1400, 29, 9, 9],
        'Connect 4' => [800, 27, 27, 6],
        'Pictionary Air' => [450, 27, 20, 6],
        'Tamiya Panel Line Accent Color Đen' => [100],
        'Bộ dụng cụ lắp ráp Gunpla' => [350],
        'Đế trưng bày Action Base 1' => [200, 20, 13, 4],
        'Hộp trưng bày Funko Pop acrylic' => [400, 18, 14, 11],
        'Tamiya Bút sơn Gundam Marker' => [30],
        'Kìm cắt nhựa Tamiya Sharp Pointed' => [150],
        'Hộp đèn LED trưng bày LEGO' => [2500, 50, 35, 15],
    ];

    /**
     * Đoạn mô tả thêm theo danh mục (nối sau câu giới thiệu chung).
     *
     * @var array<string, string>
     */
    private const DESCRIPTIONS = [
        'figure' => 'Tượng được sơn hoàn thiện tỉ mỉ, nhiều khớp cử động và kèm phụ kiện thay thế (bàn tay, vũ khí, hiệu ứng) để tạo dáng trưng bày.',
        'gundam' => 'Bộ kit lắp ráp không cần keo, các chi tiết được tách màu sẵn trên khung nhựa. Phù hợp cả người mới lẫn người chơi muốn sơn, kẻ lằn chìm.',
        'lego' => 'Bộ gạch kèm sách hướng dẫn lắp từng bước, đánh số túi theo giai đoạn. Hoàn thành xong là một mô hình trưng bày đẹp cho bàn làm việc hay kệ sách.',
        'mo-hinh-xe' => 'Thân xe đúc kim loại, bánh xe lăn được, tỉ lệ chuẩn cho dân sưu tầm. Hộp còn nguyên seal, giữ được giá trị lâu dài.',
        'funko-pop' => 'Figure vinyl cao khoảng 9,5 cm, đầu to đặc trưng của dòng Pop!, đóng trong hộp có cửa sổ — để nguyên hộp trưng bày rất đẹp.',
        'anime-figure' => 'Figure nhựa PVC/ABS cao cấp, gương mặt và trang phục được sơn chi tiết, kèm đế trưng bày. Một món không thể thiếu trong tủ của fan anime.',
        'board-game' => 'Luật chơi đơn giản, ván chơi nhanh, phù hợp cho gia đình và nhóm bạn trong những buổi tụ tập cuối tuần.',
        'phu-kien' => 'Dụng cụ chuyên dùng cho mô hình nhựa, giúp hoàn thiện sản phẩm gọn gàng và đẹp hơn.',
    ];

    /** Sản phẩm đầu tiên "nhập kho" cách đây 360 ngày, các sản phẩm sau cách nhau 5 ngày (sản phẩm cuối 60 ngày trước). */
    private const FIRST_PRODUCT_DAYS_AGO = 360;

    private const DAYS_BETWEEN_PRODUCTS = 5;

    public function run(): void
    {
        $start = now()->subDays(self::FIRST_PRODUCT_DAYS_AGO)->setTime(9, 0);

        $brands = $this->at($start, fn () => collect(self::BRANDS)->map(fn (string $name, string $slug) => Brand::factory()->create([
            'name' => $name,
            'slug' => $slug,
        ])));

        $admin = User::where('email', 'admin@toystore.test')->first();
        $index = 0;

        foreach (self::CATALOG as $categorySlug => $categoryData) {
            $category = $this->at($start, fn () => Category::factory()->create([
                'name' => $categoryData['name'],
                'slug' => $categorySlug,
            ]));

            foreach ($categoryData['products'] as [$name, $brandSlug, $price, $minAge]) {
                $index++;
                $createdAt = $start->copy()->addMinutes((int) round($index * self::DAYS_BETWEEN_PRODUCTS * 24 * 60));
                $this->at($createdAt, fn () => $this->createProduct($index, $name, $category, $brands[$brandSlug], $price, $minAge, $admin));
            }
        }
    }

    private function createProduct(int $index, string $name, Category $category, Brand $brand, int $price, int $minAge, ?User $admin): void
    {
        $factory = Product::factory();

        // Phân bổ trạng thái có chủ đích để demo đủ trường hợp.
        // Giá giảm tính từ giá thật (không dùng state onSale vì nó tính trên giá ngẫu nhiên của factory).
        $salePrice = $index % 5 === 0 ? (int) round($price * (0.7 + ($index % 3) * 0.1), -3) : null;
        if ($index % 7 === 0) {
            $factory = $factory->featured();
        }
        if ($index % 9 === 0) {
            $factory = $factory->lowStock();
        }
        if ($index === 30) {
            $factory = $factory->outOfStock();
        }
        if ($index === 45) {
            $factory = $factory->hidden();
        }

        $product = $factory->create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => $name,
            'slug' => Str::slug($name),
            'sku' => sprintf('TS-%04d', $index),
            'description' => $this->description($name, $brand->name, $category, $minAge),
            'price' => $price,
            'sale_price' => $salePrice,
            'min_age' => $minAge,
            'gender' => $this->gender(Str::slug($name)),
            ...self::package($name),
        ]);

        foreach (self::photos($product->slug) ?: ['https://placehold.co/800x800/1a1a2e/e94560?text='.urlencode(Str::limit($name, 18, ''))] as $i => $path) {
            $product->images()->create(['path' => $path, 'sort_order' => $i]);
        }

        if ($product->stock > 0) {
            $product->stockMovements()->create([
                'change' => $product->stock,
                'reason' => StockReason::Import,
                'user_id' => $admin?->id,
                'note' => 'Nhập kho ban đầu',
            ]);
        }
    }

    /**
     * Link ảnh thật của sản phẩm (data/product-images.json), không lưu file ảnh trong dự án.
     *
     * @return list<string> rỗng = chưa có ảnh
     */
    public static function photos(string $slug): array
    {
        static $photos = null;
        $photos ??= json_decode(file_get_contents(__DIR__.'/data/product-images.json'), true, flags: JSON_THROW_ON_ERROR);

        return $photos[$slug] ?? [];
    }

    /**
     * @return array{weight: int, length_cm: ?int, width_cm: ?int, height_cm: ?int}
     */
    public static function package(string $name): array
    {
        [$weight, $length, $width, $height] = self::PACKAGES[$name] + [500, null, null, null];

        return ['weight' => $weight, 'length_cm' => $length, 'width_cm' => $width, 'height_cm' => $height];
    }

    private function gender(string $slug): string
    {
        foreach (self::GENDERS as $gender => $slugs) {
            if (in_array($slug, $slugs, true)) {
                return $gender;
            }
        }

        return 'unisex';
    }

    /**
     * Mô tả HTML như admin soạn bằng trình soạn thảo: đoạn giới thiệu, ảnh minh hoạ (ảnh giữ chỗ placehold.co),
     * bảng thông tin dạng danh sách và cam kết — đủ dài để trang chi tiết hiện nút "Xem thêm".
     */
    private function description(string $name, string $brand, Category $category, int $minAge): string
    {
        $returnDays = config('shop.return_days');
        $image = 'https://placehold.co/1200x600/1a1a2e/f5b83d?text='.urlencode(Str::limit($name, 28, '').' - chi tiet');

        return ProductContent::normalize(
            '<p><strong>'.e($name).'</strong> chính hãng '.e($brand).', hàng mới nguyên hộp.</p>'
            .'<p>'.e(self::DESCRIPTIONS[$category->slug]).'</p>'
            .'<p><img src="'.e($image).'" alt="'.e($name).'"></p>'
            .'<h3>Thông tin sản phẩm</h3>'
            .'<ul>'
            .'<li>Thương hiệu: '.e($brand).'</li>'
            .'<li>Danh mục: '.e($category->name).'</li>'
            .'<li>Độ tuổi phù hợp: '.($minAge > 0 ? "từ {$minAge} tuổi" : 'mọi lứa tuổi').'</li>'
            .'<li>Tình trạng: mới 100%, nguyên seal</li>'
            .'</ul>'
            .'<h3>Cam kết của Toy Store</h3>'
            .'<ul>'
            .'<li>Nhập hàng trực tiếp từ nhà phân phối, cam kết chính hãng.</li>'
            .'<li>Đóng gói chống sốc nhiều lớp, hộp không móp méo.</li>'
            .'<li>Đổi trả trong '.$returnDays.' ngày nếu sản phẩm lỗi do nhà sản xuất.</li>'
            .'</ul>'
        ) ?? '';
    }
}
