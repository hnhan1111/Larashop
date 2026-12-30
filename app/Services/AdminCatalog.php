<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Content;
use App\Models\Product;
use App\Models\User;
use App\Models\Voucher;

class AdminCatalog
{
    public const SECTIONS = [
        'categories' => ['Danh mục', Category::class, 'name', 'layer-group'],
        'products' => ['Sản phẩm', Product::class, 'name', 'shirt'],
        'vouchers' => ['Mã giảm giá', Voucher::class, 'code', 'ticket'],
        'banners' => ['Banner', Content::class, 'title', 'images'],
        'articles' => ['Bài viết', Content::class, 'title', 'newspaper'],
        'pages' => ['Trang tĩnh', Content::class, 'title', 'file-lines'],
        'users' => ['Tài khoản', User::class, 'name', 'users'],
    ];

    public const KINDS = ['banners' => 'banner', 'articles' => 'article', 'pages' => 'page'];

    public static function query(string $section)
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);
        $model = self::SECTIONS[$section][1];
        $query = $model::query();
        if (isset(self::KINDS[$section])) {
            $query->where('kind', self::KINDS[$section]);
        }

        return $query;
    }

    public static function safeLink(?string $value): bool
    {
        return ! $value || preg_match('~^/(?!/)[^\\\\\s]*$~D', $value) || (filter_var($value, FILTER_VALIDATE_URL) && parse_url($value, PHP_URL_SCHEME) === 'https');
    }
}
