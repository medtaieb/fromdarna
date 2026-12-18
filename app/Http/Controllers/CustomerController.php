<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\CustomerComplaint;
use App\Models\Favorite;
use App\Models\Order;
use App\Models\PortalNotification;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerController extends Controller
{
    public function login() { return view('customer.login'); }
    public function home() 
    { 
        $stores = \App\Models\Store::with('zone')->where('is_open', true)->get();
        return view('customer.home', compact('stores')); 
    }
    public function feed(Request $request)
    {
        $category = $request->query('category', 'all');
        $zoneSlug = $request->query('zone');
        $search   = trim((string) $request->query('q', ''));
        $sort     = $request->query('sort', 'recommended');
        $openOnly = $request->boolean('open');

        $zones = \App\Models\Zone::orderBy('name')->get();
        $query = Store::with('zone');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('kind', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%")
                  ->orWhereHas('products', fn($pq) => $pq->where('products.name', 'like', "%{$search}%"));
            });
        }

        if ($category === 'restaurants') {
            $query->where(function ($q) {
                $q->where('kind', 'like', '%Cuisine%')
                  ->orWhere('kind', 'like', '%Grillades%')
                  ->orWhere('kind', 'like', '%Poisson%')
                  ->orWhere('kind', 'like', '%Sandwich%')
                  ->orWhere('kind', 'like', '%Tunisien%');
            });
        } elseif ($category === 'pizza') {
            $query->where(function ($q) {
                $q->where('kind', 'like', '%Pizza%')
                  ->orWhere('kind', 'like', '%Fast%')
                  ->orWhere('kind', 'like', '%Burger%');
            });
        } elseif ($category === 'patisseries') {
            $query->where(function ($q) {
                $q->where('kind', 'like', '%Pâtisserie%')
                  ->orWhere('kind', 'like', '%Gâteau%')
                  ->orWhere('kind', 'like', '%Glace%');
            });
        } elseif ($category === 'cafes') {
            $query->where('kind', 'like', '%Café%');
        }

        if ($zoneSlug) {
            $query->whereHas('zone', fn($q) => $q->where('slug', $zoneSlug));
        }

        if ($openOnly) {
            $query->where('is_open', true);
        }

        $stores = $query->get();

        // Calcul de distance depuis l'adresse par défaut du client ou sa position GPS
        $user = Auth::user();
        $refAddr = $user?->defaultAddress ?? $user?->addresses()->latest()->first();
        $userLat = $request->filled('lat') ? (float) $request->query('lat') : ($refAddr?->latitude ? (float) $refAddr->latitude : null);
        $userLng = $request->filled('lng') ? (float) $request->query('lng') : ($refAddr?->longitude ? (float) $refAddr->longitude : null);

        $stores->each(function (Store $s) use ($userLat, $userLng) {
            $s->computed_distance_km = $s->distanceKmFrom($userLat, $userLng);
        });

        $stores = match ($sort) {
            'rating'   => $stores->sortByDesc('rating_avg')->values(),
            'eta'      => $stores->sortBy('avg_prep_minutes')->values(),
            'fee'      => $stores->sortBy(fn($s) => $s->zone?->delivery_fee_millimes ?? 3000)->values(),
            'distance' => $stores->sortBy(fn($s) => $s->computed_distance_km ?? 999)->values(),
            default    => $stores->sortByDesc(fn($s) => ($s->is_open ? 100 : 0) + (float) $s->rating_avg)->values(),
        };

        $activeZone = $zoneSlug ? $zones->firstWhere('slug', $zoneSlug) : null;
        $favoriteStoreIds = $user
            ? Favorite::where('user_id', $user->id)->whereNotNull('store_id')->pluck('store_id')->toArray()
            : [];

        return view('customer.feed', compact(
            'stores',
            'category',
            'zones',
            'zoneSlug',
            'activeZone',
            'search',
            'sort',
            'openOnly',
            'favoriteStoreIds'
        ));
    }

    public function store(Request $request, $id)
    {
        $store = Store::with([
            'zone',
            'categories.products.options',
            'reviews.user',
            'promoCodes' => fn($q) => $q->where('is_active', true),
        ])->find($id);

        if (!$store) {
            $store = Store::with(['zone', 'categories.products.options', 'reviews.user'])->first();
        }

        if (!$store) {
            return redirect()->route('feed')->with('info', __('Aucun établissement disponible pour le moment.'));
        }

        $cartItems = \App\Models\CartItem::with('product')
            ->where('session_id', $request->session()->getId())
            ->get();
        $cartCount = (int) $cartItems->sum('quantity');
        $cartTotal = (int) $cartItems->sum('line_total');
        $cartItemQuantities = $cartItems->pluck('quantity', 'product_id')->toArray();

        $user = Auth::user();
        $isFavoriteStore = $user
            ? Favorite::where('user_id', $user->id)->where('store_id', $store->id)->exists()
            : false;
        $favoriteProductIds = $user
            ? Favorite::where('user_id', $user->id)->whereNotNull('product_id')->pluck('product_id')->toArray()
            : [];

        return view('customer.store', compact(
            'store',
            'cartCount',
            'cartTotal',
            'cartItemQuantities',
            'isFavoriteStore',
            'favoriteProductIds'
        ));
    }

    public function toggleFavoriteStore(Store $store)
    {
        $user = Auth::user();
        $existing = Favorite::where('user_id', $user->id)->where('store_id', $store->id)->first();
        if ($existing) {
            $existing->delete();
            return back()->with('info', __('« :name » retiré de vos favoris.', ['name' => $store->name]));
        }

        Favorite::create(['user_id' => $user->id, 'store_id' => $store->id]);
        return back()->with('success', __('♥ « :name » ajouté à vos favoris !', ['name' => $store->name]));
    }

    public function toggleFavoriteProduct(Product $product)
    {
        $user = Auth::user();
        $existing = Favorite::where('user_id', $user->id)->where('product_id', $product->id)->first();
        if ($existing) {
            $existing->delete();
            return back()->with('info', __('« :name » retiré de vos favoris.', ['name' => $product->name]));
        }

        Favorite::create(['user_id' => $user->id, 'product_id' => $product->id]);
        return back()->with('success', __('♥ « :name » ajouté à vos plats favoris !', ['name' => $product->name]));
    }

    public function cart() { return view('customer.cart'); }
    public function track() { return view('customer.track'); }
    public function orders() { return view('customer.orders'); }

    public function help()
    {
        $user = Auth::user();
        $orders = $user
            ? Order::with('store')->where('user_id', $user->id)->latest()->take(15)->get()
            : collect();
        $complaints = $user
            ? CustomerComplaint::with(['order.store', 'resolver'])->where('user_id', $user->id)->latest()->get()
            : collect();

        return view('customer.help', compact('orders', 'complaints'));
    }

    public function storeComplaint(Request $request)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'order_id'    => 'required|exists:orders,id',
            'type'        => 'required|in:not_delivered,delayed,missing_item,wrong_item,payment_issue,courier_issue,other',
            'description' => 'required|string|min:5|max:1500',
            'photo'       => 'nullable|image|max:3072',
        ]);

        $order = Order::findOrFail($validated['order_id']);
        if ((int) $order->user_id !== (int) $user->id) {
            abort(403, __('Vous ne pouvez ouvrir une réclamation que sur vos propres commandes.'));
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('complaints', 'public');
        }

        $complaint = CustomerComplaint::create([
            'order_id'    => $order->id,
            'user_id'     => $user->id,
            'type'        => $validated['type'],
            'description' => $validated['description'],
            'photo_path'  => $photoPath,
            'status'      => 'open',
        ]);

        $order->recordHistory(
            'complaint_opened',
            "Réclamation client ouverte (#{$complaint->id} · {$complaint->typeLabel()}) : {$complaint->description}",
            $user
        );

        PortalNotification::notify(
            'ops',
            'complaint',
            "📩 Nouvelle réclamation client #{$complaint->id}",
            "Commande #{$order->ref} ({$user->name}) : {$complaint->typeLabel()}",
            null,
            null,
            $order->id
        );

        return back()->with('success', __('Votre réclamation #:id a été enregistrée. L\'équipe FromDarna vous répondra rapidement.', ['id' => $complaint->id]));
    }

    /**
     * Affichage du profil client et de ses adresses
     */
    public function account()
    {
        $user = Auth::user();

        // En mode découverte sans connexion, utiliser le client de test par défaut
        if (!$user) {
            $user = User::where('phone', '+21620123456')->first() ?? new User([
                'name' => 'Sana M.',
                'phone' => '+21620123456',
                'language' => 'fr',
                'notify_orders' => true,
                'notify_marketing' => false,
            ]);
        }

        $addresses = $user->exists ? $user->addresses()->latest()->get() : collect();
        $favoriteStores = $user->exists
            ? Favorite::with('store.zone')->where('user_id', $user->id)->whereNotNull('store_id')->latest()->get()->pluck('store')->filter()
            : collect();
        $favoriteProducts = $user->exists
            ? Favorite::with('product.category.store')->where('user_id', $user->id)->whereNotNull('product_id')->latest()->get()->pluck('product')->filter()
            : collect();

        return view('customer.account', compact('user', 'addresses', 'favoriteStores', 'favoriteProducts'));
    }

    /**
     * Mise à jour des informations de profil
     */
    public function updateProfile(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login')->with('warning', __('Veuillez vous connecter pour modifier votre profil.'));
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'nullable|email|max:150|unique:users,email,' . $user->id,
            'language' => 'required|in:fr,ar',
            'notify_orders' => 'nullable|boolean',
            'notify_marketing' => 'nullable|boolean',
        ], [
            'name.required' => 'Le prénom et nom sont obligatoires.',
            'email.email' => 'L’adresse email n’est pas valide.',
            'email.unique' => 'Cette adresse email est déjà utilisée.',
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'language' => $validated['language'],
            'notify_orders' => $request->boolean('notify_orders'),
            'notify_marketing' => $request->boolean('notify_marketing'),
        ]);

        // La langue choisie dans le compte s'applique tout de suite (et remplace le choix du bouton FR / ع)
        session(['locale' => $validated['language']]);
        app()->setLocale($validated['language']);

        return back()->with('success', __('Votre profil et vos préférences ont été enregistrés.'));
    }

    /**
     * Enregistrer une nouvelle adresse de livraison
     */
    public function storeAddress(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login')->with('warning', __('Veuillez vous connecter pour enregistrer une adresse.'));
        }

        $validated = $request->validate([
            'label' => 'required|string|max:50',
            'city' => 'required|string|max:50',
            'street_address' => 'nullable|string|max:200',
            'landmark' => 'required|string|max:200',
            'building' => 'nullable|string|max:50',
            'floor' => 'nullable|string|max:20',
            'door' => 'nullable|string|max:20',
            'contact_phone' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'is_default' => 'nullable|boolean',
        ], [
            'label.required' => 'Veuillez nommer cette adresse (ex: Maison, Bureau).',
            'landmark.required' => 'Le repère est obligatoire pour orienter le livreur (ex: en face de la mosquée, portail vert).',
        ]);

        $isDefault = $request->boolean('is_default');

        if ($isDefault) {
            $user->addresses()->update(['is_default' => false]);
        }

        $user->addresses()->create([
            'label' => $validated['label'],
            'city' => $validated['city'] ?? 'Grombalia',
            'street_address' => $validated['street_address'] ?? null,
            'landmark' => $validated['landmark'],
            'building' => $validated['building'] ?? null,
            'floor' => $validated['floor'] ?? null,
            'door' => $validated['door'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? $user->phone,
            'latitude' => $validated['latitude'] ?? 36.6191,
            'longitude' => $validated['longitude'] ?? 10.5012,
            'is_default' => $isDefault || $user->addresses()->count() === 0,
        ]);

        return back()->with('success', __('Nouvelle adresse ajoutée avec succès.'));
    }

    /**
     * Mettre à jour une adresse existante
     */
    public function updateAddress(Request $request, Address $address)
    {
        $user = Auth::user();
        if (!$user || $address->user_id !== $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'label' => 'required|string|max:50',
            'city' => 'required|string|max:50',
            'street_address' => 'nullable|string|max:200',
            'landmark' => 'required|string|max:200',
            'building' => 'nullable|string|max:50',
            'floor' => 'nullable|string|max:20',
            'door' => 'nullable|string|max:20',
            'contact_phone' => 'nullable|string|max:20',
            'is_default' => 'nullable|boolean',
        ]);

        if ($request->boolean('is_default')) {
            $user->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            $address->is_default = true;
        }

        $address->update($validated);

        return back()->with('success', __('Adresse mise à jour.'));
    }

    /**
     * Supprimer une adresse
     */
    public function deleteAddress(Address $address)
    {
        $user = Auth::user();
        if (!$user || $address->user_id !== $user->id) {
            abort(403);
        }

        $wasDefault = $address->is_default;
        $address->delete();

        // Si l'adresse supprimée était celle par défaut, désigner la plus récente restante
        if ($wasDefault && $firstRemaining = $user->addresses()->latest()->first()) {
            $firstRemaining->update(['is_default' => true]);
        }

        return back()->with('info', __('Adresse supprimée.'));
    }

    /**
     * Supprimer définitivement le compte client (Conformité INPDP / RGPD)
     */
    public function deleteAccount(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('home');
        }

        Auth::logout();
        $user->addresses()->delete();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('info', __('Votre compte et vos données ont été définitivement supprimés.'));
    }
}
