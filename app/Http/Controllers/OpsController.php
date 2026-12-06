<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CourierApplication;
use App\Models\CourierCashDrop;
use App\Models\CourierLocation;
use App\Models\CustomerComplaint;
use App\Models\Order;
use App\Models\OrderIncident;
use App\Models\OrderItem;
use App\Models\PortalNotification;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\Store;
use App\Models\User;
use App\Models\Zone;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class OpsController extends Controller
{
    /**
     * Tableau de bord opérationnel & supervision
     */
    public function dashboard()
    {
        // 1. Indicateurs du jour
        $deliveredToday = Order::where('status', 'DELIVERED')
            ->whereDate('delivered_at', today())
            ->count();

        $totalToday = Order::whereDate('created_at', today())->count();
        $rejectedToday = Order::whereIn('status', ['REJECTED', 'CANCELLED', 'FAILED'])
            ->whereDate('created_at', today())
            ->count();
        $acceptanceRate = $totalToday > 0
            ? round((($totalToday - $rejectedToday) / $totalToday) * 100)
            : 98;

        // Délai médian de livraison aujourd'hui
        $completedOrders = Order::where('status', 'DELIVERED')
            ->whereNotNull('delivered_at')
            ->whereDate('delivered_at', today())
            ->get();

        $delays = $completedOrders->map(function ($o) {
            return $o->created_at->diffInMinutes($o->delivered_at);
        })->sort()->values();

        $medianDelayMinutes = $delays->isNotEmpty()
            ? $delays->get((int) floor($delays->count() / 2))
            : 32;

        // Cash non encore déposé par la flotte
        $couriers = User::where('role', 'courier')->get();
        $uncollectedCashMillimes = $couriers->sum(fn($c) => $c->getHeldCashMillimes());

        // 2. Alertes en temps réel (Escalation Alerts)
        // a) Restaurant sans réponse > 60s
        $unresponsiveStoreOrders = Order::with('store')
            ->where('status', 'PLACED')
            ->where('created_at', '<=', now()->subSeconds(60))
            ->latest()
            ->get();

        // b) Prête > 5 min sans livreur
        $unassignedReadyOrders = Order::with('store')
            ->where('status', 'READY')
            ->whereNull('courier_id')
            ->where('ready_at', '<=', now()->subMinutes(5))
            ->latest()
            ->get();

        // c) Livraison en retard > 35 min
        $delayedOrders = Order::with(['store', 'courier'])
            ->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP'])
            ->where('created_at', '<=', now()->subMinutes(35))
            ->latest()
            ->get();

        // d) Livreurs ayant dépassé le plafond de cash (150 TND)
        $cashLimitExceededCouriers = $couriers->filter(fn($c) => $c->isCashLimitExceeded());

        // e) Incidents de terrain ouverts
        $openIncidents = OrderIncident::with(['order.store', 'courier'])
            ->where('status', 'open')
            ->latest()
            ->get();

        // 3. Commandes par tranche horaire (aujourd'hui)
        $hourlyStats = [];
        $hoursRange = [10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22];
        $todayOrders = Order::whereDate('created_at', today())->get();
        $maxPerHour = 1;

        foreach ($hoursRange as $hour) {
            $count = $todayOrders->filter(fn($o) => (int) $o->created_at->format('H') === $hour)->count();
            if ($count > $maxPerHour) {
                $maxPerHour = $count;
            }
            $hourlyStats[] = [
                'hour' => $hour . ' h',
                'count' => $count,
            ];
        }

        // 4. Commandes actives en cours
        $activeOrders = Order::with(['store', 'user', 'courier'])
            ->whereIn('status', ['PLACED', 'ACCEPTED', 'READY', 'PICKED_UP'])
            ->latest()
            ->take(8)
            ->get();

        // 5. Statistiques globales & Performance (Section 26)
        $totalOrdersCount = Order::count();
        $newOrdersCount = Order::where('status', 'PLACED')->count();
        $activeOrdersCount = Order::whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP'])->count();
        $completedOrdersCount = Order::where('status', 'DELIVERED')->count();
        $cancelledOrdersCount = Order::whereIn('status', ['CANCELLED', 'REJECTED', 'FAILED'])->count();
        $cancellationRate = $totalOrdersCount > 0 ? round(($cancelledOrdersCount / $totalOrdersCount) * 100, 1) : 0;

        $registeredCustomersCount = User::where('role', 'customer')->count();
        $activeStoresCount = Store::where('is_open', true)->count();
        $availableCouriersCount = User::where('role', 'courier')
            ->where('status', 'active')
            ->whereHas('courierLocation', fn($q) => $q->where('is_online', true))
            ->count();

        $dailyRevenueMillimes = Order::where('status', 'DELIVERED')->whereDate('delivered_at', today())->sum('total_millimes');
        $monthlyRevenueMillimes = Order::where('status', 'DELIVERED')
            ->whereMonth('delivered_at', now()->month)
            ->whereYear('delivered_at', now()->year)
            ->sum('total_millimes');

        $deliveredWithTimes = Order::where('status', 'DELIVERED')->whereNotNull('accepted_at')->whereNotNull('ready_at')->get();
        $avgPrepMinutes = $deliveredWithTimes->isNotEmpty()
            ? (int) round($deliveredWithTimes->avg(fn($o) => $o->accepted_at->diffInMinutes($o->ready_at)))
            : 15;
        $deliveredAll = Order::where('status', 'DELIVERED')->whereNotNull('delivered_at')->get();
        $avgDeliveryMinutes = $deliveredAll->isNotEmpty()
            ? (int) round($deliveredAll->avg(fn($o) => $o->created_at->diffInMinutes($o->delivered_at)))
            : $medianDelayMinutes;

        $openComplaintsCount = CustomerComplaint::where('status', 'open')->count();

        $topStores = Store::withCount('orders')->orderByDesc('orders_count')->take(5)->get();
        $topProducts = OrderItem::selectRaw('product_name, SUM(quantity) as total_qty')
            ->groupBy('product_name')
            ->orderByDesc('total_qty')
            ->take(5)
            ->get();

        $promos = PromoCode::with('store')->latest()->take(10)->get();

        return view('ops.dashboard', compact(
            'deliveredToday',
            'acceptanceRate',
            'medianDelayMinutes',
            'uncollectedCashMillimes',
            'unresponsiveStoreOrders',
            'unassignedReadyOrders',
            'delayedOrders',
            'cashLimitExceededCouriers',
            'openIncidents',
            'hourlyStats',
            'maxPerHour',
            'activeOrders',
            'totalOrdersCount',
            'newOrdersCount',
            'activeOrdersCount',
            'completedOrdersCount',
            'cancelledOrdersCount',
            'cancellationRate',
            'registeredCustomersCount',
            'activeStoresCount',
            'availableCouriersCount',
            'dailyRevenueMillimes',
            'monthlyRevenueMillimes',
            'avgPrepMinutes',
            'avgDeliveryMinutes',
            'openComplaintsCount',
            'topStores',
            'topProducts',
            'promos'
        ));
    }

    /**
     * Recherche et liste des commandes
     */
    public function orders(Request $request)
    {
        $query = Order::with(['store.zone', 'user', 'courier']);

        if ($request->filled('q')) {
            $q = trim($request->input('q'));
            $query->where(function ($b) use ($q) {
                $b->where('ref', 'like', "%{$q}%")
                    ->orWhere('delivery_phone', 'like', "%{$q}%")
                    ->orWhere('delivery_landmark', 'like', "%{$q}%")
                    ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$q}%"))
                    ->orWhereHas('store', fn($s) => $s->where('name', 'like', "%{$q}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('store_id')) {
            $query->where('store_id', $request->input('store_id'));
        }

        if ($request->filled('zone_id')) {
            $query->where('zone_id', $request->input('zone_id'));
        }

        $orders = $query->latest()->paginate(15)->withQueryString();
        $stores = Store::orderBy('name')->get();
        $zones = Zone::orderBy('name')->get();

        return view('ops.orders', compact('orders', 'stores', 'zones'));
    }

    /**
     * Détail d'une commande & centre d'intervention
     */
    public function orderShow($id)
    {
        $order = Order::with(['store.zone', 'user', 'courier.courierLocation', 'items.product', 'incidents.courier', 'histories.actor', 'histories.courier', 'cancelledBy'])
            ->where('id', $id)
            ->orWhere('ref', $id)
            ->firstOrFail();

        $couriers = User::where('role', 'courier')
            ->where('status', 'active')
            ->with(['courierLocation', 'courierApplication.zone', 'assignedOrders' => fn($q) => $q->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP'])])
            ->get()
            ->sortBy(function ($c) use ($order) {
                $dist = $order->store?->distanceKmFrom(
                    $c->courierLocation?->latitude ? (float) $c->courierLocation->latitude : null,
                    $c->courierLocation?->longitude ? (float) $c->courierLocation->longitude : null
                ) ?? 999;
                $rank = $c->courierAvailabilityMeta($order->store?->zone_id)['rank'];
                return sprintf('%d-%07.2f-%s', $rank, $dist, mb_strtolower($c->name));
            })->values();

        return view('ops.order-show', compact('order', 'couriers'));
    }

    /**
     * Affecter manuellement un livreur à une commande
     */
    public function assignCourier(Request $request, Order $order)
    {
        $validated = $request->validate([
            'courier_id' => 'required|exists:users,id',
        ]);

        $courier = User::where('role', 'courier')->findOrFail($validated['courier_id']);
        $previousStatus = $order->delivery_status ?? $order->status;

        $order->update([
            'courier_id' => $courier->id,
            'status' => $order->status === 'PLACED' ? 'ACCEPTED' : $order->status,
            'delivery_status' => 'PENDING_COURIER',
            'accepted_at' => $order->accepted_at ?? now(),
            'courier_assigned_at' => now(),
        ]);

        $order->recordHistory(
            'courier_assigned',
            "Livreur {$courier->name} affecté manuellement à la commande #{$order->ref} par l'administration.",
            auth()->user(),
            $previousStatus,
            'PENDING_COURIER',
            $courier->id
        );

        PortalNotification::notify(
            'courier',
            'courier_assigned',
            "🛵 Mission #{$order->ref} (Ops)",
            "L'équipe Ops vous a affecté la commande #{$order->ref} chez {$order->store?->name}.",
            $courier->id,
            $order->store_id,
            $order->id
        );

        return back()->with('success', "Commande #{$order->ref} assignée à {$courier->name} avec succès.");
    }

    /**
     * Forcer manuellement le statut d'une commande
     */
    public function updateStatus(Request $request, Order $order)
    {
        $validated = $request->validate([
            'status' => 'required|in:PLACED,ACCEPTED,READY,PICKED_UP,DELIVERED,CANCELLED',
            'reason' => 'nullable|string',
        ]);

        $previousStatus = $order->status;
        $status = $validated['status'];
        $updates = ['status' => $status];

        if ($status === 'ACCEPTED' && !$order->accepted_at) {
            $updates['accepted_at'] = now();
        } elseif ($status === 'READY' && !$order->ready_at) {
            $updates['ready_at'] = now();
        } elseif ($status === 'PICKED_UP' && !$order->picked_up_at) {
            $updates['picked_up_at'] = now();
            $updates['delivery_status'] = 'PICKED_UP';
        } elseif ($status === 'DELIVERED' && !$order->delivered_at) {
            $updates['delivered_at'] = now();
            $updates['delivery_status'] = 'DELIVERED';
            $updates['payment_status'] = 'paid';
        } elseif ($status === 'CANCELLED') {
            $updates['rejection_reason'] = $validated['reason'] ?? 'Annulée manuellement par Ops';
            $updates['cancellation_reason'] = $validated['reason'] ?? 'Annulée manuellement par Ops';
            $updates['cancelled_at'] = now();
            $updates['cancelled_by'] = auth()->id();
            $updates['delivery_status'] = null;
        }

        $order->update($updates);

        $order->recordHistory(
            'ops_status_override',
            "Statut modifié par l'administration Ops : {$previousStatus} → {$status}" . (!empty($validated['reason']) ? " ({$validated['reason']})" : ''),
            auth()->user(),
            $previousStatus,
            $status,
            $order->courier_id
        );

        return back()->with('success', "Statut de la commande #{$order->ref} mis à jour : {$order->statusLabel()}.");
    }

    /**
     * Annulation ou remboursement d'une commande par Ops
     */
    public function cancelOrRefund(Request $request, Order $order)
    {
        $validated = $request->validate([
            'reason' => 'required|string',
            'amount' => 'nullable|numeric',
        ]);

        $reason = $validated['reason'];
        if (!empty($validated['amount'])) {
            $reason .= " (Remboursement accordé : " . number_format($validated['amount'], 3, ',', ' ') . " TND)";
        }

        $previousStatus = $order->status;
        $previousCourierId = $order->courier_id;

        $order->update([
            'status' => 'CANCELLED',
            'delivery_status' => null,
            'courier_id' => null,
            'rejection_reason' => $reason,
            'cancellation_reason' => $reason,
            'cancelled_at' => now(),
            'cancelled_by' => auth()->id(),
        ]);

        $order->recordHistory(
            'order_cancelled',
            "Commande #{$order->ref} annulée par l'administration Ops ({$reason}).",
            auth()->user(),
            $previousStatus,
            'CANCELLED',
            $previousCourierId,
            ['reason' => $reason]
        );

        if ($order->user_id) {
            PortalNotification::notify(
                'customer',
                'order_cancelled',
                "❌ Commande #{$order->ref} annulée",
                "Motif : {$reason}",
                $order->user_id,
                $order->store_id,
                $order->id
            );
        }

        return back()->with('success', "Commande #{$order->ref} annulée. Motif enregistré : {$reason}");
    }

    /**
     * Vue Dispatch & Carte en temps réel
     */
    public function dispatch()
    {
        $ordersToAssign = Order::with(['store.zone', 'user'])
            ->whereIn('status', ['PLACED', 'ACCEPTED'])
            ->whereNull('courier_id')
            ->latest()
            ->get();

        $activeDeliveries = Order::with(['store.zone', 'user', 'courier.courierLocation'])
            ->whereNotNull('courier_id')
            ->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP'])
            ->latest()
            ->get();

        $couriers = User::where('role', 'courier')
            ->with([
                'courierLocation',
                'assignedOrders' => function ($q) {
                    $q->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP']);
                }
            ])
            ->get();

        return view('ops.dispatch', compact('ordersToAssign', 'activeDeliveries', 'couriers'));
    }

    /**
     * API JSON appelée toutes les 4-5s par la carte Admin
     */
    public function liveData()
    {
        // 1. Tous les livreurs avec leur dernière position GPS
        $couriers = User::where('role', 'courier')
            ->with('courierLocation')
            ->get()
            ->map(function ($courier) {
                $loc = $courier->courierLocation;
                $activeCount = Order::where('courier_id', $courier->id)
                    ->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP'])
                    ->count();

                return [
                    'id' => $courier->id,
                    'name' => $courier->name,
                    'phone' => $courier->phone,
                    'active_orders' => $activeCount,
                    'battery' => $loc?->battery ?? 85,
                    'speed' => $loc?->speed ?? 0,
                    'heading' => $loc?->heading ?? 0,
                    'is_online' => $loc?->is_online ?? true,
                    'lat' => $loc?->latitude ?? 36.6191,
                    'lng' => $loc?->longitude ?? 10.5012,
                    'last_ping' => $loc?->last_ping_at?->diffForHumans() ?? 'Récemment',
                ];
            });

        // 2. Toutes les livraisons en cours avec le temps écoulé en temps réel
        $orders = Order::with(['store.zone', 'courier.courierLocation'])
            ->whereIn('status', ['PLACED', 'ACCEPTED', 'READY', 'PICKED_UP'])
            ->latest()
            ->get()
            ->map(function ($order) {
                $elapsedMinutes = $order->created_at->diffInMinutes(now());
                $transitMinutes = $order->picked_up_at ? $order->picked_up_at->diffInMinutes(now()) : null;

                return [
                    'id' => $order->id,
                    'ref' => $order->ref,
                    'status' => $order->status,
                    'status_label' => $order->statusLabel(),
                    'status_badge' => $order->statusBadgeType(),
                    'created_at_time' => $order->created_at->format('H:i'),
                    'elapsed_minutes' => $elapsedMinutes,
                    'transit_minutes' => $transitMinutes,
                    'total_tnd' => Money::tnd($order->total_millimes),
                    'store' => [
                        'name' => $order->store->name,
                        'lat' => (float) ($order->store->latitude ?? 36.6175),
                        'lng' => (float) ($order->store->longitude ?? 10.4990),
                    ],
                    'customer' => [
                        'city' => $order->delivery_city,
                        'landmark' => $order->delivery_landmark,
                        'lat' => (float) ($order->delivery_lat ?? 36.6191),
                        'lng' => (float) ($order->delivery_lng ?? 10.5012),
                    ],
                    'courier' => $order->courier ? [
                        'id' => $order->courier->id,
                        'name' => $order->courier->name,
                        'lat' => (float) ($order->courier->courierLocation?->latitude ?? 36.6185),
                        'lng' => (float) ($order->courier->courierLocation?->longitude ?? 10.5020),
                    ] : null,
                ];
            });

        return response()->json([
            'timestamp' => now()->toIso8601String(),
            'couriers' => $couriers,
            'orders' => $orders,
        ]);
    }

    /**
     * Gestion et supervision des livreurs, candidatures & remises de cash
     */
    public function couriers()
    {
        $couriers = User::where('role', 'courier')
            ->where('status', 'active')
            ->with(['courierLocation'])
            ->get();

        $pendingApplications = CourierApplication::with(['zone', 'user'])
            ->where('status', 'pending')
            ->latest()
            ->get();

        $reviewedApplications = CourierApplication::with(['zone', 'user', 'reviewer'])
            ->whereIn('status', ['approved', 'rejected'])
            ->latest()
            ->take(10)
            ->get();

        $pendingDrops = CourierCashDrop::where('status', 'pending')
            ->with('courier')
            ->latest()
            ->get();

        $validatedDrops = CourierCashDrop::where('status', 'validated')
            ->with(['courier', 'validator'])
            ->latest()
            ->take(10)
            ->get();

        $zones = Zone::all();

        return view('ops.couriers', compact('couriers', 'pendingApplications', 'reviewedApplications', 'pendingDrops', 'validatedDrops', 'zones'));
    }

    /**
     * Formulaire de création directe d'un livreur
     */
    public function courierCreate()
    {
        $zones = Zone::all();
        return view('ops.courier-create', compact('zones'));
    }

    /**
     * Ajouter directement un livreur depuis la console Admin
     */
    public function courierStore(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'phone' => 'required|string|min:8|max:20',
            'email' => 'required|email|max:100|unique:users,email',
            'password' => 'required|string|min:6',
            'zone_id' => 'required|exists:zones,id',
            'vehicle_type' => 'required|in:scooter,moto,voiture,velo',
            'cin_number' => 'nullable|string|max:20',
        ], [
            'name.required' => 'Le nom du livreur est obligatoire.',
            'phone.required' => 'Le téléphone est obligatoire.',
            'email.required' => 'L\'adresse email est obligatoire.',
            'email.unique' => 'Cet email est déjà associé à un compte.',
            'password.required' => 'Le mot de passe est obligatoire.',
            'password.min' => 'Le mot de passe doit comporter au moins 6 caractères.',
            'zone_id.required' => 'Veuillez sélectionner la zone de livraison.',
            'vehicle_type.required' => 'Veuillez sélectionner le moyen de transport.',
        ]);

        $digits = preg_replace('/\D/', '', $validated['phone']);
        $normalizedPhone = str_starts_with($digits, '216')
            ? '+' . $digits
            : '+216' . ltrim($digits, '0');

        if (User::whereIn('phone', array_unique([$validated['phone'], $digits, $normalizedPhone]))->exists()) {
            return back()->withInput()->withErrors([
                'phone' => 'Ce numéro de téléphone est déjà utilisé par un autre compte.',
            ]);
        }

        $zone = Zone::find($validated['zone_id']);

        // 1. Création de l'utilisateur actif
        $user = User::create([
            'name' => $validated['name'],
            'phone' => $normalizedPhone,
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'courier',
            'status' => 'active',
        ]);

        // 2. Initialiser sa position GPS dans sa zone
        CourierLocation::create([
            'user_id' => $user->id,
            'latitude' => $zone?->latitude ?? 36.6175,
            'longitude' => $zone?->longitude ?? 10.4990,
            'heading' => 0,
            'speed' => 0,
            'battery' => 100,
            'is_online' => false,
            'last_ping_at' => now(),
        ]);

        // 3. Fiche de suivi administrative
        CourierApplication::create([
            'user_id' => $user->id,
            'zone_id' => $zone?->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'vehicle_type' => $validated['vehicle_type'],
            'cin_number' => $validated['cin_number'] ?? null,
            'status' => 'approved',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        return back()->with('success', "Livreur « {$user->name} » ajouté ! Identifiant : {$user->phone} (ou {$user->email}) | Mot de passe : {$validated['password']}");
    }

    /**
     * Valider et activer une candidature de livreur avec mot de passe de connexion
     */
    public function approveCourierApplication(Request $request, CourierApplication $application)
    {
        $validated = $request->validate([
            'password' => 'nullable|string|min:6|max:100',
        ], [
            'password.min' => 'Le mot de passe initial du livreur doit comporter au moins 6 caractères.',
        ]);

        $plainPassword = trim((string) ($validated['password'] ?? ''));
        if ($plainPassword === '') {
            $plainPassword = 'livreur123';
        }

        // 1. Récupérer ou créer l'utilisateur Livreur
        $user = $application->user;
        if (!$user) {
            $digits = preg_replace('/\D/', '', $application->phone);
            $normalizedPhone = str_starts_with($digits, '216')
                ? '+' . $digits
                : '+216' . ltrim($digits, '0');
            $user = User::whereIn('phone', array_unique([$application->phone, $digits, $normalizedPhone]))->first();
        }

        if (!$user) {
            $digits = preg_replace('/\D/', '', $application->phone);
            $user = User::create([
                'name' => $application->name,
                'phone' => $application->phone,
                'email' => $application->email ?: ("livreur_{$digits}@fromdarna.tn"),
                'password' => Hash::make($plainPassword),
                'role' => 'courier',
                'status' => 'active',
            ]);
        } else {
            $updates = [
                'name' => $application->name,
                'role' => 'courier',
                'status' => 'active',
            ];
            if (empty($user->password) || !empty($validated['password'])) {
                $updates['password'] = Hash::make($plainPassword);
            }
            $user->update($updates);
        }

        // 2. Mettre à jour la candidature
        $application->update([
            'status' => 'approved',
            'user_id' => $user->id,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        // 3. Initialiser la géolocalisation du livreur dans sa zone
        CourierLocation::firstOrCreate(
            ['user_id' => $user->id],
            [
                'latitude' => $application->zone?->latitude ?? 36.6175,
                'longitude' => $application->zone?->longitude ?? 10.4990,
                'heading' => 0,
                'speed' => 0,
                'battery' => 100,
                'is_online' => false,
                'last_ping_at' => now(),
            ]
        );

        return back()->with('success', "Candidature de {$application->name} acceptée ! Identifiant : {$user->phone} (ou {$user->email}) | Mot de passe : {$plainPassword}");
    }

    /**
     * Définir ou réinitialiser le mot de passe d'un livreur depuis la console Admin
     */
    public function updateCourierPassword(Request $request, User $user)
    {
        if ($user->role !== 'courier') {
            return back()->withErrors(['password' => 'Cet utilisateur n\'est pas un livreur.']);
        }

        $validated = $request->validate([
            'password' => 'required|string|min:6|max:100',
        ], [
            'password.required' => 'Veuillez saisir un nouveau mot de passe.',
            'password.min' => 'Le mot de passe doit contenir au moins 6 caractères.',
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', "Mot de passe de « {$user->name} » mis à jour ({$user->phone} | Mot de passe : {$validated['password']}).");
    }

    /**
     * Rejeter une candidature de livreur
     */
    public function rejectCourierApplication(Request $request, CourierApplication $application)
    {
        $reason = $request->input('reason', 'Dossier non retenu par l\'administration');

        $application->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        if ($application->user) {
            $application->user->update([
                'status' => 'suspended',
            ]);
        }

        return back()->with('info', "Candidature de {$application->name} rejetée.");
    }

    /**
     * Valider une remise d'espèces au QG
     */
    public function validateCashDrop(Request $request, CourierCashDrop $drop)
    {
        $drop->update([
            'status' => 'validated',
            'validated_by' => auth()->id() ?? 1,
            'validated_at' => now(),
        ]);

        return back()->with('success', "Remise #{$drop->reference} de " . Money::tnd($drop->amount_millimes) . " validée avec succès.");
    }

    /**
     * Clients & Incidents signalés
     */
    public function customers(Request $request)
    {
        $customers = User::where('role', 'customer')
            ->withCount('orders')
            ->latest()
            ->paginate(15);

        $incidents = OrderIncident::with(['order.store', 'courier'])
            ->latest()
            ->paginate(15);

        $complaints = CustomerComplaint::with(['order.store', 'user', 'resolver'])
            ->latest()
            ->paginate(15, ['*'], 'complaints_page');

        return view('ops.customers', compact('customers', 'incidents', 'complaints'));
    }

    /**
     * Traiter une réclamation client (réponse + remboursement éventuel)
     */
    public function resolveComplaint(Request $request, CustomerComplaint $complaint)
    {
        $validated = $request->validate([
            'status'         => 'required|in:in_review,resolved,refunded',
            'admin_response' => 'required|string|min:3|max:1500',
            'refund_tnd'     => 'nullable|numeric|min:0',
        ]);

        $refundMillimes = !empty($validated['refund_tnd']) ? Money::parseToMillimes($validated['refund_tnd']) : 0;

        $complaint->update([
            'status'          => $validated['status'],
            'admin_response'  => $validated['admin_response'],
            'refund_millimes' => $refundMillimes,
            'resolved_by'     => auth()->id(),
            'resolved_at'     => now(),
        ]);

        if ($validated['status'] === 'refunded' && $complaint->order) {
            $complaint->order->update(['payment_status' => 'refunded']);
        }

        if ($complaint->order) {
            $complaint->order->recordHistory(
                'complaint_resolved',
                "Réclamation #{$complaint->id} traitée par Ops ({$validated['status']}) : {$validated['admin_response']}" . ($refundMillimes > 0 ? ' · Remboursement : ' . Money::tnd($refundMillimes) : ''),
                auth()->user()
            );
        }

        if ($complaint->user_id) {
            PortalNotification::notify(
                'customer',
                'complaint_update',
                "📩 Réponse à votre réclamation #{$complaint->id}",
                $validated['admin_response'] . ($refundMillimes > 0 ? ' · Remboursement : ' . Money::tnd($refundMillimes) : ''),
                $complaint->user_id,
                null,
                $complaint->order_id
            );
        }

        return back()->with('success', "Réclamation #{$complaint->id} mise à jour et client notifié.");
    }

    /**
     * Créer un code promo global ou ciblé depuis la console Admin
     */
    public function storePromoCode(Request $request)
    {
        $validated = $request->validate([
            'code'             => 'required|string|max:40|unique:promo_codes,code',
            'store_id'         => 'nullable|exists:stores,id',
            'type'             => 'required|in:percent,fixed,free_delivery',
            'value'            => 'required|numeric|min:0',
            'min_order_tnd'    => 'nullable|numeric|min:0',
            'max_uses'         => 'nullable|integer|min:1',
            'first_order_only' => 'nullable|boolean',
            'ends_at'          => 'nullable|date',
        ]);

        $val = $validated['type'] === 'fixed'
            ? Money::parseToMillimes($validated['value'])
            : (int) $validated['value'];

        PromoCode::create([
            'code'               => strtoupper(trim($validated['code'])),
            'store_id'           => !empty($validated['store_id']) ? $validated['store_id'] : null,
            'type'               => $validated['type'],
            'value'              => $val,
            'min_order_millimes' => isset($validated['min_order_tnd']) ? Money::parseToMillimes($validated['min_order_tnd']) : 0,
            'max_uses'           => $validated['max_uses'] ?? null,
            'first_order_only'   => $request->boolean('first_order_only'),
            'ends_at'            => $validated['ends_at'] ?? null,
            'is_active'          => true,
            'created_by'         => auth()->id(),
        ]);

        return back()->with('success', 'Code promo « ' . strtoupper(trim($validated['code'])) . ' » créé avec succès !');
    }

    public function togglePromoCode(PromoCode $promo)
    {
        $promo->update(['is_active' => !$promo->is_active]);
        return back()->with('success', "Code promo « {$promo->code} » " . ($promo->is_active ? 'activé' : 'désactivé') . '.');
    }

    /**
     * Export CSV compatible Excel de toutes les commandes et statistiques
     */
    public function exportReport()
    {
        $orders = Order::with(['store', 'user', 'courier'])->latest()->get();
        $filename = 'fromdarna_rapport_' . now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($orders) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM pour Excel
            fputcsv($out, ['Ref', 'Date', 'Restaurant', 'Client', 'Livreur', 'Mode', 'Paiement', 'Statut', 'Sous-total (TND)', 'Livraison (TND)', 'Remise (TND)', 'Total (TND)'], ';');
            foreach ($orders as $o) {
                fputcsv($out, [
                    $o->ref,
                    $o->created_at->format('Y-m-d H:i'),
                    $o->store?->name ?? '-',
                    $o->user?->name ?? 'Client',
                    $o->courier?->name ?? 'Non assigné',
                    $o->fulfillment_type ?? 'immediate',
                    strtoupper($o->payment_method) . ' (' . $o->payment_status . ')',
                    $o->statusLabel(),
                    number_format($o->subtotal_millimes / 1000, 3, '.', ''),
                    number_format($o->delivery_fee_millimes / 1000, 3, '.', ''),
                    number_format(($o->discount_millimes ?? 0) / 1000, 3, '.', ''),
                    number_format($o->total_millimes / 1000, 3, '.', ''),
                ], ';');
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Résoudre un incident signalé par un livreur
     */
    public function resolveIncident(Request $request, OrderIncident $incident)
    {
        $validated = $request->validate([
            'resolution_notes' => 'required|string|min:3',
        ]);

        $incident->update([
            'status' => 'resolved',
            'resolution_notes' => $validated['resolution_notes'],
        ]);

        if ($incident->order) {
            $incident->order->recordHistory(
                'incident_resolved',
                "Incident #{$incident->id} résolu par l'administration Ops : {$validated['resolution_notes']}",
                auth()->user(),
                null,
                null,
                $incident->courier_id
            );
        }

        return back()->with('success', "Incident #{$incident->id} marqué comme résolu.");
    }

    /**
     * Liste des restaurants partenaires & état opérationnel
     */
    public function restaurants()
    {
        $stores = Store::with(['zone', 'products'])->get();
        return view('ops.stores', compact('stores'));
    }

    /**
     * Formulaire d'ajout d'un nouveau restaurant
     */
    public function storeCreate()
    {
        $zones = Zone::all();
        return view('ops.store-create', compact('zones'));
    }

    /**
     * Enregistrer un nouveau restaurant
     */
    public function storeStore(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'zone_id' => 'required|exists:zones,id',
            'kind' => 'required|string|max:100',
            'emoji' => 'nullable|string|max:10',
            'commission_percent' => 'nullable|numeric|min:0|max:50',
            'commission_bps' => 'nullable|integer|min:0|max:5000',
            'avg_prep_minutes' => 'required|integer|min:5|max:120',
            'min_order_millimes' => 'nullable|integer|min:0',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'is_open' => 'nullable|boolean',
            // Compte gérant partenaire
            'manager_name' => 'nullable|string|max:100',
            'manager_email' => 'nullable|email|max:100',
            'manager_password' => 'nullable|string|min:6',
            'manager_phone' => 'nullable|string|max:20',
        ]);

        $commBps = isset($validated['commission_percent'])
            ? (int) round(((float) $validated['commission_percent']) * 100)
            : ($validated['commission_bps'] ?? 1200);

        $baseSlug = Str::slug($validated['name']);
        $slug = $baseSlug;
        $i = 1;
        while (Store::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $i++;
        }

        // Créer ou rattacher le compte utilisateur gérant si un email est fourni
        $partnerUserId = null;
        if (!empty($validated['manager_email'])) {
            $user = User::where('email', $validated['manager_email'])->first();
            if ($user) {
                $user->update([
                    'role' => 'partner_owner',
                    'status' => 'active',
                ]);
                if (!empty($validated['manager_password'])) {
                    $user->update(['password' => Hash::make($validated['manager_password'])]);
                }
                $partnerUserId = $user->id;
            } else {
                $createdPartner = User::create([
                    'name' => $validated['manager_name'] ?: $validated['name'],
                    'email' => $validated['manager_email'],
                    'phone' => $validated['manager_phone'] ?? $validated['phone'] ?? null,
                    'password' => Hash::make($validated['manager_password'] ?? 'fromdarna123'),
                    'role' => 'partner_owner',
                    'status' => 'active',
                ]);
                $partnerUserId = $createdPartner->id;
            }
        }

        $store = Store::create([
            'user_id' => $partnerUserId,
            'name' => $validated['name'],
            'slug' => $slug,
            'zone_id' => $validated['zone_id'],
            'kind' => $validated['kind'],
            'emoji' => $validated['emoji'] ?? '🍽️',
            'commission_bps' => $commBps,
            'avg_prep_minutes' => $validated['avg_prep_minutes'],
            'min_order_millimes' => $validated['min_order_millimes'] ?? 10000,
            'phone' => $validated['phone'] ?? '+216 72 000 000',
            'address' => $validated['address'] ?? 'Centre-ville',
            'latitude' => $validated['latitude'] ?? 36.6175,
            'longitude' => $validated['longitude'] ?? 10.4990,
            'is_open' => $request->boolean('is_open'),
        ]);

        // Créer une première catégorie par défaut
        Category::create([
            'store_id' => $store->id,
            'name' => 'Plats Principaux',
            'sort_order' => 1,
        ]);

        return redirect()->route('ops.stores.edit', $store->id)->with('success', "Restaurant « {$store->name} » créé avec succès. Vous pouvez maintenant enrichir son menu !");
    }

    /**
     * Édition d'un restaurant (commission, prep, statut, horaires, catégories et produits)
     */
    public function storeEdit($id)
    {
        $store = Store::with(['zone', 'categories.products'])->findOrFail($id);
        $zones = Zone::all();
        return view('ops.store-edit', compact('store', 'zones'));
    }

    /**
     * Sauvegarde des modifications restaurant
     */
    public function storeUpdate(Request $request, $id)
    {
        $store = Store::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'kind' => 'nullable|string|max:100',
            'emoji' => 'nullable|string|max:10',
            'commission_percent' => 'nullable|numeric|min:0|max:50',
            'commission_bps' => 'nullable|integer|min:0|max:5000',
            'avg_prep_minutes' => 'required|integer|min:5|max:120',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'zone_id' => 'required|exists:zones,id',
            'is_open' => 'nullable|boolean',
        ]);

        $commBps = isset($validated['commission_percent'])
            ? (int) round(((float) $validated['commission_percent']) * 100)
            : ($validated['commission_bps'] ?? $store->commission_bps ?? 1200);

        $store->update([
            'name' => $validated['name'],
            'kind' => $validated['kind'] ?? $store->kind,
            'emoji' => $validated['emoji'] ?? $store->emoji,
            'commission_bps' => $commBps,
            'avg_prep_minutes' => $validated['avg_prep_minutes'],
            'phone' => $validated['phone'],
            'address' => $validated['address'],
            'latitude' => $validated['latitude'] ?? $store->latitude,
            'longitude' => $validated['longitude'] ?? $store->longitude,
            'zone_id' => $validated['zone_id'],
            'is_open' => $request->boolean('is_open'),
        ]);

        return back()->with('success', "Restaurant « {$store->name} » mis à jour avec succès.");
    }

    /**
     * Basculer l'ouverture d'un restaurant
     */
    public function storeToggleStatus($id)
    {
        $store = Store::findOrFail($id);
        $store->update(['is_open' => !$store->is_open]);
        $status = $store->is_open ? 'activé (ouvert)' : 'désactivé (fermé)';
        return back()->with('success', "Le restaurant {$store->name} est maintenant {$status}.");
    }

    /**
     * Supprimer un restaurant
     */
    public function storeDestroy($id)
    {
        $store = Store::findOrFail($id);
        $name = $store->name;

        $productIds = $store->products()->pluck('products.id');
        \App\Models\CartItem::whereIn('product_id', $productIds)->delete();

        // Supprimer catégories et produits associés
        foreach ($store->categories as $category) {
            foreach ($category->products as $p) {
                $p->options()->delete();
                $p->delete();
            }
            $category->delete();
        }

        // Supprimer commandes et incidents associés s'il s'agit d'un magasin de test
        foreach ($store->orders as $order) {
            $order->items()->delete();
            $order->incidents()->delete();
            $order->delete();
        }

        $store->delete();

        return redirect()->route('ops.stores')->with('success', "Le restaurant « {$name} » et son menu ont été supprimés.");
    }

    /**
     * Ajouter une catégorie au menu du restaurant
     */
    public function categoryStore(Request $request, $id)
    {
        $store = Store::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:80',
        ]);

        $order = Category::where('store_id', $store->id)->count() + 1;

        Category::create([
            'store_id' => $store->id,
            'name' => $validated['name'],
            'sort_order' => $order,
        ]);

        return back()->with('success', "Catégorie « {$validated['name']} » ajoutée au menu.");
    }

    /**
     * Supprimer une catégorie et ses produits
     */
    public function categoryDestroy(Category $category)
    {
        $name = $category->name;
        $category->products()->delete();
        $category->delete();

        return back()->with('success', "Catégorie « {$name} » et ses produits ont été supprimés.");
    }

    /**
     * Ajouter un produit/plat au menu du restaurant
     */
    public function productStore(Request $request, $id)
    {
        $store = Store::findOrFail($id);

        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'price_tnd' => 'required|numeric|min:0.1',
            'is_available' => 'nullable|boolean',
        ]);

        $priceMillimes = Money::parseToMillimes($validated['price_tnd']);
        $sort = Product::where('category_id', $validated['category_id'])->count() + 1;

        Product::create([
            'category_id' => $validated['category_id'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'price_millimes' => $priceMillimes,
            'is_available' => $request->boolean('is_available', true),
            'sort_order' => $sort,
        ]);

        return back()->with('success', "Plat « {$validated['name']} » ajouté avec succès au menu (" . Money::tnd($priceMillimes) . ").");
    }

    /**
     * Modifier un plat du menu
     */
    public function productUpdate(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'category_id' => 'required|exists:categories,id',
            'description' => 'nullable|string|max:255',
            'price_tnd' => 'required|numeric|min:0.1',
            'is_available' => 'nullable|boolean',
        ]);

        $priceMillimes = Money::parseToMillimes($validated['price_tnd']);

        $product->update([
            'name' => $validated['name'],
            'category_id' => $validated['category_id'],
            'description' => $validated['description'] ?? null,
            'price_millimes' => $priceMillimes,
            'is_available' => $request->boolean('is_available'),
        ]);

        return back()->with('success', "Plat « {$product->name} » mis à jour avec succès (" . Money::tnd($priceMillimes) . ").");
    }

    /**
     * Basculer la disponibilité d'un plat (En stock / En rupture)
     */
    public function productToggle(Product $product)
    {
        $product->update(['is_available' => !$product->is_available]);
        $status = $product->is_available ? 'disponible en commande' : 'marqué en rupture de stock';
        return back()->with('success', "Le plat « {$product->name} » est maintenant {$status}.");
    }

    /**
     * Supprimer un plat du menu
     */
    public function productDestroy(Product $product)
    {
        $name = $product->name;
        \App\Models\CartItem::where('product_id', $product->id)->delete();
        $product->options()->delete();
        $product->delete();

        return back()->with('success', "Le plat « {$name} » a été retiré du menu.");
    }

    /**
     * Zones de livraison & paramétrage tarifaire
     */
    public function zones()
    {
        $zones = Zone::withCount('stores')->get();
        return view('ops.zones', compact('zones'));
    }

    /**
     * Basculer l'activation d'une zone
     */
    public function zoneToggleStatus(Zone $zone)
    {
        $zone->update(['is_active' => !$zone->is_active]);
        $state = $zone->is_active ? 'activée' : 'suspendue';
        return back()->with('success', "La zone {$zone->name} est maintenant {$state}.");
    }

    /**
     * Gestion des versements et règlements partenaires
     */
    public function payouts()
    {
        $stores = Store::with('zone')->get()->map(function ($store) {
            $delivered = Order::where('store_id', $store->id)
                ->where('status', 'DELIVERED')
                ->get();

            $sales = $delivered->sum('subtotal_millimes');
            $commRate = ($store->commission_bps ?? 1200) / 10000;
            $comm = (int) round($sales * $commRate);
            $net = $sales - $comm;

            return [
                'store' => $store,
                'count' => $delivered->count(),
                'sales' => $sales,
                'commission' => $comm,
                'net' => $net,
                'status' => $net > 0 ? 'À verser' : 'Réglé',
            ];
        });

        $cashDrops = CourierCashDrop::with(['courier', 'validator'])
            ->latest()
            ->take(15)
            ->get();

        return view('ops.payouts', compact('stores', 'cashDrops'));
    }

    /**
     * Annuaire des utilisateurs et attribution des rôles
     */
    public function users(Request $request)
    {
        $query = User::withCount(['orders', 'assignedOrders']);

        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }

        if ($request->filled('q')) {
            $q = trim($request->input('q'));
            $query->where(function ($b) use ($q) {
                $b->where('name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
            });
        }

        $users = $query->latest()->paginate(20)->withQueryString();

        return view('ops.users', compact('users'));
    }

    /**
     * Modifier le rôle et les autorisations d'un utilisateur
     */
    public function updateUserRole(Request $request, User $user)
    {
        $validated = $request->validate([
            'role' => 'required|in:customer,courier,partner_owner,partner_staff,ops,admin,finance',
        ]);

        $oldRole = $user->role;
        $user->update(['role' => $validated['role']]);

        return back()->with('success', "Le rôle de {$user->name} a été mis à jour : {$oldRole} ➔ {$user->role}.");
    }

    /**
     * Supprimer un compte utilisateur de la plateforme
     */
    public function userDestroy(User $user)
    {
        if (auth()->id() === $user->id) {
            return back()->with('error', "Vous ne pouvez pas supprimer votre propre compte administrateur actuellement connecté.");
        }

        $name = $user->name;
        $user->delete();

        return back()->with('success', "Le compte de « {$name} » a été supprimé définitivement.");
    }

    /**
     * Mettre à jour les tarifs et paramètres d'une zone
     */
    public function zoneUpdate(Request $request, Zone $zone)
    {
        $validated = $request->validate([
            'delivery_fee_tnd' => 'required|numeric|min:0',
            'estimated_delivery_minutes' => 'required|integer|min:5|max:120',
        ]);

        $zone->update([
            'delivery_fee_millimes' => (int) round($validated['delivery_fee_tnd'] * 1000),
            'estimated_delivery_minutes' => $validated['estimated_delivery_minutes'],
        ]);

        return back()->with('success', "Tarif et délai de la zone {$zone->name} mis à jour avec succès.");
    }

    /**
     * Journal d'audit chronologique
     */
    public function audit()
    {
        $orders = Order::with(['store', 'user', 'courier'])
            ->latest()
            ->take(15)
            ->get()
            ->map(function ($o) {
                return [
                    'date' => $o->updated_at->format('d/m/Y H:i'),
                    'author' => $o->courier?->name ?? ($o->user?->name ?? 'Système'),
                    'action' => 'Transition statut ' . $o->statusLabel(),
                    'object' => '#' . $o->ref . ' · ' . $o->store->name,
                ];
            });

        $drops = CourierCashDrop::with(['courier', 'validator'])
            ->latest()
            ->take(10)
            ->get()
            ->map(function ($d) {
                return [
                    'date' => $d->created_at->format('d/m/Y H:i'),
                    'author' => $d->validator?->name ?? $d->courier?->name ?? 'Ops QG',
                    'action' => 'Dépôt cash physique (' . Money::tnd($d->amount_millimes) . ')',
                    'object' => $d->reference . ' · ' . ($d->courier?->name ?? 'Livreur'),
                ];
            });

        $incidents = OrderIncident::with(['order', 'courier'])
            ->latest()
            ->take(10)
            ->get()
            ->map(function ($inc) {
                return [
                    'date' => $inc->created_at->format('d/m/Y H:i'),
                    'author' => $inc->courier?->name ?? 'Livreur',
                    'action' => 'Signalement incident: ' . ucfirst(str_replace('_', ' ', $inc->type)),
                    'object' => '#' . ($inc->order?->ref ?? $inc->order_id),
                ];
            });

        $events = $orders->concat($drops)->concat($incidents)->sortByDesc('date')->values();

        return view('ops.audit', compact('events'));
    }

    public function ledger()
    {
        $couriers = User::where('role', 'courier')->get();
        $fleetCash = $couriers->sum(fn($c) => $c->getHeldCashMillimes());
        $hqCash = CourierCashDrop::where('status', 'validated')->sum('amount_millimes');

        $deliveredOrders = Order::where('status', 'DELIVERED')->with(['store', 'courier'])->latest()->get();
        $deliveredCount = $deliveredOrders->count();
        $couriersDue = $deliveredCount * 2500; // 2.500 TND par course

        $totalSubtotal = $deliveredOrders->sum('subtotal_millimes');
        $restaurantsDue = (int) round($totalSubtotal * 0.88); // 88% net après commission standard 12%

        // Génération dynamique des écritures comptables réelles en partie double
        $lines = [];
        $lineNum = 1;

        // 1. Écritures issues des commandes livrées
        foreach ($deliveredOrders as $order) {
            $ref = '#' . $order->ref;
            $courierName = $order->courier?->name ?? 'Livreur';
            $storeName = $order->store?->name ?? 'Restaurant';
            $commBps = $order->store?->commission_bps ?? 1200;
            $commRate = $commBps / 10000;
            $commAmount = (int) round($order->subtotal_millimes * $commRate);
            $storeNet = $order->subtotal_millimes - $commAmount;
            $date = $order->delivered_at?->format('d/m/Y H:i') ?? $order->created_at->format('d/m/Y H:i');

            // Encaissement espèces de la commande
            $lines[] = [
                'num' => $lineNum++,
                'date' => $date,
                'moment' => "Encaissement espèces commande {$ref}",
                'debit' => "Cash détenu par {$courierName}",
                'credit' => "Compensation commande {$ref}",
                'amount' => $order->total_millimes,
                'type' => 'cash',
            ];

            // Répartition quote-part restaurant
            $lines[] = [
                'num' => $lineNum++,
                'date' => $date,
                'moment' => "Part nette restaurant {$ref}",
                'debit' => "Compensation commande {$ref}",
                'credit' => "Dû au restaurant ({$storeName})",
                'amount' => $storeNet,
                'type' => 'split',
            ];

            // Commission FromDarna
            $lines[] = [
                'num' => $lineNum++,
                'date' => $date,
                'moment' => "Commission FromDarna (" . ($commBps / 100) . "%)",
                'debit' => "Compensation commande {$ref}",
                'credit' => "Produit : Commission FromDarna",
                'amount' => $commAmount,
                'type' => 'revenue',
            ];

            // Frais de livraison
            if ($order->delivery_fee_millimes > 0) {
                $lines[] = [
                    'num' => $lineNum++,
                    'date' => $date,
                    'moment' => "Frais de livraison {$ref}",
                    'debit' => "Compensation commande {$ref}",
                    'credit' => "Produit : Frais de livraison",
                    'amount' => $order->delivery_fee_millimes,
                    'type' => 'revenue',
                ];
            }

            // Rémunération du livreur
            $lines[] = [
                'num' => $lineNum++,
                'date' => $date,
                'moment' => "Rémunération course {$ref}",
                'debit' => "Charge : Rémunération livreurs",
                'credit' => "Dû au livreur ({$courierName})",
                'amount' => 2500,
                'type' => 'expense',
            ];
        }

        // 2. Écritures issues des dépôts de cash physiques validés au QG
        $validatedDrops = CourierCashDrop::where('status', 'validated')->with(['courier', 'validator'])->latest()->get();
        foreach ($validatedDrops as $drop) {
            $date = $drop->validated_at?->format('d/m/Y H:i') ?? $drop->created_at->format('d/m/Y H:i');
            $lines[] = [
                'num' => $lineNum++,
                'date' => $date,
                'moment' => "Dépôt physique espèces QG #{$drop->reference}",
                'debit' => "Caisse physique QG",
                'credit' => "Cash détenu par " . ($drop->courier?->name ?? 'Livreur'),
                'amount' => $drop->amount_millimes,
                'type' => 'drop',
            ];
        }

        return view('ops.ledger', [
            'lines' => $lines,
            'fleetCash' => $fleetCash,
            'hqCash' => $hqCash,
            'restaurantsDue' => $restaurantsDue,
            'couriersDue' => $couriersDue,
        ]);
    }
}
