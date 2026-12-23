<?php

const DELIVERY_AVG_SPEED_KMH = 25;     
const DELIVERY_PREP_MINUTES = 20;      
const DELIVERY_WINDOW_LOW_FACTOR = 0.85;
const DELIVERY_WINDOW_HIGH_FACTOR = 1.30;
const DELIVERY_ROUND_TO_MINUTES = 5;
const PICKUP_READY_MIN_MINUTES = 20;
const PICKUP_READY_MAX_MINUTES = 40;

const ORDER_PROCESSING_DAYS = 1;       
const DELIVERY_KM_PER_EXTRA_DAY = 40;  
const DELIVERY_MAX_LEAD_DAYS = 5;      
const PICKUP_LEAD_DAYS = 1;            

const DELIVERY_FALLBACK_DISTANCE_KM = 15;

if (!function_exists('roundToNearest')) {
    function roundToNearest($value, $nearest)
    {
        return (int) (round($value / $nearest) * $nearest);
    }
}

if (!function_exists('estimateDelivery')) {
    function estimateDelivery($distanceKm, $fulfillmentType, $weightKg = 0)
    {
        if ($fulfillmentType !== 'delivery') {
            return [
                'fee' => 0.00,
                'distance_km' => null,
                'weight_kg' => 0,
                'eta_min_minutes' => PICKUP_READY_MIN_MINUTES,
                'eta_max_minutes' => PICKUP_READY_MAX_MINUTES,
                'range_label' => PICKUP_READY_MIN_MINUTES . '-' . PICKUP_READY_MAX_MINUTES . ' minutes',
            ];
        }

        $distanceKm = max(0, (float) $distanceKm);
        $weightKg = max(0, (float) $weightKg);

        // ==========================================
        // SHOPEE-STYLE DELIVERY FEE LOGIC
        // ==========================================
        
        // 1. DISTANCE FEE
        // Base fee: ₱50 (covers first 3km)
        // Succeeding km: ₱15/km
        $distanceFee = 50.00; 
        if ($distanceKm > 3) {
            $distanceFee += ($distanceKm - 3) * 15;
        }

        // 2. WEIGHT FEE
        // First 200kg (approx 4 sacks) is FREE. 
        // Extra weight is ₱20 per 50kg block.
        $weightFee = 0;
        if ($weightKg > 200) {
            $extraWeight = $weightKg - 200;
            $extraBlocks = ceil($extraWeight / 50); 
            $weightFee = $extraBlocks * 20; 
        }

        $totalFee = round($distanceFee + $weightFee, 2);

        // ETA Calculation
        $travelMinutes = ($distanceKm / DELIVERY_AVG_SPEED_KMH) * 60;

        $etaMin = roundToNearest(
            DELIVERY_PREP_MINUTES + ($travelMinutes * DELIVERY_WINDOW_LOW_FACTOR),
            DELIVERY_ROUND_TO_MINUTES
        );
        $etaMax = roundToNearest(
            DELIVERY_PREP_MINUTES + ($travelMinutes * DELIVERY_WINDOW_HIGH_FACTOR),
            DELIVERY_ROUND_TO_MINUTES
        );

        $etaMin = max($etaMin, DELIVERY_PREP_MINUTES);
        $etaMax = max($etaMax, $etaMin + DELIVERY_ROUND_TO_MINUTES);

        return [
            'fee' => $totalFee,
            'distance_km' => round($distanceKm, 2),
            'weight_kg' => round($weightKg, 2),
            'eta_min_minutes' => $etaMin,
            'eta_max_minutes' => $etaMax,
            'range_label' => $etaMin . '-' . $etaMax . ' minutes',
        ];
    }
}

if (!function_exists('estimateArrivalWindow')) {
    function estimateArrivalWindow($etaMinMinutes, $etaMaxMinutes, $fromTimestamp = null)
    {
        $fromTimestamp = $fromTimestamp ?? time();

        $arriveStart = $fromTimestamp + ($etaMinMinutes * 60);
        $arriveEnd = $fromTimestamp + ($etaMaxMinutes * 60);

        $today = date('Y-m-d', $fromTimestamp);
        $startDay = date('Y-m-d', $arriveStart);
        $endDay = date('Y-m-d', $arriveEnd);

        if ($startDay === $today) {
            $dayLabel = 'Today';
        } elseif ($startDay === date('Y-m-d', strtotime('+1 day', $fromTimestamp))) {
            $dayLabel = 'Tomorrow';
        } else {
            $dayLabel = date('F j', $arriveStart);
        }

        if ($endDay !== $startDay) {
            return $dayLabel . ', around ' . date('g:i A', $arriveStart)
                . ' - ' . date('g:i A', $arriveEnd) . ' (' . date('M j', $arriveEnd) . ')';
        }

        return $dayLabel . ', around ' . date('g:i', $arriveStart)
            . '-' . date('g:i A', $arriveEnd);
    }
}

if (!function_exists('estimateDeliveryDate')) {
    function estimateDeliveryDate($distanceKm, $fulfillmentType, $fromTimestamp = null)
    {
        $fromTimestamp = $fromTimestamp ?? time();

        if ($fulfillmentType !== 'delivery') {
            $leadDays = PICKUP_LEAD_DAYS;
        } else {
            $distanceKm = max(0, (float) $distanceKm);
            $extraDays = (int) ceil($distanceKm / DELIVERY_KM_PER_EXTRA_DAY);
            $leadDays = min(ORDER_PROCESSING_DAYS + $extraDays, DELIVERY_MAX_LEAD_DAYS);
        }

        return date('Y-m-d', strtotime("+{$leadDays} days", $fromTimestamp));
    }
}

if (!function_exists('formatDeliveryDateLong')) {
    function formatDeliveryDateLong($dateStr)
    {
        $ts = strtotime($dateStr);
        return $ts ? date('F j, Y', $ts) : '—';
    }
}

if (!function_exists('formatDeliveryDateShort')) {
    function formatDeliveryDateShort($dateStr)
    {
        $ts = strtotime($dateStr);
        return $ts ? date('F j', $ts) : '—';
    }
}

if (!function_exists('formatEstimatedDateRange')) {
    function formatEstimatedDateRange($minDays, $maxDays) {
        $startDate = strtotime("+{$minDays} weekdays");
        $endDate = strtotime("+{$maxDays} weekdays");
        
        if (date('Y-m', $startDate) === date('Y-m', $endDate)) {
            if (date('d', $startDate) === date('d', $endDate)) {
                return date('F j, Y', $startDate);
            }
            return date('F j', $startDate) . '–' . date('j, Y', $endDate);
        }
        
        return date('M j', $startDate) . ' – ' . date('M j, Y', $endDate);
    }
}
?>