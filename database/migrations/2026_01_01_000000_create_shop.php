<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('customer')->index();
            $t->boolean('active')->default(true);
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->json('cart')->nullable();
        });
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $t->string('name');
            $t->string('slug')->unique();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained()->restrictOnDelete();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('description');
            $t->boolean('active')->default(true);
            $t->boolean('featured')->default(false);
            $t->boolean('variable')->default(false);
            $t->timestamps();
        });
        Schema::create('skus', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('sku')->unique();
            $t->json('options');
            $t->string('option_key', 64);
            $t->unique(['product_id', 'option_key']);
            $t->unsignedInteger('price');
            $t->unsignedInteger('original_price');
            $t->unsignedInteger('stock');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('product_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('mime');
            $t->longText('data');
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('type');
            $t->unsignedInteger('value');
            $t->unsignedInteger('minimum');
            $t->unsignedInteger('limit')->nullable();
            $t->unsignedInteger('used')->default(0);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->boolean('active');
            $t->boolean('public');
            $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('intent', 64);
            $t->unique(['user_id', 'intent']);
            $t->foreignId('voucher_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('voucher_code')->nullable();
            foreach (['name', 'email', 'phone', 'address', 'method', 'status', 'payment_status'] as $column) {
                $t->string($column);
            }
            $t->text('note')->nullable();
            foreach (['subtotal', 'discount', 'shipping', 'total'] as $column) {
                $t->unsignedBigInteger($column);
            }
            foreach (['expires_at', 'paid_at', 'released_at'] as $column) {
                $t->dateTime($column)->nullable()->index();
            }
            $t->index(['method', 'status', 'payment_status']);
            $t->timestamps();
        });
        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->foreignId('sku_id')->constrained('skus')->restrictOnDelete();
            $t->string('name');
            $t->string('sku');
            $t->json('options');
            $t->unsignedInteger('price');
            $t->unsignedInteger('original_price');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('discount');
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->string('event_key', 64)->unique();
            $t->string('transaction_no')->nullable()->unique();
            $t->string('result');
            $t->unsignedBigInteger('amount');
            $t->json('payload');
            $t->timestamps();
        });
        Schema::create('contents', function (Blueprint $t) {
            $t->id();
            $t->string('kind');
            $t->string('slug');
            $t->unique(['kind', 'slug']);
            $t->string('title');
            $t->string('label')->nullable();
            $t->text('body')->nullable();
            $t->string('image')->nullable();
            $t->string('link')->nullable();
            $t->integer('position')->default(0);
            $t->boolean('active')->default(false);
            $t->dateTime('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['settings', 'contents', 'payments', 'order_items', 'orders', 'vouchers', 'product_images', 'skus', 'products', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'active', 'phone', 'address', 'cart']));
    }
};
