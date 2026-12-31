<?php

namespace App\Http\Controllers;

use App\Http\Requests\ManageRequest;
use App\Models\Category;
use App\Models\Content;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Sku;
use App\Models\User;
use App\Models\Voucher;
use App\Services\AdminCatalog;
use App\Services\Checkout;
use App\Services\Finance;
use App\Services\Reconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function dashboard()
    {
        return auth()->user()->can('finance') ? view('admin.dashboard') : to_route('admin.system');
    }

    public function system()
    {
        Gate::authorize('administer');
        $database = false;
        $roleCounts = [];
        $outOfStock = null;
        $pending = null;
        $bankEventTable = false;
        try {
            DB::select('SELECT 1');
            $database = true;
            $roleCounts = User::selectRaw('role, COUNT(*) AS total')->groupBy('role')->pluck('total', 'role');
            $outOfStock = Sku::where('active', true)->where('stock', 0)->count();
            $pending = Order::where('payment_status', 'pending')->count();
            $bankEventTable = Schema::hasTable('bank_events');
        } catch (\Throwable $e) {
            // Do not expose connection details, credentials or raw traces.
            $database = false;
        }
        $sepayMode = config('shop.sepay.mode');
        $lastEvent = $bankEventTable ? DB::table('bank_events')->max('created_at') : null;

        return view('admin.system', compact('database', 'roleCounts', 'outOfStock', 'pending', 'bankEventTable', 'sepayMode', 'lastEvent'));
    }

    public function stats(Request $request)
    {
        $data = $request->validate(['period' => 'nullable|in:today,week,month,year,custom', 'from' => 'required_if:period,custom|nullable|date_format:Y-m-d', 'to' => 'required_if:period,custom|nullable|date_format:Y-m-d|after_or_equal:from']);
        $today = CarbonImmutable::today();
        [$start,$end] = match ($data['period'] ?? 'month') {
            'today' => [$today, $today],'week' => [$today->startOfWeek(), $today->endOfWeek()],
            'year' => [$today->startOfYear(), $today->endOfYear()],
            'custom' => [CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to'])],
            default => [$today->startOfMonth(), $today->endOfMonth()],
        };
        if ($start->diffInDays($end) > 366) {
            $this->invalid('to', 'Khoảng lọc tối đa 367 ngày.');
        }
        $dates = [$start->startOfDay(), $end->endOfDay()];
        $paid = Order::whereBetween('paid_at', $dates)->whereNull('released_at')->whereIn('payment_status', ['paid', 'overpaid'])->where('status', '!=', 'cancelled');
        $orders = Order::whereBetween('created_at', $dates);
        $revenue = (clone $paid)->selectRaw('DATE(paid_at) AS day, SUM(total) AS amount')->groupByRaw('DATE(paid_at)')->pluck('amount', 'day');
        $counts = (clone $orders)->selectRaw('DATE(created_at) AS day, COUNT(*) AS amount')->groupByRaw('DATE(created_at)')->pluck('amount', 'day');
        $labels = [];
        $income = [];
        $volume = [];
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $labels[] = $date->format('d/m');
            $income[] = (int) ($revenue[$date->toDateString()] ?? 0);
            $volume[] = (int) ($counts[$date->toDateString()] ?? 0);
        }
        $statuses = (clone $orders)->selectRaw('status, COUNT(*) AS amount')->groupBy('status')->pluck('amount', 'status');
        $category = Category::withCount('products')->orderBy('name')->get()->pluck('products_count', 'name');

        return response()->json([
            'from' => $start->toDateString(), 'to' => $end->toDateString(), 'labels' => $labels, 'income' => $income, 'volume' => $volume,
            'kpi' => ['revenue' => (int) $paid->sum('total'), 'orders' => $orders->count(), 'products' => Product::count(), 'customers' => User::where('role', 'customer')->count()],
            'statuses' => collect(Order::STATES)->mapWithKeys(fn ($label, $key) => [$label => (int) ($statuses[$key] ?? 0)]),
            'categories' => $category,
        ]);
    }

    public function index(Request $request, string $section)
    {
        Gate::authorize('manage-section', $section);
        $data = $request->validate(['q' => 'nullable|string|max:100', 'state' => 'nullable|in:0,1']);
        $query = AdminCatalog::query($section);
        $meta = AdminCatalog::SECTIONS[$section];
        if ($term = $data['q'] ?? null) {
            $term = '%'.$term.'%';
            $query->where(function ($q) use ($term, $section, $meta) {
                $q->where($meta[2], 'like', $term);
                if ($section === 'products') {
                    $q->orWhereHas('skus', fn ($q) => $q->where('sku', 'like', $term))->orWhereHas('category', fn ($q) => $q->where('name', 'like', $term));
                }
                if ($section === 'users') {
                    $q->orWhere('email', 'like', $term);
                }
            });
        }
        if (isset($data['state'])) {
            $query->where('active', $data['state']);
        }
        if ($section === 'products') {
            $query->with(['category', 'cover:product_images.id,product_images.product_id,product_images.position,product_images.updated_at', 'skus']);
        }
        if ($section === 'categories') {
            $query->with('parent');
        }

        return view('admin.index', ['section' => $section, 'items' => $query->latest('id')->paginate(15)->withQueryString(), 'meta' => $meta]);
    }

    public function edit(string $section, string $id)
    {
        Gate::authorize('manage-section', $section);
        $query = AdminCatalog::query($section);
        abort_if($id === 'new' && $section === 'users', 404);
        $item = $id === 'new' ? null : $query->findOrFail($id);
        if ($section === 'products') {
            $item?->load(['skus', 'images:id,product_id,position,updated_at']);
        }

        return view('admin.edit', ['section' => $section, 'item' => $item, 'meta' => AdminCatalog::SECTIONS[$section], 'categories' => Category::with('parent')->orderBy('name')->get()]);
    }

    public function save(ManageRequest $request, string $section, string $id)
    {
        Gate::authorize('manage-section', $section);
        $data = $request->validated();
        $query = AdminCatalog::query($section);
        $item = $id === 'new' ? null : $query->findOrFail($id);
        abort_if(! $item && $section === 'users', 404);
        try {
            DB::transaction(function () use ($section, $item, $data) {
                match ($section) {
                    'users' => $this->updateUser($item, $data),
                    'products' => $this->saveProduct($item, $data),
                    'categories' => $this->saveCategory($item, $data),
                    'vouchers' => $this->saveVoucher($item, $data),
                    default => $this->saveContent($section, $item, $data),
                };
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->invalid('save', 'Slug, mã hoặc tổ hợp thuộc tính đã tồn tại.');
        }

        return to_route('admin.index', $section)->with('notice', 'Đã lưu thay đổi.');
    }

    public function destroy(string $section, int $id)
    {
        Gate::authorize('manage-section', $section);
        abort_if($section === 'users', 403);
        try {
            AdminCatalog::query($section)->findOrFail($id)->delete();
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000' && $e->getCode() !== '23503') {
                throw $e;
            }

            return back()->withErrors(['delete' => 'Mục đang được sử dụng. Bạn có thể chuyển sang ngừng hiển thị.']);
        }

        return back()->with('notice', 'Đã xóa.');
    }

    private function updateUser(User $item, array $data): void
    {
        // Lock a stable set before checking the last active administrator.
        $users = User::where('role', 'admin')->orWhere('id', $item->id)->orderBy('id')->lockForUpdate()->get();
        $item = $users->firstWhere('id', $item->id);
        abort_if($item->role === 'owner' || $data['role'] === 'owner', 403);
        if ($item->role === 'admin' && $item->active && ($data['role'] !== 'admin' || ! $data['active']) && $users->where('role', 'admin')->where('active', true)->count() === 1) {
            $this->invalid('role', 'Cần giữ ít nhất một quản trị viên đang hoạt động.');
        }
        $item->forceFill($data)->save();
    }

    private function saveCategory(?Category $item, array $data): void
    {
        $categories = Category::orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $data['parent_id'] ??= null;
        if ($parent = $categories->get($data['parent_id'])) {
            if ($parent->parent_id || $parent->id === $item?->id || ($item && $categories->contains('parent_id', $item->id))) {
                $this->invalid('parent_id', 'Danh mục chỉ có hai cấp và không được tạo vòng lặp.');
            }
        }
        if ($item) {
            $item->update($data);
        } else {
            Category::create($data);
        }
    }

    private function saveVoucher(?Voucher $item, array $data): void
    {
        $data['code'] = strtoupper($data['code']);
        if ($data['type'] === 'percent' && $data['value'] > 100) {
            $this->invalid('value', 'Mức giảm phần trăm tối đa là 100.');
        }
        if ($item) {
            $item = Voucher::lockForUpdate()->findOrFail($item->id);
            if (isset($data['limit']) && $data['limit'] < $item->used) {
                $this->invalid('limit', 'Giới hạn nhỏ hơn số lượt đã dùng.');
            }
            $item->update($data);
        } else {
            Voucher::create($data);
        }
    }

    private function saveProduct(?Product $item, array $data): void
    {
        $fields = collect($data)->only(['name', 'slug', 'active', 'featured', 'variable', 'description', 'category_id'])->all();
        $item = $item ? Product::lockForUpdate()->findOrFail($item->id) : Product::create($fields);
        $existing = $item->skus()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $variants = $data['variants'];
        if (! $data['variable'] && count($variants) !== 1) {
            $this->invalid('variants', 'Sản phẩm chỉ có một phiên bản cần đúng một mã hàng.');
        }
        $keys = [];
        $attributeNames = null;
        foreach ($variants as &$row) {
            $row['sku'] = strtoupper($row['sku']);
            $options = [];
            if ($data['variable']) {
                foreach (explode(';', $row['options'] ?? '') as $pair) {
                    [$name,$value] = array_pad(array_map('trim', explode('=', $pair, 2)), 2, '');
                    if (! $name || ! $value || isset($options[$name]) || ctype_digit($name)) {
                        $this->invalid('variants', 'Nhập thuộc tính dạng Màu=Trắng; Kích cỡ=M.');
                    }
                    $options[$name] = $value;
                }
                ksort($options);
                $attributeNames ??= array_keys($options);
                if ($attributeNames !== array_keys($options)) {
                    $this->invalid('variants', 'Các biến thể cần cùng bộ thuộc tính.');
                }
            }
            $row['options'] = $options;
            $row['option_key'] = Sku::key($options);
            if (isset($keys[$row['option_key']])) {
                $this->invalid('variants', 'Tổ hợp biến thể bị trùng.');
            }
            $keys[$row['option_key']] = true;
            if (! empty($row['id']) && ! $existing->has($row['id'])) {
                $this->invalid('variants', 'Biến thể không thuộc sản phẩm.');
            }
            $old = $existing->get($row['id'] ?? null);
            if ($old && ($old->sku !== $row['sku'] || Sku::key($old->options) !== $row['option_key'])
                && DB::table('order_items')->where('sku_id', $old->id)->exists()) {
                $this->invalid('variants', 'Mặt hàng đã xuất hiện trong đơn hàng cần giữ nguyên mã và thuộc tính. Hãy ngừng bán mã hàng cũ và tạo mã mới.');
            }
            $taken = Sku::where('sku', $row['sku'])->first();
            if ($taken && $taken->id !== (int) ($row['id'] ?? 0)) {
                $this->invalid('variants', 'Mã hàng '.$row['sku'].' đã được sử dụng.');
            }
        }
        unset($row);
        foreach ($existing as $sku) {
            if (in_array($sku->id, array_map('intval', array_column($variants, 'id')), true)) {
                $sku->update(['option_key' => hash('sha256', 'edit:'.$sku->id)]);
            } elseif (DB::table('order_items')->where('sku_id', $sku->id)->exists()) {
                $sku->update(['active' => false, 'option_key' => hash('sha256', 'archive:'.$sku->id)]);
            } else {
                $sku->delete();
            }
        }
        foreach ($variants as $row) {
            $id = $row['id'] ?? null;
            $baseline = isset($row['stock_before']) ? (int) $row['stock_before'] : null;
            unset($row['id'], $row['stock_before']);
            if ($id) {
                if ($baseline === (int) $row['stock']) {
                    unset($row['stock']);
                } elseif ($baseline !== (int) $existing[$id]->stock) {
                    $this->invalid('variants', 'Tồn kho đã thay đổi. Hãy tải lại trang để kiểm tra số lượng.');
                }
                $existing[$id]->update($row);
            } else {
                $item->skus()->create($row);
            }
        }
        $item->update($fields);
        $item->images()->whereIn('id', $data['delete_images'] ?? [])->delete();
        foreach ($data['positions'] ?? [] as $id => $position) {
            if ($position !== null) {
                $item->images()->whereKey($id)->update(['position' => $position]);
            }
        }
        $position = 1 + (int) $item->images()->max('position');
        foreach ($data['images'] ?? [] as $image) {
            $item->images()->create(['data' => base64_encode($image->get()), 'mime' => $image->getMimeType(), 'position' => $position++]);
        }
    }

    private function saveContent(string $section, ?Content $item, array $data): void
    {
        if ($image = $data['cover_upload'] ?? null) {
            $folder = public_path('content-media');
            if (! is_dir($folder)) {
                mkdir($folder, 0755, true);
            }
            $name = Str::uuid().'.'.$image->guessExtension();
            $image->move($folder, $name);
            $data['image'] = '/content-media/'.$name;
        }
        unset($data['cover_upload']);
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('Cache.SerializerPath', storage_path('framework/cache'));
        $config->set('HTML.Allowed', 'p,br,strong,em,ul,ol,li,h2,h3,blockquote');
        $data['body'] = (new \HTMLPurifier($config))->purify($data['body'] ?? '');
        $data['position'] ??= 0;
        if ($item) {
            $item->update($data);
        } else {
            Content::create($data + ['kind' => AdminCatalog::KINDS[$section]]);
        }
    }

    public function orders(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:'.implode(',', array_keys(Order::STATES))]);
        $orders = Order::query();
        if ($request->filled('payment')) {
            $orders->where('payment_status', $request->validate(['payment' => 'string|in:'.implode(',', array_keys(Order::PAYMENT))])['payment']);
        }
        if ($term = $data['q'] ?? null) {
            $orders->where(fn ($q) => $q->whereAny(['code', 'name', 'phone', 'email'], 'like', '%'.$term.'%'));
        }
        if ($status = $data['status'] ?? null) {
            $orders->where('status', $status);
        }

        return view('admin.orders', ['orders' => $orders->latest()->paginate(15)->withQueryString()]);
    }

    public function order(Order $order)
    {
        Gate::authorize('update', $order);

        return view('order', ['order' => $order->load(['items', 'payments']), 'admin' => true]);
    }

    public function updateOrder(Request $request, Order $order, Checkout $checkout)
    {
        Gate::authorize('update', $order);
        $action = $request->validate(['action' => 'required|in:cod_paid,pending,processing,shipping,completed,cancelled,cancel_paid'])['action'];
        DB::transaction(function () use ($order, $action, $checkout, $request) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $before = Finance::snapshot($order);
            $apply = function () use ($order, $action, $checkout, $request) {
                if ($action === 'cod_paid') {
                    if ($order->method !== 'cod' || $order->payment_status !== 'pending' || $order->status === 'cancelled') {
                        $this->invalid('action', 'Đơn không đủ điều kiện xác nhận đã thu tiền.');
                    }
                    $order->payments()->create(['event_key' => hash('sha256', 'cod:'.$order->id), 'amount' => $order->total, 'result' => 'paid', 'payload' => [], 'admin_id' => $request->user()->id]);
                    app(Reconciliation::class)->refresh($order);

                    return;
                }
                if ($action === 'cancel_paid') {
                    $reason = $request->validate(['reason' => 'required|string|min:3|max:500'])['reason'];
                    $ledger = app(Reconciliation::class);
                    if (! $order->canCancelPaid() || $ledger->totals($order)['net'] !== (int) $order->paid_amount) {
                        $this->invalid('action', 'Kiểm tra trạng thái đơn và sổ giao dịch trước khi hủy.');
                    }
                    $order->update(['settlement_note' => 'Hủy chờ hoàn tiền · Admin #'.$request->user()->id.' · '.$reason]);
                    $checkout->release($order, 'review');
                    $ledger->refresh($order);

                    return;
                }
                if (! in_array($action, $order->nextStatuses(), true)) {
                    $this->invalid('action', 'Chuyển trạng thái không hợp lệ.');
                }
                if ($action === 'cancelled') {
                    if ($order->settled()) {
                        $this->invalid('action', 'Dùng chức năng hủy đơn đã thu tiền và ghi nhận hoàn tiền sau khi thực hiện.');
                    }
                    $checkout->release($order, $order->payment_status === 'pending' ? 'failed' : $order->payment_status);
                    app(Reconciliation::class)->refresh($order->refresh());

                    return;
                }
                if (! $order->canAdvancePaymentTo($action)) {
                    $this->invalid('action', 'Cần xác nhận thanh toán trước khi thực hiện thao tác này.');
                }
                $order->update(['status' => $action]);
            };
            $apply();
            Finance::log($order, $request->user(), $action, $before, $request->input('reason') && $action === 'cancel_paid' ? $request->reason : 'Chủ shop cập nhật đơn · '.$action);
        }, 3);

        return back()->with('notice', 'Đã cập nhật đơn.');
    }

    /** Xử lý thanh toán thừa/thiếu: ghi nhận thu thêm, miễn phần thiếu nhỏ, hoặc ghi nhận đã hoàn tiền. */
    public function reconcile(Request $request, Order $order, Reconciliation $reconciliation, Checkout $checkout)
    {
        Gate::authorize('update', $order);
        $data = $request->validate([
            'action' => 'required|in:receive,bank_receive,waive,review_vnpay',
            'payment_id' => 'required_if:action,review_vnpay|nullable|integer|min:1',
            'amount' => 'required_if:action,receive,bank_receive|nullable|integer|min:1|max:1000000000',
            'reference' => ['required_if:action,bank_receive', 'nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/D'],
            'note' => 'required_unless:action,bank_receive|nullable|string|min:3|max:500',
        ], [
            'note.required_unless' => 'Nhập ghi chú/mã tham chiếu giao dịch để đối soát.',
            'note.min' => 'Ghi chú quá ngắn.',
            'amount.required_if' => 'Nhập số tiền thực nhận.',
            'reference.required_if' => 'Nhập mã giao dịch trên sao kê ngân hàng.',
            'reference.regex' => 'Mã giao dịch chỉ gồm chữ, số, dấu chấm, gạch dưới, gạch ngang hoặc gạch chéo.',
        ]);
        $message = DB::transaction(function () use ($order, $data, $reconciliation, $checkout, $request) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $admin = $request->user();
            $before = Finance::snapshot($order);
            $apply = function () use ($order, $data, $reconciliation, $checkout, $admin) {
                switch ($data['action']) {
                    case 'review_vnpay':
                        $reconciliation->reviewVnpayAmount($order, (int) $data['payment_id'], $data['note'], $admin);

                        return 'Đã xác nhận giao dịch VNPay sau khi đối chiếu.';
                    case 'bank_receive':
                        $checkout->releaseIfExpired($order);
                        $reconciliation->receiveBank($order, (int) $data['amount'], $data['reference'], $data['note'] ?? null, $admin);

                        return 'Đã ghi nhận khoản chuyển vào tài khoản ngân hàng.';
                    case 'receive':
                        $reconciliation->receive($order, (int) $data['amount'], $data['note'], $admin);

                        return 'Đã ghi nhận khoản thu.';
                    case 'waive':
                        $reconciliation->waive($order, $data['note'], $admin);

                        return 'Đã miễn phần thiếu và xác nhận đã thanh toán.';
                }
            };
            $message = $apply();
            Finance::log($order, $admin, $data['action'], $before, $data['note'] ?? 'Xác minh sao kê');

            return $message;
        }, 3);

        return back()->with('notice', $message);
    }

    public function settings()
    {
        return view('admin.settings', ['values' => Setting::pluck('value', 'key')]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate(['site_name' => 'required|string|max:100', 'hotline' => 'nullable|string|max:30', 'maps' => 'nullable|url:https|max:500', 'zalo' => 'nullable|url:https|max:500', 'gemini_key' => 'nullable|string|max:300', 'remove_key' => 'nullable|boolean']);
        DB::transaction(function () use ($data) {
            foreach (['site_name', 'hotline', 'maps', 'zalo'] as $key) {
                Setting::updateOrCreate(['key' => $key], ['value' => $data[$key] ?? null]);
            }
            if (! empty($data['gemini_key'])) {
                Setting::updateOrCreate(['key' => 'gemini_key'], ['value' => Crypt::encryptString($data['gemini_key'])]);
            } elseif (! empty($data['remove_key'])) {
                Setting::where('key', 'gemini_key')->delete();
            }
        });

        return back()->with('notice', 'Đã lưu cấu hình.');
    }

    private function invalid(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
