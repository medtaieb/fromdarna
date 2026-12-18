<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PortalNotification;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\PromoCode;
use App\Models\Review;
use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    // ── Panier ───────────────────────────────────────────────────────────

    /**
     * Vue du panier
     */
    public function cart(Request $request)
    {
        $items = $this->getCartItems($request);
        $store = $items->first()?->product?->category?->store;

        $subtotal = $items->sum('line_total');
        $fee      = $store?->zone?->delivery_fee_millimes ?? 3000;
        [$promo, $discount, $promoError] = $this->resolveSessionPromo($request, $store, $subtotal, $fee);
        $total    = max(0, $subtotal + $fee - $discount);

        return view('customer.cart', compact('items', 'store', 'subtotal', 'fee', 'discount', 'promo', 'promoError', 'total'));
    }

    /**
     * Appliquer un code promo dans le panier
     */
    public function applyPromo(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:40',
        ]);

        $items = $this->getCartItems($request);
        if ($items->isEmpty()) {
            return back()->with('warning', __('Ajoutez d\'abord des produits au panier.'));
        }

        $store = $items->first()->product->category->store;
        $subtotal = $items->sum('line_total');
        $fee = $store?->zone?->delivery_fee_millimes ?? 3000;

        $code = strtoupper(trim($validated['code']));
        $promo = PromoCode::whereRaw('UPPER(code) = ?', [$code])->first();
        if (!$promo) {
            return back()->with('warning', __('Code promo « :code » introuvable.', ['code' => $code]));
        }

        [$valid, $err, $discount] = $promo->evaluateForOrder($store->id, $subtotal, $fee, Auth::user());
        if (!$valid) {
            return back()->with('warning', $err);
        }

        session(['applied_promo_code' => $promo->code]);
        return back()->with('success', __('Code promo « :code » appliqué (−:amount) !', ['code' => $promo->code, 'amount' => \App\Support\Money::tnd($discount)]));
    }

    /**
     * Retirer le code promo du panier
     */
    public function removePromo()
    {
        session()->forget('applied_promo_code');
        return back()->with('info', __('Code promo retiré.'));
    }

    /**
     * Ajouter un produit au panier (JSON ou redirect)
     */
    public function addToCart(Request $request)
    {
        $product = Product::with('category.store')->findOrFail($request->input('product_id'));

        if (!$product->is_available) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => __('Ce produit est actuellement indisponible.')], 422);
            }
            return back()->with('warning', __('« :name » est actuellement indisponible.', ['name' => $product->name]));
        }

        // Si le panier contient déjà des articles d'un autre restaurant, vider l'ancien pour éviter les conflits
        $existingDiffStore = CartItem::where('session_id', $request->session()->getId())
            ->whereHas('product.category', function ($q) use ($product) {
                $q->where('store_id', '!=', $product->category->store_id);
            })->exists();

        if ($existingDiffStore) {
            CartItem::where('session_id', $request->session()->getId())->delete();
            session()->forget('applied_promo_code');
        }

        // Options sélectionnées
        $optionIds = array_filter((array) $request->input('options', []));
        $optionsPayload = [];
        if (!empty($optionIds)) {
            $optionsPayload = ProductOption::where('product_id', $product->id)
                ->whereIn('id', $optionIds)
                ->where('is_available', true)
                ->orderBy('id')
                ->get()
                ->map(fn($o) => [
                    'id'             => $o->id,
                    'name'           => $o->name,
                    'price_millimes' => (int) $o->price_millimes,
                ])
                ->values()
                ->toArray();
        }

        $sessionId = $request->session()->getId();
        $existingSame = CartItem::where('session_id', $sessionId)
            ->where('product_id', $product->id)
            ->get()
            ->first(fn($ci) => ($ci->options_json ?? []) == $optionsPayload);

        $qty = max(1, (int) $request->input('quantity', 1));

        if ($existingSame) {
            $existingSame->user_id = Auth::id();
            $existingSame->quantity += $qty;
            $existingSame->save();
            $cartItem = $existingSame;
        } else {
            $cartItem = CartItem::create([
                'session_id'   => $sessionId,
                'user_id'      => Auth::id(),
                'product_id'   => $product->id,
                'quantity'     => $qty,
                'options_json' => $optionsPayload ?: null,
            ]);
        }

        if ($request->wantsJson() || $request->ajax()) {
            $count = $this->cartCount($request);
            $total = $this->cartTotal($request);
            return response()->json([
                'success'              => true,
                'message'              => __('« :name » ajouté au panier.', ['name' => $product->name]),
                'cart_count'           => $count,
                'cart_total'           => $total,
                'cart_total_formatted' => \App\Support\Money::tnd($total),
                'item_quantity'        => $cartItem->quantity,
            ]);
        }

        return back()->with('success', __('« :name » ajouté au panier.', ['name' => $product->name]));
    }

    /**
     * Modifier la quantité d'une ligne du panier
     */
    public function updateCart(Request $request, CartItem $cartItem)
    {
        $qty = (int) $request->input('quantity', 1);

        if ($qty <= 0) {
            $cartItem->delete();
        } else {
            $cartItem->update(['quantity' => $qty]);
        }

        if ($request->wantsJson() || $request->ajax()) {
            $cartItem->load('product');
            $count = $this->cartCount($request);
            $total = $this->cartTotal($request);
            $lineTotal = $qty > 0 ? $cartItem->line_total : 0;
            return response()->json([
                'success'              => true,
                'cart_count'           => $count,
                'cart_total'           => $total,
                'cart_total_formatted' => \App\Support\Money::tnd($total),
                'line_total'           => $lineTotal,
                'line_total_formatted' => \App\Support\Money::tnd($lineTotal),
                'item_deleted'         => $qty <= 0,
            ]);
        }

        return redirect()->route('cart');
    }

    /**
     * Supprimer une ligne du panier
     */
    public function removeFromCart(Request $request, CartItem $cartItem)
    {
        $cartItem->delete();

        if ($request->wantsJson() || $request->ajax()) {
            $count = $this->cartCount($request);
            $total = $this->cartTotal($request);
            return response()->json([
                'success'              => true,
                'cart_count'           => $count,
                'cart_total'           => $total,
                'cart_total_formatted' => \App\Support\Money::tnd($total),
            ]);
        }

        return back()->with('info', __('Article retiré du panier.'));
    }

    /**
     * Vider le panier
     */
    public function clearCart(Request $request)
    {
        CartItem::where('session_id', $request->session()->getId())->delete();

        return redirect()->route('cart')->with('info', __('Votre panier a été vidé.'));
    }

    // ── Commande ─────────────────────────────────────────────────────────

    /**
     * Page de confirmation de commande
     */
    public function checkout(Request $request)
    {
        $items = $this->getCartItems($request);

        if ($items->isEmpty()) {
            return redirect()->route('cart')->with('warning', __('Votre panier est vide.'));
        }

        $store    = $items->first()->product->category->store;
        $subtotal = $items->sum('line_total');
        $fee      = $store?->zone?->delivery_fee_millimes ?? 3000;
        [$promo, $discount, $promoError] = $this->resolveSessionPromo($request, $store, $subtotal, $fee);
        $total    = max(0, $subtotal + $fee - $discount);
        $user     = Auth::user();
        $savedAddresses = $user ? $user->addresses()->latest()->get() : collect();
        $savedAddress = $savedAddresses->firstWhere('is_default', true) ?? $savedAddresses->first();

        return view('customer.checkout', compact(
            'items',
            'store',
            'subtotal',
            'fee',
            'discount',
            'promo',
            'promoError',
            'total',
            'user',
            'savedAddress',
            'savedAddresses'
        ));
    }

    /**
     * Valider la commande et l'enregistrer en BDD
     */
    public function placeOrder(Request $request)
    {
        $items = $this->getCartItems($request);

        if ($items->isEmpty()) {
            return redirect()->route('cart')->with('warning', __('Votre panier est vide.'));
        }

        $validated = $request->validate([
            'fulfillment_type' => 'nullable|in:immediate,scheduled,takeaway',
            'scheduled_for'    => 'nullable|date',
            'landmark'         => 'nullable|string|max:200',
            'phone'            => 'required|string|max:30',
            'payment'          => 'required|in:cash,card,d17',
            'promo_code'       => 'nullable|string|max:40',
            'idempotency_key'  => 'nullable|string|max:100',
            'note'             => 'nullable|string|max:500',
            'building'         => 'nullable|string|max:50',
            'floor'            => 'nullable|string|max:20',
            'door'             => 'nullable|string|max:20',
            'delivery_lat'     => 'nullable|numeric',
            'delivery_lng'     => 'nullable|numeric',
        ], [
            'phone.required'      => 'Le numéro de téléphone est obligatoire.',
            'scheduled_for.after' => 'La date/heure programmée doit être dans le futur.',
        ]);

        $fulfillment = $validated['fulfillment_type'] ?? 'immediate';

        if ($fulfillment !== 'takeaway' && empty(trim((string) ($validated['landmark'] ?? '')))) {
            return back()->withInput()->withErrors(['landmark' => __('Le repère de livraison est obligatoire pour la livraison.')]);
        }

        // Idempotence : éviter les doublons si double-clic
        if ($ikey = $request->input('idempotency_key')) {
            if ($existing = Order::where('idempotency_key', $ikey)->first()) {
                return redirect()->route('orders.show', $existing->id);
            }
        }

        $store = $items->first()->product->category->store;

        // Vérifier disponibilité / horaires selon le mode choisi
        $scheduledAt = null;
        if ($fulfillment === 'immediate' && !$store->is_open) {
            return back()->withInput()->with('warning', __('Ce restaurant est actuellement fermé. Choisissez « Livraison programmée » pendant ses horaires (:opening_time–:closing_time).', ['opening_time' => $store->opening_time, 'closing_time' => $store->closing_time]));
        }

        if ($fulfillment === 'scheduled') {
            if (!$store->allows_scheduled) {
                return back()->withInput()->with('warning', __('Ce restaurant n\'accepte pas encore les commandes programmées.'));
            }
            if (empty($validated['scheduled_for'])) {
                return back()->withInput()->withErrors(['scheduled_for' => __('Veuillez choisir la date et l\'heure souhaitées.')]);
            }
            $scheduledAt = Carbon::parse($validated['scheduled_for']);
            if ($scheduledAt->isPast()) {
                return back()->withInput()->withErrors([
                    'scheduled_for' => __('La date et l\'heure programmées doivent être dans le futur.'),
                ]);
            }
            if (!$store->isOpenAtTime($scheduledAt)) {
                return back()->withInput()->withErrors([
                    'scheduled_for' => __('Le restaurant est fermé à cette heure (horaires : :opening_time – :closing_time).', ['opening_time' => $store->opening_time, 'closing_time' => $store->closing_time]),
                ]);
            }
        }

        if ($fulfillment === 'takeaway' && !$store->allows_takeaway) {
            return back()->withInput()->with('warning', __('Ce restaurant ne propose pas le retrait sur place.'));
        }

        $subtotal = $items->sum('line_total');
        if ($store->min_order_millimes > 0 && $subtotal < $store->min_order_millimes) {
            return back()->withInput()->with('warning', __('Commande minimum chez ce restaurant : :amount.', ['amount' => \App\Support\Money::tnd($store->min_order_millimes)]));
        }

        $fee = $fulfillment === 'takeaway' ? 0 : (int) ($store->zone->delivery_fee_millimes ?? 3000);

        $lat = !empty($validated['delivery_lat']) ? (float) $validated['delivery_lat'] : ($store->latitude ?? 36.6191);
        $lng = !empty($validated['delivery_lng']) ? (float) $validated['delivery_lng'] : ($store->longitude ?? 10.5012);
        $distanceKm = $fulfillment === 'takeaway' ? 0.0 : $store->distanceKmFrom($lat, $lng);

        // Code promo (champ formulaire ou session)
        $promoInput = trim((string) ($validated['promo_code'] ?? session('applied_promo_code', '')));
        $promo = null;
        $discount = 0;
        if ($promoInput !== '') {
            $promo = PromoCode::whereRaw('UPPER(code) = ?', [strtoupper($promoInput)])->first();
            if ($promo) {
                [$validPromo, $promoErr, $evalDiscount] = $promo->evaluateForOrder($store->id, $subtotal, $fee, Auth::user());
                if (!$validPromo) {
                    return back()->withInput()->with('warning', $promoErr);
                }
                $discount = $evalDiscount;
            }
        }

        $total = max(0, $subtotal + $fee - $discount);
        $paymentMethod = $validated['payment'];
        $paymentStatus = in_array($paymentMethod, ['card', 'd17'], true) ? 'paid' : 'pending';

        $order = DB::transaction(function () use (
            $request, $items, $store, $subtotal, $fee, $discount, $total, $promo,
            $validated, $ikey, $fulfillment, $scheduledAt, $lat, $lng, $distanceKm, $paymentMethod, $paymentStatus
        ) {
            $order = Order::create([
                'ref'                   => Order::generateRef(),
                'user_id'               => Auth::id(),
                'store_id'              => $store->id,
                'zone_id'               => $store->zone_id,
                'status'                => 'PLACED',
                'fulfillment_type'      => $fulfillment,
                'scheduled_for'         => $scheduledAt,
                'payment_method'        => $paymentMethod,
                'payment_status'        => $paymentStatus,
                'subtotal_millimes'     => $subtotal,
                'delivery_fee_millimes' => $fee,
                'promo_code_id'         => $promo?->id,
                'promo_code'            => $promo?->code,
                'discount_millimes'     => $discount,
                'total_millimes'        => $total,
                'delivery_landmark'     => $fulfillment === 'takeaway' ? 'Retrait au comptoir (Takeaway)' : $validated['landmark'],
                'delivery_city'         => $store->zone->name ?? 'Grombalia',
                'delivery_building'     => $validated['building'] ?? null,
                'delivery_floor'        => $validated['floor'] ?? null,
                'delivery_door'         => $validated['door'] ?? null,
                'delivery_phone'        => $validated['phone'],
                'delivery_lat'          => $lat,
                'delivery_lng'          => $lng,
                'distance_km'           => $distanceKm,
                'delivery_code'         => str_pad(random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
                'customer_note'         => $validated['note'] ?? null,
                'idempotency_key'       => $ikey,
            ]);

            foreach ($items as $item) {
                OrderItem::create([
                    'order_id'             => $order->id,
                    'product_id'           => $item->product_id,
                    'product_name'         => $item->product->name,
                    'unit_price_millimes'  => $item->unit_price_with_options,
                    'quantity'             => $item->quantity,
                    'line_total_millimes'  => $item->line_total,
                    'options_json'         => $item->options_json,
                ]);
            }

            if ($promo) {
                $promo->increment('used_count');
            }

            CartItem::where('session_id', $request->session()->getId())->delete();
            session()->forget('applied_promo_code');

            $order->recordHistory(
                'order_placed',
                "Commande #{$order->ref} ({$order->fulfillmentLabel()}) créée par le client et transmise à {$store->name} (" . \App\Support\Money::tnd($total) . ").",
                Auth::user(),
                null,
                'PLACED'
            );

            PortalNotification::notify(
                'partner',
                'new_order',
                "🔔 Nouvelle commande #{$order->ref}",
                "Client : " . (Auth::user()?->name ?? 'Client') . " · {$order->fulfillmentLabel()} · Total : " . \App\Support\Money::tnd($total),
                $store->user_id,
                $store->id,
                $order->id
            );

            return $order;
        });

        return redirect()->route('orders.show', $order->id)
            ->with('success', __('Commande :ref confirmée ! Le restaurant a été prévenu.', ['ref' => $order->ref]));
    }

    /**
     * Commander à nouveau à partir d'une commande précédente (avec vérification stock & prix actuels)
     */
    public function reorder(Request $request, Order $order)
    {
        $user = Auth::user();
        if ($order->user_id && (!$user || (int) $user->id !== (int) $order->user_id)) {
            abort(403);
        }

        $order->load('items.product');
        $sessionId = $request->session()->getId();
        CartItem::where('session_id', $sessionId)->delete();
        session()->forget('applied_promo_code');

        $added = 0;
        $skipped = [];
        foreach ($order->items as $it) {
            if ($it->product && $it->product->is_available) {
                CartItem::create([
                    'session_id'   => $sessionId,
                    'user_id'      => $user?->id,
                    'product_id'   => $it->product_id,
                    'quantity'     => $it->quantity,
                    'options_json' => $it->options_json,
                ]);
                $added++;
            } else {
                $skipped[] = $it->product_name;
            }
        }

        if ($added === 0) {
            return redirect()->route('store', $order->store_id)->with('warning', __('Les produits de cette commande ne sont plus disponibles actuellement.'));
        }

        $msg = __(':count article(s) ajouté(s) au panier avec les prix actuels.', ['count' => $added]);
        if (!empty($skipped)) {
            $msg .= ' ' . __('Indisponible(s) : :items.', ['items' => implode(', ', $skipped)]);
        }

        return redirect()->route('cart')->with('success', $msg);
    }

    /**
     * Publier une évaluation séparée (Restaurant + Livreur) après livraison
     */
    public function storeReview(Request $request, Order $order)
    {
        $user = Auth::user();
        if (!$user || (int) $order->user_id !== (int) $user->id) {
            abort(403);
        }

        if ($order->status !== 'DELIVERED') {
            return back()->with('warning', __('Vous pourrez noter cette commande uniquement après sa livraison.'));
        }

        if ($order->review) {
            return back()->with('info', __('Vous avez déjà évalué cette commande.'));
        }

        $validated = $request->validate([
            'store_rating'   => 'required|integer|min:1|max:5',
            'courier_rating' => 'nullable|integer|min:1|max:5',
            'comment'        => 'nullable|string|max:1000',
            'photo'          => 'nullable|image|max:3072',
        ]);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('reviews', 'public');
        }

        Review::create([
            'order_id'       => $order->id,
            'user_id'        => $user->id,
            'store_id'       => $order->store_id,
            'courier_id'     => $order->courier_id,
            'store_rating'   => $validated['store_rating'],
            'courier_rating' => $order->courier_id ? ($validated['courier_rating'] ?? null) : null,
            'comment'        => $validated['comment'] ?? null,
            'photo_path'     => $photoPath,
        ]);

        // Recalculer la note moyenne du restaurant
        $store = $order->store;
        if ($store) {
            $stats = Review::where('store_id', $store->id)
                ->selectRaw('AVG(store_rating) as avg_r, COUNT(*) as cnt')
                ->first();
            $store->update([
                'rating_avg'    => round((float) ($stats->avg_r ?? 5), 2),
                'reviews_count' => (int) ($stats->cnt ?? 0),
            ]);
        }

        $order->recordHistory(
            'order_reviewed',
            "Avis client publié (Restaurant : {$validated['store_rating']}/5" . ($order->courier_id && !empty($validated['courier_rating']) ? ", Livreur : {$validated['courier_rating']}/5" : '') . ").",
            $user
        );

        return back()->with('success', __('Merci pour votre évaluation ! Elle aide toute la communauté FromDarna.'));
    }

    // ── Historique ───────────────────────────────────────────────────────

    /**
     * Liste des commandes du client connecté
     */
    public function orders(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            $orders = Order::with(['store', 'items', 'courier'])
                ->where('user_id', $user->id)
                ->latest()
                ->paginate(10);

            $notifications = PortalNotification::where('audience', 'customer')
                ->where('user_id', $user->id)
                ->where('is_read', false)
                ->latest()
                ->take(5)
                ->get();
        } else {
            $orders = collect();
            $notifications = collect();
        }

        return view('customer.orders', compact('orders', 'notifications'));
    }

    /**
     * Détail d'une commande (vérifie l'autorisation client)
     */
    public function orderShow(Order $order)
    {
        $user = Auth::user();
        if ($order->user_id && (!$user || ((int) $user->id !== (int) $order->user_id && !$user->isOps()))) {
            abort(403, __('Vous n\'êtes pas autorisé à consulter cette commande.'));
        }

        $order->load([
            'store.zone',
            'zone',
            'items.product',
            'courier.courierLocation',
            'histories.actor',
            'histories.courier',
            'cancelledBy',
            'review',
            'complaints',
            'promoCode',
        ]);

        $notifications = $user
            ? PortalNotification::where('audience', 'customer')
                ->where('user_id', $user->id)
                ->where('order_id', $order->id)
                ->where('is_read', false)
                ->latest()
                ->get()
            : collect();

        return view('customer.order-show', compact('order', 'notifications'));
    }

    /**
     * Annulation de commande par le client avant expédition
     */
    public function cancelOrder(Request $request, Order $order)
    {
        $user = Auth::user();
        if (!$user || (int) $order->user_id !== (int) $user->id) {
            abort(403, __('Vous ne pouvez annuler que vos propres commandes.'));
        }

        if (!$order->canCustomerCancel()) {
            return back()->with('warning', __('Cette commande ne peut plus être annulée car elle est déjà en cours de livraison ou terminée.'));
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        $reason = trim((string) ($validated['reason'] ?? '')) ?: 'Annulée par le client';
        $previousStatus = $order->status;
        $previousCourierId = $order->courier_id;

        $order->update([
            'status'              => 'CANCELLED',
            'delivery_status'     => null,
            'courier_id'          => null,
            'cancelled_at'        => now(),
            'cancelled_by'        => $user->id,
            'cancellation_reason' => $reason,
        ]);

        $order->recordHistory(
            'order_cancelled',
            "Commande annulée par le client ({$reason}).",
            $user,
            $previousStatus,
            'CANCELLED',
            $previousCourierId,
            ['reason' => $reason]
        );

        PortalNotification::notify(
            'partner',
            'order_cancelled',
            "❌ Commande #{$order->ref} annulée par le client",
            "Motif : {$reason}",
            $order->store?->user_id,
            $order->store_id,
            $order->id
        );

        if ($previousCourierId) {
            PortalNotification::notify(
                'courier',
                'order_cancelled',
                "❌ Mission #{$order->ref} annulée",
                "Le client a annulé cette commande ({$reason}).",
                $previousCourierId,
                $order->store_id,
                $order->id
            );
        }

        return redirect()->route('orders.show', $order->id)->with('info', __('Commande #:ref annulée.', ['ref' => $order->ref]));
    }

    /**
     * API JSON de suivi en direct pour le client
     */
    public function liveTracking(Order $order)
    {
        $user = Auth::user();
        if ($order->user_id && (!$user || ((int) $user->id !== (int) $order->user_id && !$user->isOps()))) {
            abort(403);
        }

        $order->load(['store', 'courier.courierLocation']);

        return response()->json([
            'status'                => $order->status,
            'status_label'          => $order->statusLabel(),
            'status_badge'          => $order->statusBadgeType(),
            'delivery_status'       => $order->delivery_status,
            'delivery_status_label' => $order->deliveryStatusLabel(),
            'rejection_reason'      => $order->rejection_reason ?? $order->cancellation_reason,
            'store' => [
                'name' => $order->store->name,
                'lat'  => (float)($order->store->latitude ?? 36.6175),
                'lng'  => (float)($order->store->longitude ?? 10.4990),
            ],
            'customer' => [
                'landmark' => $order->delivery_landmark,
                'lat'      => (float)($order->delivery_lat ?? 36.6191),
                'lng'      => (float)($order->delivery_lng ?? 10.5012),
            ],
            'courier' => $order->courier ? [
                'name'      => $order->courier->name,
                'phone'     => $order->courier->phone,
                'lat'       => (float)($order->courier->courierLocation?->latitude ?? 36.6185),
                'lng'       => (float)($order->courier->courierLocation?->longitude ?? 10.5020),
                'heading'   => (float)($order->courier->courierLocation?->heading ?? 0),
                'last_ping' => $order->courier->courierLocation?->last_ping_at?->diffForHumans() ?? __('Récemment'),
            ] : null,
        ]);
    }

    // ── Helpers privés ───────────────────────────────────────────────────

    private function resolveSessionPromo(Request $request, ?Store $store, int $subtotal, int $fee): array
    {
        $code = session('applied_promo_code');
        if (!$code || !$store) {
            return [null, 0, null];
        }

        $promo = PromoCode::whereRaw('UPPER(code) = ?', [strtoupper($code)])->first();
        if (!$promo) {
            session()->forget('applied_promo_code');
            return [null, 0, null];
        }

        [$valid, $err, $discount] = $promo->evaluateForOrder($store->id, $subtotal, $fee, Auth::user());
        if (!$valid) {
            return [null, 0, $err];
        }

        return [$promo, $discount, null];
    }

    private function getCartItems(Request $request)
    {
        return CartItem::with(['product.category.store.zone'])
            ->where('session_id', $request->session()->getId())
            ->get();
    }

    private function cartCount(Request $request): int
    {
        return CartItem::where('session_id', $request->session()->getId())->sum('quantity');
    }

    private function cartTotal(Request $request): int
    {
        return CartItem::with('product')
            ->where('session_id', $request->session()->getId())
            ->get()
            ->sum('line_total');
    }
}
