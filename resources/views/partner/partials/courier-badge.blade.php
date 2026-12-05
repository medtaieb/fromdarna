@if($order->courier)
    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;padding:7px 10px;background:#F3F7F0;border:1px solid #C8DEC0;border-radius:8px;font-size:12.5px;margin-bottom:8px">
        <span>
            🛵 <strong>Livreur :</strong> {{ $order->courier->name }}
            @if($order->deliveryStatusLabel())
                · <x-badge :type="$order->deliveryStatusBadgeType()">{{ $order->deliveryStatusLabel() }}</x-badge>
            @endif
        </span>
        @if($order->courier->phone)
            <a href="tel:{{ $order->courier->phone }}" style="font-weight:700;color:var(--olive);text-decoration:none">📞 {{ $order->courier->phone }}</a>
        @endif
    </div>
@else
    <div style="padding:6px 10px;background:#FFF9EB;border:1px dashed #DFC28C;border-radius:8px;font-size:12px;color:#8A5A12;margin-bottom:8px">
        ⏳ <strong>Livreur non encore assigné</strong> — choisissez un livreur disponible ci-dessous
    </div>
@endif
