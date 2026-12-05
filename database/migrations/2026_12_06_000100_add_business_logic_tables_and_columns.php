<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('delivery_status', 30)->nullable()->after('status');
            $table->timestamp('courier_assigned_at')->nullable()->after('ready_at');
            $table->timestamp('courier_accepted_at')->nullable()->after('courier_assigned_at');
            $table->timestamp('arrived_at_store_at')->nullable()->after('courier_accepted_at');
            $table->timestamp('departed_to_customer_at')->nullable()->after('picked_up_at');
            $table->timestamp('arrived_at_customer_at')->nullable()->after('departed_to_customer_at');
            $table->timestamp('cancelled_at')->nullable()->after('delivered_at');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason')->nullable()->after('rejection_reason');
        });

        Schema::create('order_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_role', 30)->nullable();
            $table->string('action', 60);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->foreignId('courier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('portal_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('stores')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnDelete();
            $table->string('audience', 20); // customer, partner, courier, ops
            $table->string('type', 50);
            $table->string('title', 150);
            $table->text('body');
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_read']);
            $table->index(['store_id', 'is_read']);
            $table->index(['audience', 'is_read']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_notifications');
        Schema::dropIfExists('order_histories');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['cancelled_by']);
            $table->dropColumn([
                'delivery_status',
                'courier_assigned_at',
                'courier_accepted_at',
                'arrived_at_store_at',
                'departed_to_customer_at',
                'arrived_at_customer_at',
                'cancelled_at',
                'cancelled_by',
                'cancellation_reason',
            ]);
        });
    }
};
