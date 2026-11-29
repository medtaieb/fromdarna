<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\Store;
use App\Models\Zone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PilotStoresSeeder extends Seeder
{
    public function run(): void
    {
        $zones = Zone::all()->keyBy('slug');
        if ($zones->isEmpty()) {
            return;
        }

        // 1. Grombalia - Dar El Bey
        $grombalia = $zones->get('grombalia') ?? $zones->first();
        $store1 = Store::firstOrCreate(
            ['slug' => 'dar-el-bey'],
            [
                'zone_id'            => $grombalia->id,
                'name'               => 'Dar El Bey',
                'kind'               => 'Cuisine tunisienne traditionnelle',
                'emoji'              => '🍲',
                'c1'                 => '#98551C',
                'c2'                 => '#B08861',
                'commission_bps'     => 1200,
                'avg_prep_minutes'   => 20,
                'min_order_millimes' => 10000,
                'phone'              => '+216 72 255 100',
                'address'            => 'Avenue Habib Bourguiba, Grombalia',
                'latitude'           => 36.6175,
                'longitude'          => 10.4990,
                'is_open'            => true,
            ]
        );

        $cat1 = Category::firstOrCreate(
            ['store_id' => $store1->id, 'name' => 'Plats Principaux'],
            ['sort_order' => 1]
        );

        $p1 = Product::firstOrCreate(
            ['category_id' => $cat1->id, 'name' => 'Couscous à l’agneau'],
            [
                'description'         => 'Couscous tunisien traditionnel aux légumes frais et agneau du pays',
                'price_millimes'      => 14500,
                'is_available'        => true,
            ]
        );

        $p2 = Product::firstOrCreate(
            ['category_id' => $cat1->id, 'name' => 'Ojja merguez artisanale'],
            [
                'description'         => 'Ojja aux oeufs fermiers et merguez fraîche du boucher local',
                'price_millimes'      => 11000,
                'is_available'        => true,
            ]
        );

        $catEntree = Category::firstOrCreate(
            ['store_id' => $store1->id, 'name' => 'Entrées & Douceurs'],
            ['sort_order' => 2]
        );

        Product::firstOrCreate(
            ['category_id' => $catEntree->id, 'name' => 'Brik à l’oeuf et thon'],
            [
                'description'         => 'Feuille de malsouka croustillante, persil, câpres et thon',
                'price_millimes'      => 2500,
                'is_available'        => true,
            ]
        );

        // 2. Soliman - Lido Fast-Food
        $soliman = $zones->get('soliman') ?? $grombalia;
        $store2 = Store::firstOrCreate(
            ['slug' => 'lido-fast-food'],
            [
                'zone_id'            => $soliman->id,
                'name'               => 'Lido Fast-Food',
                'kind'               => 'Fast-Food & Sandwichs',
                'emoji'              => '🥪',
                'c1'                 => '#C41317',
                'c2'                 => '#E05A47',
                'commission_bps'     => 1200,
                'avg_prep_minutes'   => 15,
                'min_order_millimes' => 8000,
                'phone'              => '+216 72 290 300',
                'address'            => 'Centre-ville, Soliman',
                'latitude'           => 36.6961,
                'longitude'          => 10.4931,
                'is_open'            => true,
            ]
        );

        $cat2 = Category::firstOrCreate(
            ['store_id' => $store2->id, 'name' => 'Sandwichs & Spécialités'],
            ['sort_order' => 1]
        );

        Product::firstOrCreate(
            ['category_id' => $cat2->id, 'name' => 'Baguette farcie poulet pané'],
            [
                'description'         => 'Pain maison croustillant, frites, sauces et fromage mozzarella fondant',
                'price_millimes'      => 8500,
                'is_available'        => true,
            ]
        );

        Product::firstOrCreate(
            ['category_id' => $cat2->id, 'name' => 'Makloub escalope grillée'],
            [
                'description'         => 'Pâte fraîche cuite à la minute, crudités, sauce FromDarna',
                'price_millimes'      => 7500,
                'is_available'        => true,
            ]
        );

        // 3. Béni Khalled - Snack El Hana
        $beniKhalled = $zones->get('beni-khalled') ?? $grombalia;
        $store3 = Store::firstOrCreate(
            ['slug' => 'snack-el-hana'],
            [
                'zone_id'            => $beniKhalled->id,
                'name'               => 'Snack El Hana',
                'kind'               => 'Chapati, Mlawi & Casse-croûtes',
                'emoji'              => '🌯',
                'c1'                 => '#363C14',
                'c2'                 => '#6B7A2A',
                'commission_bps'     => 1200,
                'avg_prep_minutes'   => 12,
                'min_order_millimes' => 6000,
                'phone'              => '+216 72 210 400',
                'address'            => 'Avenue Habib Bourguiba, Béni Khalled',
                'latitude'           => 36.6492,
                'longitude'          => 10.5906,
                'is_open'            => true,
            ]
        );

        $cat3 = Category::firstOrCreate(
            ['store_id' => $store3->id, 'name' => 'Chapatis & Casse-croûtes'],
            ['sort_order' => 1]
        );

        Product::firstOrCreate(
            ['category_id' => $cat3->id, 'name' => 'Chapati Mahdia thon fromage'],
            [
                'description'         => 'Omelette persillée, thon, harissa du verger et double fromage',
                'price_millimes'      => 5500,
                'is_available'        => true,
            ]
        );

        // 4. Bou Argoub - Le Relais de Bou Argoub
        $bouArgoub = $zones->get('bou-argoub') ?? $grombalia;
        $store4 = Store::firstOrCreate(
            ['slug' => 'le-relais-bou-argoub'],
            [
                'zone_id'            => $bouArgoub->id,
                'name'               => 'Le Relais de Bou Argoub',
                'kind'               => 'Grillades & Plats du jour',
                'emoji'              => '🥩',
                'c1'                 => '#1D1916',
                'c2'                 => '#6B3A12',
                'commission_bps'     => 1200,
                'avg_prep_minutes'   => 18,
                'min_order_millimes' => 12000,
                'phone'              => '+216 72 260 500',
                'address'            => 'Zone Industrielle RN1, Bou Argoub',
                'latitude'           => 36.5367,
                'longitude'          => 10.5511,
                'is_open'            => true,
            ]
        );

        $cat4 = Category::firstOrCreate(
            ['store_id' => $store4->id, 'name' => 'Grillades au feu de bois'],
            ['sort_order' => 1]
        );

        Product::firstOrCreate(
            ['category_id' => $cat4->id, 'name' => 'Mixte grillades agneau & merguez'],
            [
                'description'         => 'Côtes d’agneau, brochettes et merguez servies avec salade méchouia et frites',
                'price_millimes'      => 18500,
                'is_available'        => true,
            ]
        );
    }
}
