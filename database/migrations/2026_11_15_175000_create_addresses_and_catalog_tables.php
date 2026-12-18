<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'language')) {
                $table->string('language', 10)->default('fr')->after('status');
            }
            if (!Schema::hasColumn('users', 'notify_orders')) {
                $table->boolean('notify_orders')->default(true)->after('language');
            }
            if (!Schema::hasColumn('users', 'notify_marketing')) {
                $table->boolean('notify_marketing')->default(false)->after('notify_orders');
            }
        });

        if (!Schema::hasTable('addresses')) {
            Schema::create('addresses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('label', 50)->default('Maison');
                $table->string('city', 100)->default('Grombalia');
                $table->string('street_address', 255)->nullable();
                $table->string('landmark', 255);
                $table->string('building', 100)->nullable();
                $table->string('floor', 50)->nullable();
                $table->string('door', 50)->nullable();
                $table->decimal('latitude', 10, 7)->nullable()->default(36.6191000);
                $table->decimal('longitude', 10, 7)->nullable()->default(10.5012000);
                $table->string('contact_phone', 20)->nullable();
                $table->boolean('is_default')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('zones')) {
            Schema::create('zones', function (Blueprint $table) {
                $table->id();
                $table->string('name', 50);
                $table->string('slug', 50)->unique();
                $table->string('ar_name', 50)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->bigInteger('delivery_fee_millimes')->unsigned()->default(3000);
                $table->unsignedInteger('estimated_delivery_minutes')->default(35);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('stores')) {
            Schema::create('stores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('zone_id')->constrained('zones')->restrictOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('kind');
                $table->string('emoji', 10)->default('🍲');
                $table->string('c1', 10)->default('#98551C');
                $table->string('c2', 10)->default('#B08861');
                $table->string('address')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->unsignedInteger('avg_prep_minutes')->default(15);
                $table->bigInteger('min_order_millimes')->unsigned()->default(10000);
                $table->unsignedInteger('commission_bps')->default(1200);
                $table->boolean('is_open')->default(true);
                $table->string('phone', 30)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('categories')) {
            Schema::create('categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->string('name');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('products')) {
            Schema::create('products', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->bigInteger('price_millimes')->unsigned();
                $table->boolean('is_available')->default(true);
                $table->string('image')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Conservé volontairement vide pour ne pas supprimer les tables préexistantes
    }
};
