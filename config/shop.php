<?php

return [
    'shipping' => (int) env('SHOP_SHIPPING', 30000),
    'free_shipping' => (int) env('SHOP_FREE_SHIPPING', 500000),
    // Mức tối đa admin được miễn khi khách chuyển thiếu (VND).
    'max_waive' => (int) env('SHOP_MAX_WAIVE', 50000),
    'gemini_key' => env('GEMINI_API_KEY'),
    // gemini-2.5-flash đã bị Google ngừng cấp cho key mới. Flash-Lite 3.5 hỗ trợ thinkingLevel "minimal" (nhanh, rẻ).
    // Nếu đổi sang gemini-3.8-flash thì đặt GEMINI_THINKING_LEVEL=low (3.8 không hỗ trợ "minimal").
    'gemini_model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    'gemini_thinking' => env('GEMINI_THINKING_LEVEL', 'minimal'),
    'vnpay' => [
        'terminal' => env('VNPAY_TMN_CODE'), 'secret' => env('VNPAY_HASH_SECRET'),
        'url' => env('VNPAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'),
        'return_url' => env('VNPAY_RETURN_URL'),
    ],
    'sepay' => [
        'mode' => env('SEPAY_MODE', 'disabled'),
        'secret' => env('SEPAY_WEBHOOK_SECRET'),
        'gateway' => env('SEPAY_GATEWAY'),
        'verified' => env('SEPAY_ACCOUNT_VERIFIED', false),
    ],
    'bank_transfer' => [
        'bank' => env('SHOP_BANK_NAME'),
        'account' => env('SHOP_BANK_ACCOUNT'),
        'holder' => env('SHOP_BANK_HOLDER'),
    ],
];
