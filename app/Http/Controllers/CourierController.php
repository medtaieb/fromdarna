<?php

namespace App\Http\Controllers;

use App\Models\CourierApplication;
use App\Models\CourierCashDrop;
use App\Models\CourierLocation;
use App\Models\Order;
use App\Models\OrderIncident;
use App\Models\PortalNotification;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class CourierController extends Controller
{
    protected function getActiveCourier(): User
    {
        return Auth::user() ?? User::where('role', 'courier')->first() ?? User::first();
    }

    /**
     * Dashboard livreur
     */
    public function dashboard()
    {
        $user = $this->getActiveCourier();

        // S'assurer qu'une fiche de présence existe pour ce livreur
        $courierLocation = $user->courierLocation;
        if (!$courierLocation) {
            $courierLocation = CourierLocation::create([
                'user_id' => $user->id,
                'latitude' => 36.6175,
                'longitude' => 10.4990,
                'heading' => 0,
                'speed' => 0,
                'battery' => 100,
                'is_online' => true,
                'last_ping_at' => now(),
            ]);
        }

        // Récupérer toutes les courses assignées au livreur par les restaurants
        $assignedOrders = Order::with(['store.zone', 'user', 'items.product'])
            ->where('courier_id', $user->id)
            ->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP'])
            ->orderByRaw("CASE status WHEN 'PICKED_UP' THEN 1 WHEN 'READY' THEN 2 WHEN 'ACCEPTED' THEN 3 ELSE 4 END")
            ->latest()
            ->get();

        $activeOrder = $assignedOrders->first();

        // Si aucune course assignée, afficher éventuellement une commande prête sans livreur
        $availableOrder = null;
        if ($assignedOrders->isEmpty()) {
            $availableOrder = Order::with(['store.zone', 'user'])
                ->whereNull('courier_id')
                ->where('status', 'READY')
                ->latest()
                ->first();
        }

        // Calculs réels de caisse et plafond 150 TND
        $heldCash = $user->getHeldCashMillimes();
        $cashLimit = 150000; // 150,000 TND
        $cashPercent = min(100, round(($heldCash / $cashLimit) * 100));
        $isLimitExceeded = $user->isCashLimitExceeded();
        $todayEarnings = $user->getTodayEarningsMillimes();
        $completedDeliveriesCount = Order::where('courier_id', $user->id)->where('status', 'DELIVERED')->count();
        $totalEarnings = $completedDeliveriesCount * 2500;
        $averageRating = $user->courierAverageRating();

        $notifications = PortalNotification::where('audience', 'courier')
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->latest()
            ->take(6)
            ->get();

        return view('courier.dashboard', compact(
            'user',
            'activeOrder',
            'assignedOrders',
            'availableOrder',
            'courierLocation',
            'heldCash',
            'cashLimit',
            'cashPercent',
            'isLimitExceeded',
            'todayEarnings',
            'completedDeliveriesCount',
            'totalEarnings',
            'averageRating',
            'notifications'
        ));
    }

    /**
     * Basculer la disponibilité du livreur (🟢 Disponible / ⚪ En pause)
     */
    public function toggleAvailability(Request $request)
    {
        $user = $this->getActiveCourier();
        $loc = $user->courierLocation;

        $newOnline = $loc ? !$loc->is_online : true;

        CourierLocation::updateOrCreate(
            ['user_id' => $user->id],
            [
                'latitude' => $loc?->latitude ?? 36.6175,
                'longitude' => $loc?->longitude ?? 10.4990,
                'is_online' => $newOnline,
                'last_ping_at' => now(),
            ]
        );

        $msg = $newOnline
            ? '🟢 ' . __('Vous êtes maintenant marqué comme DISPONIBLE pour les restaurants.')
            : '⚪ ' . __('Vous êtes maintenant en PAUSE (indisponible pour de nouvelles courses).');

        return back()->with('success', $msg);
    }

    /**
     * Étapes de livraison & Tracé GPS (uniquement pour les commandes affectées à ce livreur)
     */
    public function delivery($id = null)
    {
        $user = $this->getActiveCourier();

        $order = null;
        if ($id) {
            $order = Order::with(['store.zone', 'items.product', 'user', 'histories'])
                ->where('courier_id', $user->id)
                ->findOrFail($id);
        }

        if (!$order) {
            $order = Order::with(['store.zone', 'items.product', 'user', 'histories'])
                ->where('courier_id', $user->id)
                ->whereIn('status', ['ACCEPTED', 'READY', 'PICKED_UP'])
                ->latest()
                ->first();
        }

        $courierLocation = $user->courierLocation;

        return view('courier.delivery', compact('order', 'courierLocation', 'user'));
    }

    /**
     * Mettre à jour la position GPS du livreur (appelé toutes les 5-10s en JS)
     */
    public function updateLocation(Request $request)
    {
        $user = $this->getActiveCourier();

        $validated = $request->validate([
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'heading' => 'nullable|numeric',
            'speed' => 'nullable|numeric',
            'battery' => 'nullable|integer',
        ]);

        $loc = CourierLocation::updateOrCreate(
            ['user_id' => $user->id],
            [
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'heading' => $validated['heading'] ?? 0,
                'speed' => $validated['speed'] ?? 0,
                'battery' => $validated['battery'] ?? 80,
                'is_online' => true,
                'last_ping_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'timestamp' => now()->toIso8601String(),
            'location' => $loc,
        ]);
    }

    /**
     * Progression du statut de la livraison par le livreur (acceptation, étapes, remise finale)
     */
    public function updateOrderStatus(Request $request, Order $order)
    {
        $user = $this->getActiveCourier();
        $status = $request->input('status');

        // Vérification d'autorisation : seul le livreur affecté peut agir sur sa mission
        $canAcceptUnassigned = ($status === 'ACCEPTED' && $order->courier_id === null && $order->status === 'READY');
        if (!$canAcceptUnassigned && (int) $order->courier_id !== (int) $user->id) {
            abort(403, __('Vous ne pouvez modifier que les livraisons qui vous sont affectées.'));
        }

        if ($status === 'COURIER_ACCEPT' || $status === 'ACCEPTED') {
            if ($user->isCashLimitExceeded()) {
                return back()->with('warning', __('⚠️ Impossible d’accepter une nouvelle course : plafond de 150 TND atteint. Déposez votre cash au QG.'));
            }

            // Empêcher l'affectation simultanée à plusieurs missions incompatibles en cours
            $hasIncompatibleActive = Order::where('courier_id', $user->id)
                ->where('id', '!=', $order->id)
                ->whereIn('delivery_status', ['ASSIGNED', 'ARRIVED_AT_STORE', 'PICKED_UP', 'EN_ROUTE_TO_CUSTOMER', 'ARRIVED_AT_CUSTOMER'])
                ->whereNotIn('status', ['DELIVERED', 'CANCELLED', 'REJECTED'])
                ->exists();

            if ($hasIncompatibleActive) {
                return back()->with('warning', __('⚠️ Vous avez déjà une livraison en cours. Terminez-la avant d’en accepter une autre.'));
            }

            $previousDeliveryStatus = $order->delivery_status ?? $order->status;
            $order->update([
                'courier_id' => $user->id,
                'delivery_status' => 'ASSIGNED',
                'courier_accepted_at' => now(),
            ]);

            $order->recordHistory(
                'courier_accepted',
                "Mission acceptée par le livreur {$user->name} (Statut livraison : Affectée).",
                $user,
                $previousDeliveryStatus,
                'ASSIGNED',
                $user->id
            );

            PortalNotification::notify(
                'partner',
                'courier_accepted',
                "✅ Mission #{$order->ref} acceptée par {$user->name}",
                "Le livreur est affecté et se dirige vers votre restaurant.",
                $order->store?->user_id,
                $order->store_id,
                $order->id
            );

            if ($order->user_id) {
                PortalNotification::notify(
                    'customer',
                    'courier_accepted',
                    "🛵 {$user->name} a pris en charge votre livraison",
                    "Votre livreur est en route vers {$order->store?->name}.",
                    $order->user_id,
                    $order->store_id,
                    $order->id
                );
            }

            return back()->with('success', __('Mission #:ref acceptée (« Affectée ») ! Rendez-vous chez :name.', ['ref' => $order->ref, 'name' => $order->store?->name]));
        }

        if (in_array($status, ['COURIER_REFUSE', 'DECLINED', 'REJECTED'], true)) {
            $reason = trim((string) $request->input('reason', '')) ?: 'Indisponibilité du livreur';
            $previousDeliveryStatus = $order->delivery_status ?? $order->status;

            $order->update([
                'courier_id' => null,
                'delivery_status' => null,
            ]);

            $order->recordHistory(
                'courier_refused',
                "Mission refusée par le livreur {$user->name} ({$reason}). En attente d'un autre livreur.",
                $user,
                $previousDeliveryStatus,
                'UNASSIGNED',
                $user->id,
                ['reason' => $reason]
            );

            PortalNotification::notify(
                'partner',
                'courier_refused',
                "⚠️ Livreur indisponible pour #{$order->ref}",
                "{$user->name} a refusé la mission ({$reason}). Veuillez sélectionner un autre livreur disponible.",
                $order->store?->user_id,
                $order->store_id,
                $order->id
            );

            return redirect()->route('courier.dashboard')->with('info', __('Mission #:ref refusée. Le restaurant a été prévenu pour réaffecter la course.', ['ref' => $order->ref]));
        }

        if ($status === 'ARRIVED_AT_STORE') {
            $previous = $order->delivery_status ?? $order->status;
            $order->update([
                'delivery_status' => 'ARRIVED_AT_STORE',
                'arrived_at_store_at' => now(),
            ]);

            $order->recordHistory(
                'courier_arrived_store',
                "Livreur {$user->name} arrivé au restaurant {$order->store?->name}.",
                $user,
                $previous,
                'ARRIVED_AT_STORE',
                $user->id
            );

            PortalNotification::notify(
                'partner',
                'delivery_step',
                "📍 {$user->name} est arrivé au restaurant",
                "Le livreur attend la commande #{$order->ref} au comptoir.",
                $order->store?->user_id,
                $order->store_id,
                $order->id
            );

            return back()->with('success', __('Étape enregistrée : Arrivé au restaurant.'));
        }

        if ($status === 'PICKED_UP') {
            $previous = $order->delivery_status ?? $order->status;
            $order->update([
                'courier_id' => $order->courier_id ?: $user->id,
                'status' => 'PICKED_UP',
                'delivery_status' => 'PICKED_UP',
                'picked_up_at' => now(),
            ]);

            $order->recordHistory(
                'order_picked_up',
                "Commande #{$order->ref} récupérée au restaurant par {$user->name}.",
                $user,
                $previous,
                'PICKED_UP',
                $user->id
            );

            PortalNotification::notify(
                'partner',
                'delivery_step',
                "🛍️ Commande #{$order->ref} récupérée",
                "{$user->name} a récupéré la commande au comptoir.",
                $order->store?->user_id,
                $order->store_id,
                $order->id
            );

            if ($order->user_id) {
                PortalNotification::notify(
                    'customer',
                    'delivery_step',
                    "🛍️ Votre commande #{$order->ref} a été récupérée",
                    "{$user->name} vient de récupérer votre commande chez {$order->store?->name}.",
                    $order->user_id,
                    $order->store_id,
                    $order->id
                );
            }

            return back()->with('success', __('Commande récupérée ! Confirmez le départ vers le client.'));
        }

        if ($status === 'EN_ROUTE_TO_CUSTOMER') {
            $previous = $order->delivery_status ?? $order->status;
            $order->update([
                'status' => 'PICKED_UP',
                'delivery_status' => 'EN_ROUTE_TO_CUSTOMER',
                'picked_up_at' => $order->picked_up_at ?? now(),
                'departed_to_customer_at' => now(),
            ]);

            $order->recordHistory(
                'courier_en_route',
                "Livreur {$user->name} parti vers le client ({$order->delivery_landmark}).",
                $user,
                $previous,
                'EN_ROUTE_TO_CUSTOMER',
                $user->id
            );

            if ($order->user_id) {
                PortalNotification::notify(
                    'customer',
                    'delivery_step',
                    "🛵 Votre livreur {$user->name} est en route !",
                    "Livraison vers {$order->delivery_landmark}. Préparez votre code : {$order->delivery_code}.",
                    $order->user_id,
                    $order->store_id,
                    $order->id
                );
            }

            return back()->with('success', __('Départ vers le client enregistré !'));
        }

        if ($status === 'ARRIVED_AT_CUSTOMER') {
            $previous = $order->delivery_status ?? $order->status;
            $order->update([
                'status' => 'PICKED_UP',
                'delivery_status' => 'ARRIVED_AT_CUSTOMER',
                'arrived_at_customer_at' => now(),
            ]);

            $order->recordHistory(
                'courier_arrived_customer',
                "Livreur {$user->name} arrivé à destination chez le client.",
                $user,
                $previous,
                'ARRIVED_AT_CUSTOMER',
                $user->id
            );

            if ($order->user_id) {
                PortalNotification::notify(
                    'customer',
                    'delivery_step',
                    "🏠 {$user->name} est arrivé à votre adresse !",
                    "Donnez-lui votre code de confirmation ({$order->delivery_code}) pour finaliser la remise.",
                    $order->user_id,
                    $order->store_id,
                    $order->id
                );
            }

            return back()->with('success', __('Arrivée chez le client enregistrée ! Demandez le code de remise.'));
        }

        if ($status === 'DELIVERED') {
            $code = trim((string) $request->input('otp', ''));
            if ($order->delivery_code && $code !== $order->delivery_code) {
                return back()->with('warning', __('Code de livraison incorrect. Demandez les 4 chiffres au client.'));
            }

            $previous = $order->delivery_status ?? $order->status;
            $order->update([
                'status' => 'DELIVERED',
                'delivery_status' => 'DELIVERED',
                'payment_status' => 'paid',
                'delivered_at' => now(),
            ]);

            $order->recordHistory(
                'order_delivered',
                "Commande #{$order->ref} remise au client par {$user->name}. Livraison : Livrée · Commande : Terminée.",
                $user,
                $previous,
                'DELIVERED',
                $user->id
            );

            if ($order->user_id) {
                PortalNotification::notify(
                    'customer',
                    'order_delivered',
                    "✅ Commande #{$order->ref} livrée !",
                    "Merci ! Votre livraison par {$user->name} est terminée. Bon appétit !",
                    $order->user_id,
                    $order->store_id,
                    $order->id
                );
            }

            PortalNotification::notify(
                'partner',
                'order_delivered',
                "✅ Commande #{$order->ref} livrée au client",
                "{$user->name} a confirmé la remise de la commande.",
                $order->store?->user_id,
                $order->store_id,
                $order->id
            );

            return redirect()->route('courier.dashboard')->with('success', __('Commande #:ref livrée et terminée avec succès ! Cash encaissé : :amount', ['ref' => $order->ref, 'amount' => \App\Support\Money::tnd($order->total_millimes)]));
        }

        return back();
    }

    /**
     * Relevé des gains et suivi de la caisse cash
     */
    public function earnings()
    {
        $user = $this->getActiveCourier();

        $heldCash = $user->getHeldCashMillimes();
        $cashLimit = 150000;
        $isLimitExceeded = $user->isCashLimitExceeded();

        // Courses terminées par ce coursier
        $deliveredOrders = Order::with(['store', 'user'])
            ->where('courier_id', $user->id)
            ->where('status', 'DELIVERED')
            ->latest('delivered_at')
            ->get();

        $todayDeliveries = $deliveredOrders->filter(fn($o) => $o->delivered_at && $o->delivered_at->isToday());
        $todayEarnings = $todayDeliveries->count() * 2500; // 2.500 TND par course

        $weekDeliveries = $deliveredOrders->filter(fn($o) => $o->delivered_at && $o->delivered_at->greaterThanOrEqualTo(now()->startOfWeek()));
        $weekEarnings = $weekDeliveries->count() * 2500;

        // Historique des remises de cash au QG
        $cashDrops = CourierCashDrop::where('user_id', $user->id)->latest()->get();

        return view('courier.earnings', compact(
            'user',
            'heldCash',
            'cashLimit',
            'isLimitExceeded',
            'todayEarnings',
            'todayDeliveries',
            'weekEarnings',
            'deliveredOrders',
            'cashDrops'
        ));
    }

    /**
     * Écran de remise de cash au QG de Grombalia
     */
    public function cash()
    {
        $user = $this->getActiveCourier();
        $heldCash = $user->getHeldCashMillimes();
        $cashLimit = 150000;
        $cashPercent = min(100, round(($heldCash / $cashLimit) * 100));

        $cashDrops = CourierCashDrop::where('user_id', $user->id)->latest()->take(5)->get();

        return view('courier.cash', compact('user', 'heldCash', 'cashLimit', 'cashPercent', 'cashDrops'));
    }

    /**
     * Action : Remettre le cash détenu au bureau FromDarna
     */
    public function dropCash(Request $request)
    {
        $user = $this->getActiveCourier();
        $heldCash = $user->getHeldCashMillimes();

        if ($heldCash <= 0) {
            return back()->with('info', __('Vous n’avez aucun cash à déposer actuellement.'));
        }

        $drop = CourierCashDrop::create([
            'user_id' => $user->id,
            'amount_millimes' => $heldCash,
            'status' => 'validated', // Validé automatiquement pour la démo / bureau
            'reference' => CourierCashDrop::generateRef(),
            'notes' => $request->input('notes', 'Remise de cash effectuée au bureau FromDarna Grombalia'),
            'validated_at' => now(),
        ]);

        return redirect()->route('courier.earnings')->with('success', __('Remise de cash de :amount validée ! Référence : #:ref. Votre plafond de 150 TND est remis à zéro.', ['amount' => \App\Support\Money::tnd($drop->amount_millimes), 'ref' => $drop->reference]));
    }

    /**
     * Écran de signalement d'incident
     */
    public function incident()
    {
        $user = $this->getActiveCourier();

        // Récupérer les commandes récentes pour la sélection
        $recentOrders = Order::with('store')
            ->where('courier_id', $user->id)
            ->latest()
            ->take(6)
            ->get();

        $incidents = OrderIncident::where('courier_id', $user->id)->latest()->get();

        return view('courier.incident', compact('user', 'recentOrders', 'incidents'));
    }

    /**
     * Action : Enregistrer un incident de livraison
     */
    public function storeIncident(Request $request)
    {
        $user = $this->getActiveCourier();

        $validated = $request->validate([
            'order_id' => 'nullable|exists:orders,id',
            'type' => 'required|string|max:50',
            'description' => 'required|string|max:1000',
        ]);

        if (!empty($validated['order_id'])) {
            $order = Order::findOrFail($validated['order_id']);
            if ((int) $order->courier_id !== (int) $user->id) {
                abort(403, __('Vous ne pouvez signaler un incident que sur vos propres courses.'));
            }
        }

        $incident = OrderIncident::create([
            'courier_id' => $user->id,
            'order_id' => $validated['order_id'] ?? null,
            'type' => $validated['type'],
            'description' => $validated['description'],
            'status' => 'open',
        ]);

        if ($incident->order) {
            $incident->order->recordHistory(
                'incident_reported',
                "Incident signalé par {$user->name} ({$incident->type}) : {$incident->description}",
                $user,
                $incident->order->delivery_status ?? $incident->order->status,
                null,
                $user->id
            );

            PortalNotification::notify(
                'partner',
                'incident',
                "⚠️ Incident sur #{$incident->order->ref}",
                "{$user->name} : {$incident->description}",
                $incident->order->store?->user_id,
                $incident->order->store_id,
                $incident->order->id
            );
        }

        PortalNotification::notify(
            'ops',
            'incident',
            "🚨 Nouvel incident #{$incident->id}",
            "{$user->name} ({$incident->type}) : {$incident->description}",
            null,
            null,
            $incident->order_id
        );

        return redirect()->route('courier.incident')->with('success', __('Incident #:id transmis en direct à l\'équipe Ops. Vous serez contacté(e) rapidement.', ['id' => $incident->id]));
    }

    /**
     * Formulaire public de candidature livreur
     */
    public function showApplyForm()
    {
        $zones = Zone::where('is_active', true)->get();
        return view('courier.apply', compact('zones'));
    }

    /**
     * Traitement de la candidature livreur
     * (Aucun compte utilisateur créé pour le moment ; attente de validation par l'Admin)
     */
    public function submitApply(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'phone' => 'required|string|min:8|max:20',
            'email' => 'nullable|email|max:100',
            'zone_id' => 'required|exists:zones,id',
            'vehicle_type' => 'required|in:scooter,moto,voiture,velo',
            'cin_number' => 'required|string|max:20',
            'notes' => 'nullable|string|max:1000',
        ], [
            'name.required' => 'Veuillez indiquer votre nom complet.',
            'phone.required' => 'Le numéro de téléphone est obligatoire.',
            'zone_id.required' => 'Veuillez sélectionner votre ville / zone de livraison principale.',
            'vehicle_type.required' => 'Veuillez préciser le moyen de transport utilisé.',
            'cin_number.required' => 'Le numéro de carte d\'identité nationale (CIN) est obligatoire.',
        ]);

        $rawPhone = preg_replace('/\s+/', '', $validated['phone']);
        if (!str_starts_with($rawPhone, '+')) {
            $rawPhone = '+216' . ltrim($rawPhone, '0');
        }

        // Vérifier si un compte livreur actif existe déjà avec ce numéro
        $existingCourier = User::where('phone', $rawPhone)
            ->where('role', 'courier')
            ->where('status', 'active')
            ->first();

        if ($existingCourier) {
            return back()->withInput()->withErrors([
                'phone' => __('Ce numéro de téléphone est déjà enregistré en tant que livreur actif. Vous pouvez vous connecter directement.'),
            ]);
        }

        // Vérifier si une candidature est déjà en attente
        $pendingApp = CourierApplication::where('phone', $rawPhone)
            ->where('status', 'pending')
            ->first();

        if ($pendingApp) {
            return back()->withInput()->withErrors([
                'phone' => __('Une candidature avec ce numéro de téléphone est déjà en attente d\'examen par l\'administrateur.'),
            ]);
        }

        // Création UNIQUE de la candidature (aucun compte utilisateur créé pour le moment)
        CourierApplication::create([
            'user_id' => null,
            'zone_id' => $validated['zone_id'],
            'name' => $validated['name'],
            'phone' => $rawPhone,
            'email' => $validated['email'] ?? null,
            'vehicle_type' => $validated['vehicle_type'],
            'cin_number' => $validated['cin_number'],
            'notes' => $validated['notes'] ?? null,
            'status' => 'pending',
        ]);

        return redirect()->route('courier.apply')
            ->with('application_submitted', true)
            ->with('applicant_name', $validated['name']);
    }
}
