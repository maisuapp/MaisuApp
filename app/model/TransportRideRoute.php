<?php

namespace App\model;

use Illuminate\Database\Eloquent\Model;

class TransportRideRoute extends Model
{
    protected $table = 'transport_ride_route';

    public function get_coordinates($origin_waypoint, $destination)
    {
        $mapKey = config('services.google_maps.api_key');
        if (!$mapKey) {
            return json_encode(['status' => 'REQUEST_DENIED', 'error_message' => 'Google Maps API key is not configured.']);
        }

        $details = 'https://maps.googleapis.com/maps/api/directions/json?' . http_build_query([
            'origin' => $origin_waypoint,
            'destination' => $destination,
            'mode' => 'DRIVING',
            'key' => $mapKey,
        ]);
        $context = stream_context_create(['http' => ['timeout' => 8]]);
        $json = @file_get_contents($details, false, $context);

        return $json !== false
            ? $json
            : json_encode(['status' => 'UNKNOWN_ERROR', 'error_message' => 'Google Maps request failed.']);
    }
}
