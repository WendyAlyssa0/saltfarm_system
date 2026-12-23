<?php

if (!function_exists('orderTimelineSteps')) {
    function orderTimelineSteps($fulfillmentType)
    {
        if ($fulfillmentType === 'pickup') {
            return [
                'pending' => 'Order Placed',
                'confirmed' => 'Confirmed',
                'preparing' => 'Preparing',
                'ready_for_pickup' => 'Ready for Pickup',
                'completed' => 'Completed',
            ];
        }

        return [
            'pending' => 'Order Placed',
            'confirmed' => 'Confirmed',
            'preparing' => 'Preparing',
            'ready_for_pickup' => 'Ready for Delivery',
            'out_for_delivery' => 'Out for Delivery',
            'delivered' => 'Delivered',
            'completed' => 'Completed',
        ];
    }
}

if (!function_exists('normalizeTimelineStatus')) {
    function normalizeTimelineStatus($status)
    {
        return $status === 'scheduled' ? 'confirmed' : $status;
    }
}

if (!function_exists('renderOrderTimeline')) {
    function renderOrderTimeline($status, $fulfillmentType)
    {
        $status = normalizeTimelineStatus($status);

        if (in_array($status, ['on_hold', 'cancelled', 'rejected'], true)) {
            $label = $status === 'on_hold' ? 'On Hold' : 'Cancelled';
            $color = $status === 'on_hold' ? '#c9a96e' : '#94a3b8';
            $icon = $status === 'on_hold' ? 'bi-pause-circle' : 'bi-x-circle';

            echo '<div style="display:flex;align-items:center;gap:10px;padding:14px 16px;background:#f8fafc;border:1px solid #e7ecf1;border-radius:10px;">'
                . '<i class="bi ' . $icon . '" style="font-size:20px;color:' . $color . ';"></i>'
                . '<span style="font-weight:800;color:#334155;">This order is ' . $label . '.</span>'
                . '</div>';
            return;
        }

        $steps = orderTimelineSteps($fulfillmentType);
        $stepKeys = array_keys($steps);
        $currentIndex = array_search($status, $stepKeys, true);

        if ($currentIndex === false) {
            $currentIndex = 0;
        }

        echo '<div class="ot-track">';

        $i = 0;
        $total = count($stepKeys);

        foreach ($steps as $key => $label) {
            $state = $i < $currentIndex ? 'done' : ($i === $currentIndex ? 'active' : 'upcoming');

            echo '<div class="ot-step ot-' . $state . '">';
            echo '<div class="ot-dot"><i class="bi ' . ($state === 'done' ? 'bi-check-lg' : 'bi-circle-fill') . '"></i></div>';
            echo '<div class="ot-label">' . htmlspecialchars($label) . '</div>';
            if ($i < $total - 1) {
                echo '<div class="ot-line ' . ($state === 'done' ? 'ot-line-done' : '') . '"></div>';
            }
            echo '</div>';

            $i++;
        }

        echo '</div>';
    }
}
?>
<style>
    .ot-track {
        display: flex;
        align-items: flex-start;
        overflow-x: auto;
        padding: 6px 2px 2px;
    }

    .ot-step {
        display: flex;
        flex-direction: column;
        align-items: center;
        position: relative;
        flex: 1;
        min-width: 84px;
    }

    .ot-dot {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        background: #e2e8f0;
        color: #94a3b8;
        z-index: 1;
        flex-shrink: 0;
    }

    .ot-step.ot-done .ot-dot {
        background: #16a34a;
        color: #fff;
    }

    .ot-step.ot-active .ot-dot {
        background: #0b3c5d;
        color: #fff;
        font-size: 8px;
    }

    .ot-label {
        margin-top: 6px;
        font-size: 11px;
        font-weight: 700;
        color: #94a3b8;
        text-align: center;
        line-height: 1.25;
        padding: 0 4px;
    }

    .ot-step.ot-done .ot-label,
    .ot-step.ot-active .ot-label {
        color: #0f172a;
    }

    .ot-line {
        position: absolute;
        top: 13px;
        left: 50%;
        width: 100%;
        height: 2px;
        background: #e2e8f0;
        z-index: 0;
    }

    .ot-line-done {
        background: #16a34a;
    }
</style>
