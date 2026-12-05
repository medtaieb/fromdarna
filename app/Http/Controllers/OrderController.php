<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PortalNotification;
use App\Models\Product;
use App\Models\Store;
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
        $total    = $subtotal + $fee;

        return view('customer.cart', compact('items', 'store', 'subtotal', 'fee', 'total'));
    }

    /**
     * Ajouter un produit au panier (JSON ou redirect)
     */
    public function addToCart(Request $request)
    {
        $product = Product::with('category.store')->findOrFail($request->input('product_id'));

        // Si le panier contient déjà des articles d'un autre restaurant, vider l'ancien pour éviter les conflits
        $existingDiffStore = CartItem::where('session_id', $request->session()->getId())
            ->whereHas('product.category', function ($q) use ($product) {
                $q->where('store_id', '!=', $product->category->store_id);
            })->exists();

        if ($existingDiffStore) {
            CartItem::where('session_id', $request->session()->getId())->delete();
        }

        $cartItem = CartItem::firstOrNew([
            'session_id' => $request->session()->getId(),
            'product_id' => $product->id,
        ]);

        $cartItem->user_id = Auth::id();
        $qty = (int) $request->input('quantity', 1);
        if ($qty < 1) $qty = 1;

        $cartItem->quantity = ($cartItem->quantity ?? 0) + $qty;
        $cartItem->save();

        if ($request->wantsJson() || $request->ajax()) {
            $count = $this->cartCount($request);
            $total = $this->cartTotal($request);
            return response()->json([
                'success'              => true,
                'message'              => "« {$product->name} » ajouté au panier.",
                'cart_count'           => $count,
                'cart_total'           => $total,
                'cart_total_formatted' => \App\Support\Money::tnd($total),
                'item_quantity'        => $cartItem->quantity,
            ]);
        }

        return back()->with('success', "« {$product->name} » ajouté au panier.");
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
            $count = $this->cartCount($request);
            $total = $this->cartTotal($request);
            $lineTotal = $qty > 0 && $cartItem->product ? ($cartItem->product->price_millimes * $qty) : 0;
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

        return back()->with('info', 'Article retiré du panier.');
    }

    /**
     * Vider le panier
     */
    public function clearCart(Request $request)
    {
        CartItem::where('session_id', $request->session()->getId())->delete();

        return redirect()->route('cart')->with('info', 'Votre panier a été vidé.');
    }

    // ── Commande ─────────────────────────────────────────────────────────

    /**
     * Page de confirmation de commande
     */
    public function checkout(Request $request)
    {
        $items = $this->getCartItems($request);

        if ($items->isEmpty()) {
            return redirect()->route('cart')->with('warning', 'Votre panier est vide.');
        }

        $store    = $items->first()->product->category->store;
        $subtotal = $items->sum('line_total');
        $fee      = $store?->zone?->delivery_fee_millimes ?? 3000;
        $total    = $subtotal + $fee;
        $user     = Auth::user();
        $savedAddress = $user?->addresses()->where('is_default', true)->first()
                     ?? $user?->addresses()->latest()->first();

        return view('customer.checkout', compact('items', 'store', 'subtotal', 'fee', 'total', 'user', 'savedAddress'));
    }

    /**
     * Valider la commande et l'enregistrer en BDD
     */
    public function placeOrder(Request $request)
    {
        $items = $this->getCartItems($request);

        if ($items->isEmpty()) {
            return redirect()->route('cart')->with('warning', 'Votre panier est vide.');
        }

        $validated = $request->validate([
            'landmark'        => 'required|string|max:200',
            'phone'           => 'required|string|max:30',
            'payment'         => 'required|in:cash',
            'idempotency_key' => 'nullable|string|max:100',
            'note'            => 'nullable|string|max:500',
            'building'        => 'nullable|string|max:50',
            'floor'           => 'nullable|string|max:20',
            'door'            => 'nullable|string|max:20',
            'delivery_lat'    => 'nullable|numeric',
            'delivery_lng'    => 'nullable|numeric',
        ], [
            'landmark.required' => 'Le repère de livraison est obligatoire.',
            'phone.required'    => 'Le numéro de téléphone est obligatoire.',
        ]);

        // Idempotence : éviter les doublons si double-clic
        if ($ikey = $request->input('idempotency_key')) {
            if ($existing = Order::where('idempotency_key', $ikey)->first()) {
                return redirect()->route('orders.show', $existing->id);
            }
        }

        $store    = $items->first()->product->category->store;
        $subtotal = $items->sum('line_total');
        $fee      = $store->zone->delivery_fee_millimes ?? 3000;
        $total    = $subtotal + $fee;

        $order = DB::transaction(function () use ($request, $items, $store, $subtotal, $fee, $total, $validated, $ikey) {
            $order = Order::create([
                'ref'                   => Order::generateRef(),
                'user_id'               => Auth::id(),
                'store_id'              => $store->id,
                'zone_id'               => $store->zone_id,
                'status'                => 'PLACED',
                'payment_method'        => 'cash',
                'payment_status'        => 'pending',
                'subtotal_millimes'     => $subtotal,
                'delivery_fee_millimes' => $fee,
                'total_millimes'        => $total,
                'delivery_landmark'     => $validated['landmark'],
                'delivery_city'         => $store->zone->name ?? 'Grombalia',
                'delivery_building'     => $validated['building'] ?? null,
                'delivery_floor'        => $validated['floor'] ?? null,
                'delivery_door'         => $validated['door'] ?? null,
                'delivery_phone'        => $validated['phone'],
                'delivery_lat'          => !empty($validated['delivery_lat']) ? (float)$validated['delivery_lat'] : ($store->latitude ?? 36.6191),
                'delivery_lng'          => !empty($validated['delivery_lng']) ? (float)$validated['delivery_lng'] : ($store->longitude ?? 10.5012),
                'delivery_code'         => str_pad(random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
                'customer_note'         => $validated['note'] ?? null,
                'idempotency_key'       => $ikey,
            ]);

            foreach ($items as $item) {
                OrderItem::create([
                    'order_id'             => $order->id,
                    'product_id'           => $item->product_id,
                    'product_name'         => $item->product->name,
                    'unit_price_millimes'  => $item->product->price_millimes,
                    'quantity'             => $item->quantity,
                    'line_total_millimes'  => $item->line_total,
                    'options_json'         => $item->options_json,
                ]);
            }

            // Vider le panier après commande
            CartItem::where('session_id', $request->session()->getId())->delete();

            // Traçabilité & Notification automatique au restaurant
            $order->recordHistory(
                'order_placed',
                "Commande #{$order->ref} créée par le client et transmise à {$store->name} (" . \App\Support\Money::tnd($total) . ").",
                Auth::user(),
                null,
                'PLACED'
            );

            PortalNotification::notify(
                'partner',
                'new_order',
                "🔔 Nouvelle commande #{$order->ref}",
                "Client : " . (Auth::user()?->name ?? 'Client') . " · Total : " . \App\Support\Money::tnd($total) . ". À confirmer en cuisine.",
                $store->user_id,
                $store->id,
                $order->id
            );

            return $order;
        });

        return redirect()->route('orders.show', $order->id)
            ->with('success', "Commande {$order->ref} confirmée ! Le restaurant a été prévenu.");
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
            abort(403, 'Vous n\'êtes pas autorisé à consulter cette commande.');
        }

        $order->load([
            'store.zone',
            'zone',
            'items.product',
            'courier.courierLocation',
            'histories.actor',
            'histories.courier',
            'cancelledBy',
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
            abort(403, 'Vous ne pouvez annuler que vos propres commandes.');
        }

        if (!$order->canCustomerCancel()) {
            return back()->with('warning', 'Cette commande ne peut plus être annulée car elle est déjà en cours de livraison ou terminée.');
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

        return redirect()->route('orders.show', $order->id)->with('info', "Commande #{$order->ref} annulée.");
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
                'last_ping' => $order->courier->courierLocation?->last_ping_at?->diffForHumans() ?? 'Récemment',
            ] : null,
        ]);
    }

    // ── Helpers privés ───────────────────────────────────────────────────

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
