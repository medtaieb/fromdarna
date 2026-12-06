<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('opening_time', 5)->default('09:00')->after('is_open');
            $table->string('closing_time', 5)->default('23:30')->after('opening_time');
            $table->decimal('rating_avg', 3, 2)->default(5.00)->after('closing_time');
            $table->unsignedInteger('reviews_count')->default(0)->after('rating_avg');
            $table->boolean('allows_takeaway')->default(true)->after('reviews_count');
            $table->boolean('allows_scheduled')->default(true)->after('allows_takeaway');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->bigInteger('promo_price_millimes')->unsigned()->nullable()->after('price_millimes');
            $table->timestamp('promo_starts_at')->nullable()->after('promo_price_millimes');
            $table->timestamp('promo_ends_at')->nullable()->after('promo_starts_at');
        });

        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('store_id')->nullable()->constrained('stores')->cascadeOnDelete();
            $table->string('type', 20)->default('percent'); // percent | fixed | free_delivery
            $table->unsignedInteger('value')->default(10); // % or millimes
            $table->bigInteger('min_order_millimes')->unsigned()->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('first_order_only')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('fulfillment_type', 20)->default('immediate')->after('status'); // immediate | scheduled | takeaway
            $table->timestamp('scheduled_for')->nullable()->after('fulfillment_type');
            $table->foreignId('promo_code_id')->nullable()->after('delivery_fee_millimes')->constrained('promo_codes')->nullOnDelete();
            $table->string('promo_code', 40)->nullable()->after('promo_code_id');
            $table->bigInteger('discount_millimes')->unsigned()->default(0)->after('promo_code');
            $table->decimal('distance_km', 6, 2)->nullable()->after('delivery_lng');
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('courier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('store_rating');
            $table->unsignedTinyInteger('courier_rating')->nullable();
            $table->text('comment')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'user_id']);
        });

        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('stores')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'store_id']);
            $table->index(['user_id', 'product_id']);
        });

        Schema::create('customer_complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 40); // not_delivered | delayed | missing_item | wrong_item | payment_issue | courier_issue | other
            $table->text('description');
            $table->string('photo_path')->nullable();
            $table->string('status', 20)->default('open'); // open | in_review | resolved | refunded
            $table->text('admin_response')->nullable();
            $table->bigInteger('refund_millimes')->unsigned()->default(0);
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_complaints');
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('reviews');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['promo_code_id']);
            $table->dropColumn([
                'fulfillment_type',
                'scheduled_for',
                'promo_code_id',
                'promo_code',
                'discount_millimes',
                'distance_km',
            ]);
        });

        Schema::dropIfExists('promo_codes');

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['promo_price_millimes', 'promo_starts_at', 'promo_ends_at']);
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn([
                'opening_time',
                'closing_time',
                'rating_avg',
                'reviews_count',
                'allows_takeaway',
                'allows_scheduled',
            ]);
        });
    }
};
