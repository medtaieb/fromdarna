<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PartnerController extends Controller
{
    /**
     * Récupère le restaurant actif du partenaire connecté (ou le store sélectionné par l'Ops)
     */
    protected function getActiveStore(): ?Store
    {
        $user = Auth::user();

        // Si l'utilisateur est Admin / Ops, il peut inspecter n'importe quel restaurant via ?store_id=...
        if ($user && $user->isOps()) {
            if (request()->filled('store_id')) {
                session(['active_partner_store_id' => (int) request('store_id')]);
            }
            if (session()->has('active_partner_store_id')) {
                $sessionStore = Store::with(['zone', 'categories.products'])->find(session('active_partner_store_id'));
                if ($sessionStore) {
                    return $sessionStore;
                }
            }
        }

        // Pour un restaurateur partenaire : son restaurant associé
        if ($user && $user->store) {
            return $user->store;
        }

        return Store::with(['zone', 'categories.products'])->first();
    }

    /**
     * Liste des livreurs actifs triés par disponibilité (🟢 Prêt -> 🟡 En course -> ⚪ Hors ligne)
     */
    protected function getActiveCouriersWithAvailability()
    {
        return User::where('role', 'courier')
            ->where('status', 'active')
            ->with('courierLocation')
            ->withCount([
                'assignedOrders as active_courses_count' => function ($q) {
                    $q->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP']);
                },
            ])
            ->get()
            ->sortBy(function ($courier) {
                $meta = $courier->courierAvailabilityMeta();
                return sprintf('%d-%s', $meta['rank'], mb_strtolower($courier->name));
            })
            ->values();
    }

    /**
     * Tableau de bord restaurant (Partenaire) — Console Cuisine en direct
     */
    public function dashboard()
    {
        $store = $this->getActiveStore();

        if (!$store) {
            return view('partner.dashboard', [
                'store'            => null,
                'newOrders'        => collect(),
                'preparingOrders'  => collect(),
                'readyOrders'      => collect(),
                'inTransitOrders'  => collect(),
                'deliveredToday'   => collect(),
                'todayOrdersCount' => 0,
                'todayRevenue'     => 0,
                'todayCommission'  => 0,
                'todayNet'         => 0,
                'activeCouriers'   => collect(),
            ]);
        }

        // 1. Nouvelles commandes urgentes à accepter (statut PLACED)
        $newOrders = Order::with(['items.product', 'user'])
            ->where('store_id', $store->id)
            ->where('status', 'PLACED')
            ->latest()
            ->get();

        // 2. Commandes en cours de préparation (statut ACCEPTED)
        $preparingOrders = Order::with(['items.product', 'user', 'courier'])
            ->where('store_id', $store->id)
            ->where('status', 'ACCEPTED')
            ->latest()
            ->get();

        // 3. Commandes prêtes (statut READY)
        $readyOrders = Order::with(['items.product', 'user', 'courier'])
            ->where('store_id', $store->id)
            ->where('status', 'READY')
            ->latest()
            ->get();

        // 4. Commandes en livraison (statut PICKED_UP)
        $inTransitOrders = Order::with(['items.product', 'user', 'courier'])
            ->where('store_id', $store->id)
            ->where('status', 'PICKED_UP')
            ->latest()
            ->get();

        // 5. Commandes terminées aujourd'hui (statut DELIVERED)
        $deliveredToday = Order::with(['user', 'courier'])
            ->where('store_id', $store->id)
            ->where('status', 'DELIVERED')
            ->whereDate('created_at', today())
            ->latest()
            ->get();

        // Statistiques du jour
        $todayOrdersCount = $deliveredToday->count() + $preparingOrders->count() + $readyOrders->count() + $inTransitOrders->count();
        $todayRevenue = Order::where('store_id', $store->id)
            ->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP', 'DELIVERED'])
            ->whereDate('created_at', today())
            ->sum('subtotal_millimes');

        $commissionRate = ($store->commission_bps ?? 1200) / 10000; // 12% = 0.12
        $todayCommission = (int) round($todayRevenue * $commissionRate);
        $todayNet = $todayRevenue - $todayCommission;

        // Livreurs actifs triés par disponibilité pour le restaurant
        $activeCouriers = $this->getActiveCouriersWithAvailability();

        return view('partner.dashboard', compact(
            'store',
            'newOrders',
            'preparingOrders',
            'readyOrders',
            'inTransitOrders',
            'deliveredToday',
            'todayOrdersCount',
            'todayRevenue',
            'todayCommission',
            'todayNet',
            'activeCouriers'
        ));
    }

    /**
     * Liste complète des commandes du restaurant avec filtres par statut
     */
    public function orders(Request $request)
    {
        $store = $this->getActiveStore();
        if (!$store) {
            return redirect()->route('partner.dashboard')->with('info', 'Aucun restaurant actif associé.');
        }

        $filter = $request->query('status', 'all');

        $query = Order::with(['items.product', 'user', 'courier'])
            ->where('store_id', $store->id);

        if ($filter === 'placed') {
            $query->where('status', 'PLACED');
        } elseif ($filter === 'accepted') {
            $query->where('status', 'ACCEPTED');
        } elseif ($filter === 'ready') {
            $query->where('status', 'READY');
        } elseif ($filter === 'delivered') {
            $query->where('status', 'DELIVERED');
        } elseif ($filter === 'active') {
            $query->whereIn('status', ['PLACED', 'ACCEPTED', 'READY', 'PICKED_UP']);
        }

        $orders = $query->latest()->paginate(15)->withQueryString();
        $activeCouriers = $this->getActiveCouriersWithAvailability();

        return view('partner.orders', compact('store', 'orders', 'filter', 'activeCouriers'));
    }

    /**
     * Détail d'une commande spécifique pour la cuisine
     */
    public function orderShow($id)
    {
        $store = $this->getActiveStore();
        if (!$store) {
            return redirect()->route('partner.dashboard')->with('info', 'Aucun restaurant actif associé.');
        }

        $order = Order::with(['items.product', 'user', 'courier'])
            ->where('store_id', $store->id)
            ->where(function ($q) use ($id) {
                $q->where('id', $id)->orWhere('ref', 'like', "%{$id}%");
            })
            ->firstOrFail();

        $activeCouriers = $this->getActiveCouriersWithAvailability();

        return view('partner.order-show', compact('store', 'order', 'activeCouriers'));
    }

    /**
     * Accepter une commande et définir le temps de préparation estimé
     */
    public function acceptOrder(Request $request, Order $order)
    {
        $store = $this->getActiveStore();
        if (!$store || $order->store_id !== $store->id) {
            abort(403);
        }

        $prepMinutes = (int) $request->input('prep_minutes', 15);
        if ($prepMinutes < 5) $prepMinutes = 15;

        $data = [
            'status'      => 'ACCEPTED',
            'accepted_at' => now(),
            'ready_at'    => now()->addMinutes($prepMinutes),
        ];

        if ($request->filled('courier_id')) {
            $courier = User::where('role', 'courier')
                ->where('status', 'active')
                ->findOrFail($request->input('courier_id'));
            $data['courier_id'] = $courier->id;
        }

        $order->update($data);
        $order->load('courier');

        $courierName = $order->courier?->name;
        $courierMsg = $courierName ? " · Livreur assigné : {$courierName}" : "";

        return back()->with('success', "Commande #{$order->ref} confirmée ! Prête dans environ {$prepMinutes} minutes{$courierMsg}.");
    }

    /**
     * Affecter manuellement un livreur à une commande
     */
    public function assignCourier(Request $request, Order $order)
    {
        $store = $this->getActiveStore();
        if (!$store || $order->store_id !== $store->id) {
            abort(403);
        }

        $validated = $request->validate([
            'courier_id' => 'required|exists:users,id',
        ], [
            'courier_id.required' => 'Veuillez sélectionner un livreur.',
        ]);

        $courier = User::where('role', 'courier')
            ->where('status', 'active')
            ->findOrFail($validated['courier_id']);

        $order->update(['courier_id' => $courier->id]);

        return back()->with('success', "Livreur « {$courier->name} » assigné à la commande #{$order->ref}.");
    }

    /**
     * Expédier la commande au client en indiquant le livreur (Sortir pour livraison)
     */
    public function dispatchOrder(Request $request, Order $order)
    {
        $store = $this->getActiveStore();
        if (!$store || $order->store_id !== $store->id) {
            abort(403);
        }

        $validated = $request->validate([
            'courier_id' => 'required|exists:users,id',
        ], [
            'courier_id.required' => 'Veuillez sélectionner le livreur qui effectuera la livraison.',
        ]);

        $courier = User::where('role', 'courier')
            ->where('status', 'active')
            ->findOrFail($validated['courier_id']);

        $order->update([
            'courier_id'   => $courier->id,
            'status'       => 'PICKED_UP',
            'picked_up_at' => now(),
        ]);

        return back()->with('success', "Commande #{$order->ref} remise à « {$courier->name} » et sortie pour livraison vers le client !");
    }

    /**
     * Marquer comme livrée
     */
    public function deliverOrder(Request $request, Order $order)
    {
        $store = $this->getActiveStore();
        if (!$store || $order->store_id !== $store->id) {
            abort(403);
        }

        $order->update([
            'status'         => 'DELIVERED',
            'delivered_at'   => now(),
            'payment_status' => 'paid',
        ]);

        return back()->with('success', "Commande #{$order->ref} marquée comme livrée au client avec succès !");
    }

    /**
     * Marquer une commande comme « Prête » pour le livreur
     */
    public function readyOrder(Request $request, Order $order)
    {
        $store = $this->getActiveStore();
        if (!$store || $order->store_id !== $store->id) {
            abort(403);
        }

        $data = [
            'status'   => 'READY',
            'ready_at' => now(),
        ];

        if ($request->filled('courier_id')) {
            $courier = User::where('role', 'courier')
                ->where('status', 'active')
                ->findOrFail($request->input('courier_id'));
            $data['courier_id'] = $courier->id;
        }

        $order->update($data);
        $order->load('courier');

        $courierMsg = $order->courier ? " · Livreur : {$order->courier->name}" : "";

        return back()->with('success', "Commande #{$order->ref} prête au comptoir{$courierMsg} !");
    }

    /**
     * Refuser une commande (avec motif obligatoire)
     */
    public function rejectOrder(Request $request, Order $order)
    {
        $store = $this->getActiveStore();
        if (!$store || $order->store_id !== $store->id) {
            abort(403);
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:200',
        ]);

        $order->update([
            'status'           => 'REJECTED',
            'rejection_reason' => $validated['reason'],
        ]);

        return redirect()->route('partner.dashboard')->with('info', "Commande #{$order->ref} refusée ({$validated['reason']}).");
    }

    /**
     * Relevés financiers et calcul des versements
     */
    public function statements()
    {
        $store = $this->getActiveStore();
        if (!$store) {
            return redirect()->route('partner.dashboard')->with('info', 'Aucun restaurant actif associé.');
        }

        // Récupérer les commandes livrées
        $deliveredOrders = Order::where('store_id', $store->id)
            ->where('status', 'DELIVERED')
            ->latest()
            ->get();

        $commissionRate = ($store->commission_bps ?? 1200) / 10000; // ex: 12%

        // Groupement par semaine (ex: Année-Semaine)
        $weeks = $deliveredOrders->groupBy(function ($o) {
            return $o->created_at->format('Y') . ' · Semaine ' . $o->created_at->format('W');
        })->map(function ($group, $weekName) use ($commissionRate) {
            $count = $group->count();
            $sales = $group->sum('subtotal_millimes');
            $commission = (int) round($sales * $commissionRate);
            $net = $sales - $commission;

            return [
                'period'     => $weekName,
                'count'      => $count,
                'sales'      => $sales,
                'commission' => $commission,
                'net'        => $net,
                'status'     => 'o:En cours',
            ];
        });

        // Totaux globaux
        $totalSales = $deliveredOrders->sum('subtotal_millimes');
        $totalCommission = (int) round($totalSales * $commissionRate);
        $totalNet = $totalSales - $totalCommission;

        return view('partner.statements', compact('store', 'weeks', 'totalSales', 'totalCommission', 'totalNet'));
    }

    /**
     * API JSON appelée toutes les 5s par le dashboard pour les alertes sonores
     */
    public function liveOrders()
    {
        $store = $this->getActiveStore();
        if (!$store) {
            return response()->json([
                'new_count'    => 0,
                'active_count' => 0,
                'new_orders'   => [],
                'is_open'      => false,
            ]);
        }

        $newOrders = Order::where('store_id', $store->id)
            ->where('status', 'PLACED')
            ->get(['id', 'ref', 'total_millimes', 'created_at'])
            ->map(function ($o) {
                return [
                    'id'              => $o->id,
                    'ref'             => $o->ref,
                    'total_tnd'       => \App\Support\Money::tnd($o->total_millimes),
                    'seconds_elapsed' => $o->created_at->diffInSeconds(now()),
                ];
            });

        $activeCount = Order::where('store_id', $store->id)
            ->whereIn('status', ['ACCEPTED', 'READY'])
            ->count();

        return response()->json([
            'new_count'    => $newOrders->count(),
            'active_count' => $activeCount,
            'new_orders'   => $newOrders,
            'is_open'      => (bool) $store->is_open,
        ]);
    }

    /**
     * Gestion du menu et des ruptures de stock
     */
    public function products()
    {
        $store = $this->getActiveStore();
        if (!$store) {
            return redirect()->route('partner.dashboard')->with('info', 'Aucun restaurant actif associé.');
        }

        $store->load('categories.products.options');
        return view('partner.products', compact('store'));
    }

    /**
     * Basculer un produit entre "Disponible" et "En rupture"
     */
    public function toggleProduct(Request $request, Product $product)
    {
        $product->is_available = !$product->is_available;
        $product->save();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'      => true,
                'id'           => $product->id,
                'is_available' => $product->is_available,
                'label'        => $product->is_available ? 'Disponible' : 'En rupture',
            ]);
        }

        $status = $product->is_available ? 'marqué comme disponible' : 'marqué en rupture';
        return back()->with('info', "« {$product->name} » a été {$status}.");
    }

    /**
     * Ouvrir / Fermer le restaurant aux commandes
     */
    public function toggleStoreStatus(Request $request, Store $store)
    {
        $store->is_open = !$store->is_open;
        $store->save();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'is_open' => $store->is_open,
                'label'   => $store->is_open ? 'Prend des commandes' : 'En pause',
            ]);
        }

        return back()->with('info', "Statut du restaurant mis à jour : " . ($store->is_open ? 'Ouvert' : 'Fermé'));
    }

    /**
     * Ajouter une catégorie de menu (par le restaurateur)
     */
    public function categoryStore(Request $request)
    {
        $store = $this->getActiveStore();
        if (!$store) {
            return redirect()->route('partner.dashboard')->with('error', 'Aucun restaurant actif.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:80',
        ]);

        $order = Category::where('store_id', $store->id)->count() + 1;

        Category::create([
            'store_id'   => $store->id,
            'name'       => $validated['name'],
            'sort_order' => $order,
        ]);

        return back()->with('success', "Catégorie « {$validated['name']} » ajoutée à votre menu !");
    }

    /**
     * Supprimer une catégorie de menu
     */
    public function categoryDestroy(Category $category)
    {
        $store = $this->getActiveStore();
        if (!$store || $category->store_id !== $store->id) {
            abort(403, 'Action non autorisée.');
        }

        $name = $category->name;
        $category->delete();

        return back()->with('success', "Catégorie « {$name} » et ses plats ont été supprimés.");
    }

    /**
     * Ajouter un plat / produit au menu (par le restaurateur)
     */
    public function productStore(Request $request)
    {
        $store = $this->getActiveStore();
        if (!$store) {
            return redirect()->route('partner.dashboard')->with('error', 'Aucun restaurant actif.');
        }

        $validated = $request->validate([
            'category_id'  => 'required|exists:categories,id',
            'name'         => 'required|string|max:100',
            'description'  => 'nullable|string|max:255',
            'price_tnd'    => 'required|numeric|min:0.1',
            'is_available' => 'nullable|boolean',
        ]);

        // Vérifier que la catégorie appartient bien à ce restaurant
        $category = Category::where('store_id', $store->id)->findOrFail($validated['category_id']);

        $priceMillimes = Money::parseToMillimes($validated['price_tnd']);
        $sort = Product::where('category_id', $category->id)->count() + 1;

        Product::create([
            'category_id'    => $category->id,
            'name'           => $validated['name'],
            'description'    => $validated['description'] ?? null,
            'price_millimes' => $priceMillimes,
            'is_available'   => $request->boolean('is_available', true),
            'sort_order'     => $sort,
        ]);

        return back()->with('success', "Plat « {$validated['name']} » ajouté avec succès (" . Money::tnd($priceMillimes) . ") !");
    }

    /**
     * Modifier un plat / produit du menu (par le restaurateur)
     */
    public function productUpdate(Request $request, Product $product)
    {
        $store = $this->getActiveStore();
        if (!$store || $product->category->store_id !== $store->id) {
            abort(403, 'Action non autorisée.');
        }

        $validated = $request->validate([
            'category_id'  => 'required|exists:categories,id',
            'name'         => 'required|string|max:100',
            'description'  => 'nullable|string|max:255',
            'price_tnd'    => 'required|numeric|min:0.1',
            'is_available' => 'nullable|boolean',
        ]);

        $priceMillimes = Money::parseToMillimes($validated['price_tnd']);

        $product->update([
            'category_id'    => $validated['category_id'],
            'name'           => $validated['name'],
            'description'    => $validated['description'] ?? null,
            'price_millimes' => $priceMillimes,
            'is_available'   => $request->boolean('is_available', true),
        ]);

        return back()->with('success', "Plat « {$product->name} » mis à jour avec succès (" . Money::tnd($priceMillimes) . ").");
    }

    /**
     * Supprimer un plat du menu
     */
    public function productDestroy(Product $product)
    {
        $store = $this->getActiveStore();
        if (!$store || $product->category->store_id !== $store->id) {
            abort(403, 'Action non autorisée.');
        }

        $name = $product->name;
        $product->delete();

        return back()->with('success', "Plat « {$name} » supprimé du menu.");
    }

    /**
     * Livreurs partenaires : suivi des coursiers affectés aux commandes du restaurant
     */
    public function couriers()
    {
        $store = $this->getActiveStore();
        if (!$store) {
            return redirect()->route('partner.dashboard')->with('info', 'Aucun restaurant actif.');
        }

        // 1. Commandes actives avec coursier assigné
        $activeOrders = Order::with(['courier.courierLocation', 'user'])
            ->where('store_id', $store->id)
            ->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP'])
            ->latest()
            ->get();

        // 2. Dernières livraisons effectuées aujourd'hui
        $todayDelivered = Order::with(['courier', 'user'])
            ->where('store_id', $store->id)
            ->where('status', 'DELIVERED')
            ->whereDate('delivered_at', today())
            ->latest()
            ->take(15)
            ->get();

        // 3. Livreurs actifs dans la zone du restaurant (triés par disponibilité)
        $zoneCouriers = $this->getActiveCouriersWithAvailability();

        return view('partner.couriers', compact('store', 'activeOrders', 'todayDelivered', 'zoneCouriers'));
    }
}
