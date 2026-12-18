<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $zonesData = [
            [
                'slug' => 'grombalia',
                'name' => 'Grombalia',
                'ar_name' => 'قرمبالية',
                'description' => 'Ville pilote et QG central. Couverture du centre urbain et quartiers commerçants.',
                'delivery_fee_millimes' => 3000,
                'estimated_delivery_minutes' => 30,
            ],
            [
                'slug' => 'soliman',
                'name' => 'Soliman',
                'ar_name' => 'سليمان',
                'description' => 'Ville côtière au sud du golfe de Tunis. Plage et centre-ville.',
                'delivery_fee_millimes' => 3000,
                'estimated_delivery_minutes' => 35,
            ],
            [
                'slug' => 'beni-khalled',
                'name' => 'Béni Khalled',
                'ar_name' => 'بني خلاد',
                'description' => 'Cité des agrumes, dense et compacte. Courses courtes et rapides.',
                'delivery_fee_millimes' => 2500,
                'estimated_delivery_minutes' => 25,
            ],
            [
                'slug' => 'bou-argoub',
                'name' => 'Bou Argoub',
                'ar_name' => 'بوعرقوب',
                'description' => "Sur la RN1 et l'A1. Zones industrielles et déjeuners express en semaine.",
                'delivery_fee_millimes' => 3000,
                'estimated_delivery_minutes' => 30,
            ],
        ];

        foreach ($zonesData as $z) {
            Zone::firstOrCreate(['slug' => $z['slug']], array_merge($z, ['is_active' => true]));
        }

        $this->call(UserSeeder::class);

        $grombalia = Zone::where('slug', 'grombalia')->first();
        $partner = User::where('email', 'partenaire@fromdarna.tn')->first();

        if ($grombalia && Store::count() === 0) {
            $store = Store::create([
                'zone_id'            => $grombalia->id,
                'user_id'            => $partner?->id,
                'name'               => 'Dar Zitouna',
                'slug'               => 'dar-zitouna',
                'kind'               => 'Cuisine Tunisienne & Grillades',
                'emoji'              => '🍲',
                'c1'                 => '#98551C',
                'c2'                 => '#B08861',
                'address'            => 'Avenue Habib Bourguiba, Grombalia',
                'latitude'           => 36.6175,
                'longitude'          => 10.4990,
                'avg_prep_minutes'   => 20,
                'min_order_millimes' => 10000,
                'commission_bps'     => 1200,
                'is_open'            => true,
                'phone'              => '+21621000001',
            ]);

            $cat = Category::create(['store_id' => $store->id, 'name' => 'Plats Tunisiens', 'sort_order' => 1]);
            Product::create([
                'category_id'    => $cat->id,
                'name'           => 'Couscous Agneau',
                'description'    => 'Couscous traditionnel tunisien avec légumes et pois chiches',
                'price_millimes' => 16500,
                'is_available'   => true,
                'sort_order'     => 1,
            ]);
            Product::create([
                'category_id'    => $cat->id,
                'name'           => 'Ojja Merguez',
                'description'    => 'Sauce tomate pimentée, oeufs et merguez maison',
                'price_millimes' => 13500,
                'is_available'   => true,
                'sort_order'     => 2,
            ]);
        }
    }
}
