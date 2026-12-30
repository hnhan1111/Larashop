<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sku;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Cart
{
    public function __construct(private Request $request) {}

    public function state(): array
    {
        return $this->request->user()?->fresh()?->cart ?? ($this->request->user() ? [] : $this->request->session()->get('cart', []));
    }

    public function edit(callable $edit): mixed
    {
        if ($user = $this->request->user()) {
            return DB::transaction(function () use ($user, $edit) {
                $locked = User::lockForUpdate()->findOrFail($user->id);
                [$cart,$result] = $edit($locked->cart ?? []);
                $locked->forceFill(['cart' => $cart])->save();

                return $result;
            }, 3);
        }
        [$cart,$result] = $edit($this->state());
        $this->request->session()->put('cart', $cart);

        return $result;
    }

    public function merge(): void
    {
        $guest = $this->request->session()->get('cart', []);
        if (! $guest) {
            return;
        }
        $clipped = $this->edit(function ($cart) use ($guest) {
            $clipped = false;
            foreach ($guest['items'] ?? [] as $id => $quantity) {
                $sku = Sku::where('active', true)->whereHas('product', fn ($p) => $p->visible())->find($id);
                $requested = ($cart['items'][$id] ?? 0) + $quantity;
                $available = min($sku?->stock ?? 0, 99);
                $clipped = $clipped || $requested > $available;
                if ($available) {
                    $cart['items'][$id] = min($requested, $available);
                }
            }
            $cart['voucher'] ??= $guest['voucher'] ?? null;

            return [$cart, $clipped];
        });
        $this->request->session()->forget('cart');
        if ($clipped) {
            $this->request->session()->flash('notice', 'Một số sản phẩm đã được điều chỉnh theo tồn kho.');
        }
    }

    public function set(int $id, int $quantity, bool $add): void
    {
        $this->edit(function ($cart) use ($id, $quantity, $add) {
            $quantity += $add ? ($cart['items'][$id] ?? 0) : 0;
            if (! $quantity) {
                unset($cart['items'][$id]);

                return [$cart, null];
            }
            $sku = Sku::where('active', true)->whereHas('product', fn ($p) => $p->visible())->find($id);
            if (! $sku || $quantity > min($sku->stock, 99)) {
                throw ValidationException::withMessages(['quantity' => 'Số lượng vượt tồn kho hoặc sản phẩm đã ngừng bán.']);
            }
            $cart['items'][$id] = $quantity;

            return [$cart, null];
        });
    }

    public function quote(array $cart, bool $lock = false): array
    {
        $items = $cart['items'] ?? [];
        $query = Sku::whereKey(array_keys($items))->orderBy('id');
        if ($lock) {
            $skus = $query->lockForUpdate()->get();
            $products = Product::whereKey($skus->pluck('product_id')->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $categories = Category::whereKey($products->pluck('category_id')->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $parents = Category::whereKey($categories->pluck('parent_id')->filter()->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $availableIds = $skus->filter(function (Sku $sku) use ($products, $categories, $parents) {
                $product = $products->get($sku->product_id);
                $sku->setRelation('product', $product);
                $category = $categories->get($product->category_id);

                return $sku->active && $product->active && $category->active
                    && (! $category->parent_id || $parents->get($category->parent_id)?->active);
            })->modelKeys();
        } else {
            $skus = $query->with(['product.category', 'product.cover:product_images.id,product_images.product_id,product_images.position,product_images.updated_at'])->get();
            $availableIds = Sku::whereKey(array_keys($items))->where('active', true)->whereHas('product', fn ($q) => $q->visible())->pluck('id')->all();
        }
        $availableIds = array_fill_keys($availableIds, true);
        $lines = [];
        $subtotal = 0;
        foreach ($skus as $sku) {
            $quantity = $items[$sku->id];
            $available = isset($availableIds[$sku->id]) && $sku->stock >= $quantity;
            $amount = $sku->price * $quantity;
            $subtotal += $amount;
            $lines[] = compact('sku', 'quantity', 'available', 'amount');
        }
        $voucher = null;
        if (! empty($cart['voucher'])) {
            $query = Voucher::current()->where('code', $cart['voucher'])->where('minimum', '<=', $subtotal);
            $voucher = ($lock ? $query->lockForUpdate() : $query)->first();
        }
        $discount = $voucher?->savings($subtotal) ?? 0;
        $shipping = $subtotal && $subtotal < config('shop.free_shipping') ? config('shop.shipping') : 0;

        return compact('lines', 'subtotal', 'voucher', 'discount', 'shipping') + [
            'total' => $subtotal - $discount + $shipping,
            'valid' => count($items) === count($lines) && $lines && ! in_array(false, array_column($lines, 'available'), true),
            'failedVoucher' => ! empty($cart['voucher']) && ! $voucher,
            'missing' => array_values(array_diff(array_keys($items), $skus->modelKeys())),
        ];
    }

    public function voucher(?string $code): void
    {
        $this->edit(function ($cart) use ($code) {
            $cart['voucher'] = $code ? strtoupper($code) : null;
            if ($code && ! $this->quote($cart)['voucher']) {
                throw ValidationException::withMessages(['code' => 'Mã không hợp lệ, đã hết hoặc đơn chưa đạt mức tối thiểu.']);
            }

            return [$cart, null];
        });
    }
}
