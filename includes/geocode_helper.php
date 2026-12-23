<?php

require_once __DIR__ . "/../config/maps_config.php";

if (!function_exists('geocodeAddressStructured')) {
    function geocodeAddressStructured($house_street, $barangay, $city_municipality, $province, $zip_code = '')
    {
        $attempts = [
            'full' => [$house_street, $barangay, $city_municipality, $province, $zip_code],
            'barangay' => [$barangay, $city_municipality, $province],
            'city' => [$city_municipality, $province],
            'province' => [$province],
        ];

        foreach ($attempts as $precision => $parts) {
            $query = implode(', ', array_filter($parts, function ($p) {
                return trim((string) $p) !== '';
            }));

            if (trim($query) === '') {
                continue;
            }

            $coords = geocodeAddress($query);

            if ($coords) {
                $coords['precision'] = $precision;
                return $coords;
            }
        }

        return null;
    }
}

if (!function_exists('geocodeAddress')) {
    function geocodeAddress($address)
    {
        $address = trim((string) $address);

        if ($address === '') {
            return null;
        }

        if (GOOGLE_MAPS_API_KEY !== '') {
            $coords = geocodeAddressGoogle($address);
            if ($coords) {
                return $coords;
            }
        }

        return geocodeAddressNominatim($address);
    }
}

if (!function_exists('geocodeAddressGoogle')) {
    function geocodeAddressGoogle($address)
    {
        $url = "https://maps.googleapis.com/maps/api/geocode/json?"
            . "address=" . urlencode($address)
            . "&region=ph"
            . "&key=" . urlencode(GOOGLE_MAPS_API_KEY);

        $response = mapsHttpGet($url);

        if ($response === null) {
            return null;
        }

        $data = json_decode($response, true);

        if (
            !is_array($data)
            || ($data['status'] ?? '') !== 'OK'
            || empty($data['results'][0]['geometry']['location'])
        ) {
            return null;
        }

        $location = $data['results'][0]['geometry']['location'];

        return [
            'lat' => (float) $location['lat'],
            'lng' => (float) $location['lng'],
        ];
    }
}

if (!function_exists('geocodeAddressNominatim')) {
    function geocodeAddressNominatim($address)
    {
        $url = "https://nominatim.openstreetmap.org/search?"
            . "q=" . urlencode($address)
            . "&format=json"
            . "&limit=1"
            . "&countrycodes=ph";

        $response = mapsHttpGet($url, [
            'User-Agent: SaltFarmMarketplace/1.0 (school project; contact via system admin)',
        ]);

        if ($response === null) {
            return null;
        }

        $data = json_decode($response, true);

        if (!is_array($data) || empty($data[0]['lat']) || empty($data[0]['lon'])) {
            return null;
        }

        return [
            'lat' => (float) $data[0]['lat'],
            'lng' => (float) $data[0]['lon'],
        ];
    }
}

if (!function_exists('drivingDistanceMatrix')) {
    function drivingDistanceMatrix($originLat, $originLng, $destLat, $destLng)
    {
        if (GOOGLE_MAPS_API_KEY === '') {
            return null;
        }

        $url = "https://maps.googleapis.com/maps/api/distancematrix/json?"
            . "origins=" . urlencode($originLat . ',' . $originLng)
            . "&destinations=" . urlencode($destLat . ',' . $destLng)
            . "&mode=driving"
            . "&key=" . urlencode(GOOGLE_MAPS_API_KEY);

        $response = mapsHttpGet($url);

        if ($response === null) {
            return null;
        }

        $data = json_decode($response, true);
        $element = $data['rows'][0]['elements'][0] ?? null;

        if (
            !is_array($data)
            || ($data['status'] ?? '') !== 'OK'
            || !$element
            || ($element['status'] ?? '') !== 'OK'
        ) {
            return null;
        }

        return [
            'distance_km' => round(($element['distance']['value'] ?? 0) / 1000, 2),
            'duration_minutes' => round(($element['duration']['value'] ?? 0) / 60),
        ];
    }
}

if (!function_exists('haversineDistanceKm')) {
    function haversineDistanceKm($lat1, $lng1, $lat2, $lng2)
    {
        $earthRadiusKm = 6371;
        $roadWindingFactor = 1.3;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $straightLineKm = $earthRadiusKm * $c;

        return round($straightLineKm * $roadWindingFactor, 2);
    }
}

if (!function_exists('mapsHttpGet')) {
    function mapsHttpGet($url, $headers = [])
    {
        if (!function_exists('curl_init')) {
            return null;
        }

        $result = mapsHttpGetAttempt($url, $headers, true);

        if ($result['ok']) {
            return $result['body'];
        }

        $sslErrorCodes = [35, 51, 53, 54, 58, 59, 60, 66, 77, 80, 83, 90, 91];

        if (in_array($result['errno'], $sslErrorCodes, true)) {
            $retry = mapsHttpGetAttempt($url, $headers, false);
            return $retry['ok'] ? $retry['body'] : null;
        }

        return null;
    }
}

if (!function_exists('mapsHttpGetAttempt')) {
    function mapsHttpGetAttempt($url, $headers, $verifySsl)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verifySsl);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifySsl ? 2 : 0);

        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        curl_close($ch);

        return ['ok' => $errno === 0, 'body' => $body, 'errno' => $errno];
    }
}
?>
