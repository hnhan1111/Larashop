<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Content;
use App\Models\Product;
use App\Models\Sku;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MenswearCatalogSeeder extends Seeder
{
    public function run(bool $confirmedProduction = false): void
    {
        if (!app()->environment('local','testing') && !$confirmedProduction) {
            throw new \RuntimeException('Use shop:install-menswear-catalog --confirm after backup.');
        }
        DB::transaction(function () {
            $men = Category::firstOrCreate(['slug' => 'nam'], ['name' => 'Thời trang nam']);
            $accessories = Category::firstOrCreate(['slug' => 'phu-kien'], ['name' => 'Phụ kiện']);
            foreach (['ao-khoac' => 'Áo khoác', 'polo' => 'Áo polo', 'so-mi' => 'Áo sơ mi', 'quan-tay' => 'Quần tây', 'jeans' => 'Quần jeans', 'ao-thun-nam' => 'Áo thun nam'] as $slug => $name) {
                Category::firstOrCreate(['slug' => $slug], ['name' => $name, 'parent_id' => $men->id]);
            }
            Category::firstOrCreate(['slug' => 'kinh'], ['name' => 'Kính', 'parent_id' => $accessories->id]);
            $catalog = [
                ['rider', 'Áo khoác Rider', 'ao-khoac', 'Đen', 799000, 899000, ['M','L','XL'], 'Dáng blouson gọn, cổ bẻ, khóa kéo trước. Ảnh minh họa phong cách da.'],
                ['riviera', 'Áo polo Riviera', 'polo', 'Kem', 329000, 399000, ['S','M','L','XL'], 'Dệt gân, cổ V viền tương phản, dễ phối cùng quần âu.'],
                ['western', 'Sơ mi denim Western', 'so-mi', 'Indigo', 459000, 529000, ['M','L','XL'], 'Dáng thẳng, hai túi ngực, cúc cài phía trước.'],
                ['havana', 'Áo khoác Havana', 'ao-khoac', 'Nâu', 729000, 829000, ['M','L','XL'], 'Áo khoác phong cách Harrington, tông nâu trầm.'],
                ['pleat', 'Quần tây Pleat', 'quan-tay', 'Than chì', 449000, 519000, ['28','30','32','34'], 'Dáng ống thẳng, ly trước, phù hợp phối đồ công sở.'],
                ['noir', 'Kính Noir', 'kinh', 'Đen', 239000, 279000, ['Một cỡ'], 'Kính dáng chữ nhật cổ điển. Ảnh minh họa, không xác nhận thông số chống UV.'],
                ['base', 'Áo thun Base', 'ao-thun-nam', 'Trắng ngà', 199000, 249000, ['S','M','L','XL'], 'Cổ tròn, phom rộng nhẹ và màu trung tính.'],
                ['straight', 'Quần jeans Straight', 'jeans', 'Xanh denim', 489000, 549000, ['28','30','32','34'], 'Jeans ống thẳng, kiểu 5 túi, phối hằng ngày.'],
            ];
            foreach ($catalog as [$photo, $name, $category, $color, $price, $original, $sizes, $description]) {
                $slug = 'ls-'.$photo;
                $product = Product::firstOrCreate(['slug' => $slug], [
                    'name' => $name, 'category_id' => Category::where('slug', $category)->value('id'),
                    'description' => $description."\nẢnh và số lượng là dữ liệu minh họa cho website đồ án.",
                    'active' => true, 'featured' => true, 'variable' => count($sizes) > 1,
                ]);
                if (!$product->wasRecentlyCreated) { continue; }
                foreach ($sizes as $index => $size) {
                    $options = ['Màu' => $color, 'Kích cỡ' => $size];
                    $product->skus()->firstOrCreate(['sku' => 'LS-'.strtoupper($photo).'-'.($index+1)], [
                        'options' => $options, 'option_key' => Sku::key($options), 'price' => $price,
                        'original_price' => $original, 'stock' => ($photo === 'havana' || ($photo === 'rider' && $size === 'XL')) ? 0 : 8+$index*3, 'active' => true,
                    ]);
                }
                foreach ([$photo, $photo.'-look'] as $position => $file) {
                    $path = public_path('menswear/'.$file.'.webp');
                    if (is_file($path)) {
                        $product->images()->firstOrCreate(['position' => $position], [
                            'mime' => 'image/webp', 'data' => base64_encode(file_get_contents($path)),
                        ]);
                    }
                }
            }

            foreach ([
                ['ls-open-road','OPEN ROAD','open-road','01 / BỘ SƯU TẬP THU ĐÔNG','/san-pham?category=ao-khoac',0],
                ['ls-slow-days','SLOW DAYS','slow-days','02 / PHONG CÁCH HẰNG NGÀY','/san-pham?category=polo',1],
                ['ls-after-hours','AFTER HOURS','after-hours','03 / DENIM & CITY','/san-pham?category=so-mi',2],
            ] as [$slug,$title,$asset,$label,$link,$position]) {
                Content::firstOrCreate(['kind'=>'banner','slug'=>$slug], [
                    'title'=>$title,'image'=>'/menswear/'.$asset.'.webp','label'=>$label,'link'=>$link,
                    'position'=>$position,'body'=>'','active'=>true,'published_at'=>now(),
                ]);
            }
            foreach ([
                ['he-thanh-thoi','Mùa hè mặc theo cách bạn','/fashion/campaign.webp'],
                ['oxford','Oxford cho ngày đi làm','/fashion/oxford.webp'],
                ['phu-kien','Phụ kiện cho mọi hành trình','/fashion/bag.webp'],
            ] as [$oldSlug,$oldTitle,$oldImage]) {
                Content::where('kind','banner')->where('slug',$oldSlug)->where('title',$oldTitle)
                    ->where('image',$oldImage)->where('active',true)->update(['active'=>false]);
            }
        }, 3);
    }
}
