<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\PortalNotification;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\Store;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PartnerController extends Controller
{
    /**
     * Récupère uniquement le restaurant associé au partenaire connecté
     */
    protected function getActiveStore(): ?Store
    {
        $user = Auth::user();

        if ($user && $user->isPartner() && $user->store) {
            return $user->store->load(['zone', 'categories.products']);
        }

        return null;
    }

    /**
     * Liste complète de la flotte des livreurs triés intelligemment par disponibilité, zone et distance GPS
     */
    protected function getFleetCouriersForStore(Store $store)
    {
        $storeZoneId = $store->zone_id;

        $couriers = User::where('role', 'courier')
            ->where('status', 'active')
            ->with(['courierLocation', 'courierApplication.zone'])
            ->withCount([
                'assignedOrders as active_courses_count' => function ($q) {
                    $q->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP']);
                },
            ])
            ->get()
            ->each(function ($courier) use ($store) {
                $distKm = $store->distanceKmFrom(
                    $courier->courierLocation?->latitude ? (float) $courier->courierLocation->latitude : null,
                    $courier->courierLocation?->longitude ? (float) $courier->courierLocation->longitude : null
                );
                $courier->suggested_distance_km = $distKm;
                $courier->suggested_eta_min = $distKm !== null ? max(2, (int) round($distKm * 3) + 2) : null;
                $courier->suggested_best = false;
            })
            ->sortBy(function ($courier) use ($storeZoneId) {
                $meta = $courier->courierAvailabilityMeta($storeZoneId);
                $dist = $courier->suggested_distance_km ?? 999.0;
                return sprintf('%d-%07.2f-%s', $meta['rank'], $dist, mb_strtolower($courier->name));
            })
            ->values();

        // Marquer le meilleur livreur suggéré pour ce restaurant
        $firstEligible = $couriers->first(fn($c) => $c->courierAvailabilityMeta($storeZoneId)['eligible']);
        if ($firstEligible) {
            $firstEligible->suggested_best = true;
        }

        return $couriers;
    }

    /**
     * Uniquement les livreurs éligibles (disponibles, bonne zone, pas de course incompatible, sous plafond)
     */
    protected function getEligibleCouriersForStore(Store $store)
    {
        return $this->getFleetCouriersForStore($store)
            ->filter(fn($courier) => $courier->courierAvailabilityMeta($store->zone_id)['eligible'])
            ->values();
    }

    /**
     * Vérifie côté serveur qu'un livreur peut être affecté à cette commande
     */
    protected function validateCourierEligibility(User $courier, Store $store, ?Order $order = null): ?string
    {
        if ($courier->role !== 'courier' || $courier->status !== 'active') {
            return 'Ce compte livreur n\'est pas actif.';
        }

        if ($order && (int) $order->courier_id === (int) $courier->id) {
            return null;
        }

        $meta = $courier->courierAvailabilityMeta($store->zone_id);
        if (!$meta['eligible']) {
            return "Livreur « {$courier->name} » indisponible pour cette affectation ({$meta['label']}).";
        }

        return null;
    }

    /**
     * Enregistre l'affectation du livreur sur la commande, journalise et notifie le livreur + client
     */
    protected function applyCourierAssignment(Order $order, User $courier, ?User $actor): void
    {
        $previousStatus = $order->delivery_status ?? $order->status;
        $order->update([
            'courier_id'          => $courier->id,
            'delivery_status'     => 'PENDING_COURIER',
            'courier_assigned_at' => now(),
        ]);

        $order->recordHistory(
            'courier_assigned',
            "Livreur {$courier->name} ({$courier->phone}) affecté à la commande #{$order->ref} par le restaurant.",
            $actor,
            $previousStatus,
            'PENDING_COURIER',
            $courier->id
        );

        PortalNotification::notify(
            'courier',
            'courier_assigned',
            "🛵 Nouvelle mission : #{$order->ref}",
            "{$order->store->name} vous a affecté une livraison vers {$order->delivery_city} ({$order->delivery_landmark}) · Total : " . Money::tnd($order->total_millimes),
            $courier->id,
            $order->store_id,
            $order->id
        );

        if ($order->user_id) {
            PortalNotification::notify(
                'customer',
                'courier_assigned',
                "🛵 Livreur affecté à votre commande #{$order->ref}",
                "Le restaurant a sélectionné {$courier->name} pour votre livraison.",
                $order->user_id,
                $order->store_id,
                $order->id
            );
        }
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
                'fleetCouriers'    => collect(),
                'notifications'    => collect(),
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

        // Livreurs éligibles pour sélection + vue complète de la flotte
        $fleetCouriers = $this->getFleetCouriersForStore($store);
        $activeCouriers = $fleetCouriers->filter(fn($c) => $c->courierAvailabilityMeta($store->zone_id)['eligible'])->values();

        $notifications = PortalNotification::where('audience', 'partner')
            ->where('store_id', $store->id)
            ->where('is_read', false)
            ->latest()
            ->take(6)
            ->get();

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
            'activeCouriers',
            'fleetCouriers',
            'notifications'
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
        $activeCouriers = $this->getEligibleCouriersForStore($store);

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

        $order = Order::with(['items.product', 'user', 'courier', 'histories.actor', 'histories.courier', 'incidents'])
            ->where('store_id', $store->id)
            ->where(function ($q) use ($id) {
                $q->where('id', $id)->orWhere('ref', 'like', "%{$id}%");
            })
            ->firstOrFail();

        $activeCouriers = $this->getEligibleCouriersForStore($store);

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

        $selectedCourier = null;
        if ($request->filled('courier_id')) {
            $selectedCourier = User::with(['courierLocation', 'courierApplication'])->findOrFail($request->input('courier_id'));
            if ($err = $this->validateCourierEligibility($selectedCourier, $store, $order)) {
                return back()->with('warning', $err);
            }
        }

        $previousStatus = $order->status;
        $order->update([
            'status'      => 'ACCEPTED',
            'accepted_at' => now(),
            'ready_at'    => now()->addMinutes($prepMinutes),
        ]);

        $order->recordHistory(
            'order_accepted',
            "Commande #{$order->ref} acceptée par le restaurant (préparation estimée : {$prepMinutes} min).",
            Auth::user(),
            $previousStatus,
            'ACCEPTED'
        );

        if ($order->user_id) {
            PortalNotification::notify(
                'customer',
                'order_accepted',
                "👨‍🍳 Commande #{$order->ref} acceptée",
                "{$store->name} prépare votre commande (prête dans environ {$prepMinutes} min).",
                $order->user_id,
                $store->id,
                $order->id
            );
        }

        if ($selectedCourier) {
            $this->applyCourierAssignment($order, $selectedCourier, Auth::user());
        }

        $order->load('courier');
        $courierName = $order->courier?->name;
        $courierMsg = $courierName ? " · Livreur assigné : {$courierName}" : "";

        return back()->with('success', "Commande #{$order->ref} confirmée ! Prête dans environ {$prepMinutes} minutes{$courierMsg}.");
    }

    /**
     * Affecter manuellement un livreur disponible à une commande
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

        $courier = User::with(['courierLocation', 'courierApplication'])->findOrFail($validated['courier_id']);
        if ($err = $this->validateCourierEligibility($courier, $store, $order)) {
            return back()->with('warning', $err);
        }

        $this->applyCourierAssignment($order, $courier, Auth::user());

        return back()->with('success', "Livreur « {$courier->name} » affecté à la commande #{$order->ref} et notifié pour prise en charge.");
    }

    /**
     * Affecter le livreur et lui notifier la mission (sans sauter son acceptation ni la récupération)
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
            'courier_id.required' => 'Veuillez sélectionner le livreur disponible pour cette livraison.',
        ]);

        $courier = User::with(['courierLocation', 'courierApplication'])->findOrFail($validated['courier_id']);
        if ($err = $this->validateCourierEligibility($courier, $store, $order)) {
            return back()->with('warning', $err);
        }

        if ($order->status === 'PLACED') {
            $order->update([
                'status'      => 'ACCEPTED',
                'accepted_at' => now(),
                'ready_at'    => now()->addMinutes($store->avg_prep_minutes ?? 15),
            ]);
            $order->recordHistory(
                'order_accepted',
                "Commande #{$order->ref} confirmée automatiquement lors de l'affectation livreur.",
                Auth::user(),
                'PLACED',
                'ACCEPTED'
            );
        }

        $this->applyCourierAssignment($order, $courier, Auth::user());

        return back()->with('success', "Mission envoyée au livreur « {$courier->name} » pour la commande #{$order->ref}. En attente de sa confirmation.");
    }

    /**
     * Marquer comme livrée (fallback restaurant)
     */
    public function deliverOrder(Request $request, Order $order)
    {
        $store = $this->getActiveStore();
        if (!$store || $order->store_id !== $store->id) {
            abort(403);
        }

        $previousStatus = $order->status;
        $order->update([
            'status'          => 'DELIVERED',
            'delivery_status' => 'DELIVERED',
            'delivered_at'    => now(),
            'payment_status'  => 'paid',
        ]);

        $order->recordHistory(
            'order_delivered',
            "Commande #{$order->ref} marquée comme livrée et terminée.",
            Auth::user(),
            $previousStatus,
            'DELIVERED',
            $order->courier_id
        );

        if ($order->user_id) {
            PortalNotification::notify(
                'customer',
                'order_delivered',
                "✅ Commande #{$order->ref} livrée !",
                "Votre commande chez {$store->name} a bien été livrée. Bon appétit !",
                $order->user_id,
                $store->id,
                $order->id
            );
        }

        return back()->with('success', "Commande #{$order->ref} marquée comme terminée et livrée au client avec succès !");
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

        $selectedCourier = null;
        if ($request->filled('courier_id')) {
            $selectedCourier = User::with(['courierLocation', 'courierApplication'])->findOrFail($request->input('courier_id'));
            if ($err = $this->validateCourierEligibility($selectedCourier, $store, $order)) {
                return back()->with('warning', $err);
            }
        }

        $previousStatus = $order->status;
        $order->update([
            'status'   => 'READY',
            'ready_at' => now(),
        ]);

        $order->recordHistory(
            'order_ready',
            "Commande #{$order->ref} prête au comptoir du restaurant.",
            Auth::user(),
            $previousStatus,
            'READY',
            $order->courier_id
        );

        if ($order->user_id) {
            PortalNotification::notify(
                'customer',
                'order_ready',
                "🍽️ Commande #{$order->ref} prête",
                "Vos plats sont prêts au comptoir de {$store->name}.",
                $order->user_id,
                $store->id,
                $order->id
            );
        }

        if ($selectedCourier) {
            $this->applyCourierAssignment($order, $selectedCourier, Auth::user());
        } elseif ($order->courier_id) {
            PortalNotification::notify(
                'courier',
                'order_ready',
                "📦 Commande #{$order->ref} prête à récupérer",
                "La commande est prête au comptoir de {$store->name}.",
                $order->courier_id,
                $store->id,
                $order->id
            );
        }

        $order->load('courier');
        $courierMsg = $order->courier ? " · Livreur : {$order->courier->name}" : "";

        return back()->with('success', "Commande #{$order->ref} prête au comptoir{$courierMsg} !");
    }

    /**
     * Refuser une commande (avec motif obligatoire et notification client)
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

        $previousStatus = $order->status;
        $previousCourierId = $order->courier_id;

        $order->update([
            'status'              => 'REJECTED',
            'delivery_status'     => null,
            'courier_id'          => null,
            'rejection_reason'    => $validated['reason'],
            'cancellation_reason' => $validated['reason'],
            'cancelled_at'        => now(),
            'cancelled_by'        => Auth::id(),
        ]);

        $order->recordHistory(
            'order_rejected',
            "Commande #{$order->ref} refusée par le restaurant ({$validated['reason']}).",
            Auth::user(),
            $previousStatus,
            'REJECTED',
            $previousCourierId,
            ['reason' => $validated['reason']]
        );

        if ($order->user_id) {
            PortalNotification::notify(
                'customer',
                'order_rejected',
                "❌ Commande #{$order->ref} refusée",
                "{$store->name} a dû annuler votre commande. Motif : {$validated['reason']}",
                $order->user_id,
                $store->id,
                $order->id
            );
        }

        if ($previousCourierId) {
            PortalNotification::notify(
                'courier',
                'order_cancelled',
                "❌ Mission #{$order->ref} annulée",
                "Le restaurant a annulé la commande ({$validated['reason']}).",
                $previousCourierId,
                $store->id,
                $order->id
            );
        }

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
        $promos = PromoCode::where('store_id', $store->id)->latest()->get();

        return view('partner.products', compact('store', 'promos'));
    }

    /**
     * Mettre à jour les horaires, montant minimum, Takeaway et Livraison programmée
     */
    public function updateStoreSettings(Request $request)
    {
        $store = $this->getActiveStore();
        if (!$store) {
            abort(403);
        }

        $validated = $request->validate([
            'opening_time'  => 'required|date_format:H:i',
            'closing_time'  => 'required|date_format:H:i',
            'min_order_tnd' => 'nullable|numeric|min:0',
        ]);

        $store->update([
            'opening_time'       => $validated['opening_time'],
            'closing_time'       => $validated['closing_time'],
            'min_order_millimes' => isset($validated['min_order_tnd']) ? Money::parseToMillimes($validated['min_order_tnd']) : 0,
            'allows_takeaway'    => $request->boolean('allows_takeaway'),
            'allows_scheduled'   => $request->boolean('allows_scheduled'),
        ]);

        return back()->with('success', 'Paramètres du restaurant enregistrés.');
    }

    /**
     * Créer un code promo spécifique au restaurant
     */
    public function storePromoCode(Request $request)
    {
        $store = $this->getActiveStore();
        if (!$store) {
            abort(403);
        }

        $validated = $request->validate([
            'code'              => 'required|string|max:40|unique:promo_codes,code',
            'type'              => 'required|in:percent,fixed,free_delivery',
            'value'             => 'required|numeric|min:0',
            'min_order_tnd'     => 'nullable|numeric|min:0',
            'max_uses'          => 'nullable|integer|min:1',
            'ends_at'           => 'nullable|date',
        ]);

        $val = $validated['type'] === 'fixed'
            ? Money::parseToMillimes($validated['value'])
            : (int) $validated['value'];

        PromoCode::create([
            'code'               => strtoupper(trim($validated['code'])),
            'store_id'           => $store->id,
            'type'               => $validated['type'],
            'value'              => $val,
            'min_order_millimes' => isset($validated['min_order_tnd']) ? Money::parseToMillimes($validated['min_order_tnd']) : 0,
            'max_uses'           => $validated['max_uses'] ?? null,
            'ends_at'            => $validated['ends_at'] ?? null,
            'is_active'          => true,
            'created_by'         => Auth::id(),
        ]);

        return back()->with('success', 'Code promo « ' . strtoupper(trim($validated['code'])) . ' » créé !');
    }

    /**
     * Activer / Désactiver un code promo du restaurant
     */
    public function togglePromoCode(PromoCode $promo)
    {
        $store = $this->getActiveStore();
        if (!$store || (int) $promo->store_id !== (int) $store->id) {
            abort(403);
        }

        $promo->update(['is_active' => !$promo->is_active]);
        return back()->with('info', "Code promo « {$promo->code} » " . ($promo->is_active ? 'activé' : 'désactivé') . '.');
    }

    /**
     * Basculer un produit entre "Disponible" et "En rupture"
     */
    public function toggleProduct(Request $request, Product $product)
    {
        $store = $this->getActiveStore();
        if (!$store || $product->category->store_id !== $store->id) {
            abort(403);
        }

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
        $activeStore = $this->getActiveStore();
        if (!$activeStore || $store->id !== $activeStore->id) {
            abort(403);
        }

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
            'category_id'     => 'required|exists:categories,id',
            'name'            => 'required|string|max:100',
            'description'     => 'nullable|string|max:255',
            'price_tnd'       => 'required|numeric|min:0.1',
            'promo_price_tnd' => 'nullable|numeric|min:0.1',
            'promo_starts_at' => 'nullable|date',
            'promo_ends_at'   => 'nullable|date',
            'is_available'    => 'nullable|boolean',
        ]);

        // Vérifier que la catégorie appartient bien à ce restaurant
        $category = Category::where('store_id', $store->id)->findOrFail($validated['category_id']);

        $priceMillimes = Money::parseToMillimes($validated['price_tnd']);
        $promoMillimes = !empty($validated['promo_price_tnd']) ? Money::parseToMillimes($validated['promo_price_tnd']) : null;
        $sort = Product::where('category_id', $category->id)->count() + 1;

        Product::create([
            'category_id'          => $category->id,
            'name'                 => $validated['name'],
            'description'          => $validated['description'] ?? null,
            'price_millimes'       => $priceMillimes,
            'promo_price_millimes' => $promoMillimes,
            'promo_starts_at'      => $validated['promo_starts_at'] ?? null,
            'promo_ends_at'        => $validated['promo_ends_at'] ?? null,
            'is_available'         => $request->boolean('is_available', true),
            'sort_order'           => $sort,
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
            'category_id'     => 'required|exists:categories,id',
            'name'            => 'required|string|max:100',
            'description'     => 'nullable|string|max:255',
            'price_tnd'       => 'required|numeric|min:0.1',
            'promo_price_tnd' => 'nullable|numeric|min:0.1',
            'promo_starts_at' => 'nullable|date',
            'promo_ends_at'   => 'nullable|date',
            'is_available'    => 'nullable|boolean',
        ]);

        $priceMillimes = Money::parseToMillimes($validated['price_tnd']);
        $promoMillimes = !empty($validated['promo_price_tnd']) ? Money::parseToMillimes($validated['promo_price_tnd']) : null;

        $product->update([
            'category_id'          => $validated['category_id'],
            'name'                 => $validated['name'],
            'description'          => $validated['description'] ?? null,
            'price_millimes'       => $priceMillimes,
            'promo_price_millimes' => $promoMillimes,
            'promo_starts_at'      => $validated['promo_starts_at'] ?? null,
            'promo_ends_at'        => $validated['promo_ends_at'] ?? null,
            'is_available'         => $request->boolean('is_available', true),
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

        // 3. Livreurs actifs pour le restaurant (triés par disponibilité)
        $zoneCouriers = $this->getFleetCouriersForStore($store);

        return view('partner.couriers', compact('store', 'activeOrders', 'todayDelivered', 'zoneCouriers'));
    }
}
