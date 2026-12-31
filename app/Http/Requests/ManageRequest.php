<?php

namespace App\Http\Requests;

use App\Services\AdminCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ManageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-section', (string) $this->route('section'));
    }

    public function rules(): array
    {
        $id = $this->route('id') === 'new' ? null : (int) $this->route('id');
        $section = $this->route('section');
        $slug = ['required', 'alpha_dash:ascii', 'max:140'];
        $name = 'required|string|max:150';
        $active = 'required|boolean';
        $image = 'image|mimes:jpeg,png,webp|max:2048';
        $safeLink = function ($attribute, $value, $fail) {
            if (! AdminCatalog::safeLink($value)) {
                $fail('Dùng đường dẫn nội bộ hoặc URL HTTPS hợp lệ.');
            }
        };

        return match ($section) {
            'categories' => ['name' => $name, 'slug' => [...$slug, Rule::unique('categories')->ignore($id)], 'active' => $active, 'parent_id' => 'nullable|integer|exists:categories,id'],
            'products' => ['name' => $name, 'slug' => [...$slug, Rule::unique('products')->ignore($id)], 'active' => $active, 'featured' => $active, 'variable' => $active, 'description' => 'required|string|max:12000', 'category_id' => 'required|integer|exists:categories,id',
                'variants' => 'required|array|min:1|max:60', 'variants.*.id' => 'nullable|integer|min:1|distinct',
                'variants.*.sku' => 'required|alpha_dash:ascii|max:80|distinct:ignore_case',
                'variants.*.options' => 'nullable|string|max:400', 'variants.*.stock' => 'required|integer|min:0|max:999999', 'variants.*.stock_before' => 'required_with:variants.*.id|nullable|integer|min:0|max:999999',
                'variants.*.price' => 'required|integer|min:1|max:100000000', 'variants.*.original_price' => 'required|integer|gte:variants.*.price|max:100000000', 'variants.*.active' => $active,
                'images' => 'nullable|array|max:6', 'images.*' => $image, 'positions' => 'nullable|array', 'positions.*' => 'nullable|integer|min:0|max:99999', 'delete_images' => 'nullable|array', 'delete_images.*' => 'integer'],
            'vouchers' => ['code' => ['required', 'alpha_dash:ascii', 'max:40', Rule::unique('vouchers')->ignore($id)], 'type' => 'required|in:percent,fixed', 'value' => 'required|integer|min:1|max:100000000', 'minimum' => 'required|integer|min:0|max:100000000', 'limit' => 'nullable|integer|min:1|max:9999999', 'active' => $active, 'public' => $active, 'starts_at' => 'required|date_format:Y-m-d\TH:i', 'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at'],
            'banners','articles','pages' => ['title' => $name, 'slug' => [...$slug, Rule::unique('contents')->where('kind', AdminCatalog::KINDS[$section])->ignore($id)], 'label' => 'nullable|string|max:120', 'body' => 'nullable|string|max:40000', 'image' => ['nullable', 'string', 'max:255', $safeLink], 'link' => ['nullable', 'string', 'max:255', $safeLink], 'active' => $active, 'position' => 'nullable|integer|min:0|max:9999', 'published_at' => 'nullable|date_format:Y-m-d\TH:i', 'cover_upload' => ['nullable', $image]],
            'users' => ['role' => 'required|in:admin,owner,customer', 'active' => $active],
            default => abort(404),
        };
    }
}
