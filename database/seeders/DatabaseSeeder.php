<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Content;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Sku;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }
        foreach (['admin', 'customer'] as $role) {
            $user = User::firstOrCreate(['email' => $role.'@larashop.test'], [
                'name' => $role === 'admin' ? 'Quản trị LARASHOP' : 'Nguyễn Hoàng An', 'password' => bin2hex(random_bytes(24)), 'phone' => '0901234567', 'address' => 'Hải Phòng',
            ]);
            if ($user->wasRecentlyCreated) {
                $user->forceFill(['role' => $role])->save();
            }
        }
        foreach (['site_name' => 'LARASHOP', 'hotline' => '090 123 4567', 'maps' => 'https://www.google.com/maps/search/?api=1&query=Hai+Phong', 'zalo' => null] as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
        $sections = ['nam' => ['Thời trang nam', ['so-mi' => 'Áo sơ mi', 'jeans' => 'Quần jeans']], 'nu' => ['Thời trang nữ', ['dam' => 'Váy & đầm']], 'unisex' => ['Unisex', ['ao-thun' => 'Áo thun']], 'phu-kien' => ['Phụ kiện', ['balo' => 'Balo & túi']]];
        foreach ($sections as $slug => [$label,$children]) {
            $parent = Category::firstOrCreate(['slug' => $slug], ['name' => $label]);
            foreach ($children as $key => $name) {
                Category::firstOrCreate(['slug' => $key], ['name' => $name, 'parent_id' => $parent->id]);
            }
        }
        $catalog = [
            ['oxford-trang', 'Áo sơ mi Oxford trắng', 'so-mi', 'oxford', 'OX', [['Trắng', 'M', 329000, 399000, 24], ['Trắng', 'L', 349000, 419000, 12], ['Xanh nhạt', 'L', 369000, 439000, 0]]],
            ['tee-cotton-than', 'Áo thun cotton than chì', 'ao-thun', 'tee', 'TEE', [['Than chì', 'S', 189000, 239000, 14], ['Than chì', 'M', 199000, 249000, 22], ['Than chì', 'L', 209000, 259000, 0]]],
            ['jeans-indigo', 'Quần jeans Indigo dáng thẳng', 'jeans', 'denim', 'JEAN', [['Indigo', '28', 439000, 499000, 20], ['Indigo', '30', 449000, 509000, 9], ['Indigo', '32', 459000, 519000, 8]]],
            ['dam-xanh', 'Đầm xanh dáng dài', 'dam', 'dress', 'DRESS', [['Xanh nhạt', 'S', 489000, 569000, 8], ['Xanh nhạt', 'M', 519000, 599000, 11]]],
            ['balo-cognac', 'Balo da màu Cognac', 'balo', 'bag', 'BAG', [[null, null, 599000, 689000, 17]]],
        ];
        foreach ($catalog as [$slug,$name,$category,$photo,$prefix,$rows]) {
            $categoryId = Category::where('slug', $category)->value('id');
            $product = Product::firstOrCreate(['slug' => $slug], ['name' => $name, 'category_id' => $categoryId, 'description' => $name." với thiết kế dễ phối.\nGợi ý: phối cùng các sản phẩm trong bộ sưu tập hằng ngày.", 'active' => true, 'featured' => true, 'variable' => count($rows) > 1]);
            foreach ($rows as $index => [$color,$size,$price,$original,$stock]) {
                $options = $color ? ['Màu' => $color, 'Kích cỡ' => $size] : [];
                $product->skus()->firstOrCreate(['sku' => $prefix.'-'.($index + 1)], ['options' => $options, 'option_key' => Sku::key($options), 'price' => $price, 'original_price' => $original, 'stock' => $stock, 'active' => true]);
            }
            $product->images()->firstOrCreate(['position' => 0], ['mime' => 'image/webp', 'data' => base64_encode(file_get_contents(public_path("fashion/{$photo}.webp")))]);
            if (in_array($photo, ['oxford', 'tee', 'denim'], true)) {
                $product->images()->firstOrCreate(['position' => 1], ['mime' => 'image/webp', 'data' => base64_encode(file_get_contents(public_path("fashion/{$photo}-detail.webp")))]);
            }
        }
        foreach ([['KM10', 'percent', 10, 100000, 100], ['GIAM50K', 'fixed', 50000, 400000, 50], ['PHUKIEN30', 'fixed', 30000, 200000, null]] as [$code,$type,$value,$minimum,$limit]) {
            Voucher::firstOrCreate(compact('code'), compact('type', 'value', 'minimum', 'limit') + ['starts_at' => now()->subDay(), 'ends_at' => now()->addMonths(3), 'active' => true, 'public' => true]);
        }
        foreach ([
            ['banner', 'he-thanh-thoi', 'Mùa hè mặc theo cách bạn', 'campaign', 'Bộ sưu tập mùa hè', '/san-pham', 0, ''],
            ['banner', 'oxford', 'Oxford cho ngày đi làm', 'oxford', 'Từ 329.000 ₫', '/san-pham?category=so-mi', 1, ''],
            ['banner', 'phu-kien', 'Phụ kiện cho mọi hành trình', 'bag', 'Bộ sưu tập phụ kiện', '/san-pham?category=phu-kien', 2, ''],
            ['article', 'phoi-do-cong-so', 'Phối Oxford cho một tuần đi làm', 'oxford', null, null, 0, '<p>Một chiếc sơ mi trắng có thể mặc cùng jeans Indigo cuối tuần hoặc với quần âu khi đi làm.</p><h2>Chọn phom trước khi chọn màu</h2><p>Vai áo vừa vặn và tay áo kết thúc ở cổ tay giúp bộ đồ gọn gàng hơn.</p>'],
            ['article', 'bao-quan-da', 'Cách chăm sóc balo da hằng ngày', 'bag', null, null, 0, '<p>Lau nhẹ bằng khăn mềm và để khô nơi thoáng mát khi gặp mưa. Cất balo trong túi vải để tránh trầy xước.</p>'],
            ['article', 'phoi-denim', 'Denim Indigo và những cách phối dễ mặc', 'denim', null, null, 0, '<p>Jeans dáng thẳng phối cùng áo thun cotton đơn sắc tạo một bộ đồ thoải mái. Thêm sơ mi khoác ngoài khi trời mát.</p>'],
            ['page', 'gioi-thieu', 'Giới thiệu LARASHOP', null, null, null, 0, '<p>LARASHOP tuyển chọn thời trang và phụ kiện dễ phối cho nhiều dịp.</p>'],
            ['page', 'lien-he', 'Liên hệ', null, null, null, 0, '<p>Liên hệ cửa hàng để được tư vấn kích cỡ, sản phẩm hoặc tình trạng đơn hàng.</p>'],
            ['page', 'dieu-khoan-dich-vu', 'Điều khoản dịch vụ', null, null, null, 0, '<p>Giá, phí giao hàng và ưu đãi áp dụng được hiển thị khi xác nhận đơn. Vui lòng kiểm tra thông tin giao hàng trước khi thanh toán.</p>'],
        ] as [$kind,$slug,$title,$photo,$label,$link,$position,$body]) {
            Content::firstOrCreate(compact('kind', 'slug'), compact('title', 'label', 'link', 'position', 'body') + ['image' => $photo ? '/fashion/'.$photo.'.webp' : null, 'active' => true, 'published_at' => now()]);
        }
        $buyer = User::where('email', 'customer@larashop.test')->firstOrFail();
        $sku = Sku::where('sku', 'OX-1')->firstOrFail();
        foreach (['completed', 'processing', 'pending'] as $index => $status) {
            $date = now()->subDays($index * 2);
            $order = Order::firstOrCreate(['code' => 'LSDEMO'.($index + 1)], [
                'user_id' => $buyer->id, 'intent' => 'demo-'.$index, 'method' => 'cod', 'status' => $status, 'payment_status' => $index < 2 ? 'paid' : 'pending',
                'paid_at' => $index < 2 ? $date : null, 'paid_amount' => $index < 2 ? $sku->price + 30000 : 0, 'name' => $buyer->name, 'email' => $buyer->email, 'phone' => $buyer->phone, 'address' => $buyer->address,
                'subtotal' => $sku->price, 'discount' => 0, 'shipping' => 30000, 'total' => $sku->price + 30000, 'created_at' => $date,
            ]);
            if ($order->wasRecentlyCreated) {
                $order->items()->create(['sku_id' => $sku->id, 'name' => $sku->product->name, 'sku' => $sku->sku, 'options' => $sku->options, 'price' => $sku->price, 'original_price' => $sku->original_price, 'quantity' => 1, 'discount' => 0]);
                $sku->decrement('stock');
            }
        }
    }
}
