<?php

namespace App\Http\Controllers;

use App\Models\PortalNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function markRead(PortalNotification $notification)
    {
        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        $ownsDirect = $notification->user_id && (int) $notification->user_id === (int) $user->id;
        $ownsStore = $user->isPartner() && $user->store && $notification->store_id && (int) $notification->store_id === (int) $user->store->id;
        $ownsOps = $user->isOps() && $notification->audience === 'ops';

        if (!$ownsDirect && !$ownsStore && !$ownsOps) {
            abort(403);
        }

        $notification->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        return back();
    }

    public function markAllRead(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        $query = PortalNotification::where('is_read', false);

        if ($user->isPartner() && $user->store) {
            $query->where('audience', 'partner')->where('store_id', $user->store->id);
        } elseif ($user->isCourier()) {
            $query->where('audience', 'courier')->where('user_id', $user->id);
        } elseif ($user->isOps()) {
            $query->where('audience', 'ops');
        } else {
            $query->where('audience', 'customer')->where('user_id', $user->id);
        }

        $query->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        return back();
    }
}
