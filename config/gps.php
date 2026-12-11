<?php

/*
 * Customer GPS delivery location & live sharing (Leaflet + OpenStreetMap, no paid APIs).
 */
return [

    // Map tiles. tile.openstreetmap.org is fine for light use with attribution (OSM tile usage policy);
    // for heavier production traffic set MAP_TILE_URL to a compliant provider (e.g. your own tile server,
    // MapTiler/Stadia/Thunderforest key-based URL) and its attribution.
    'tiles' => [
        'url' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('MAP_TILE_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap</a> contributors'),
        'max_zoom' => (int) env('MAP_TILE_MAX_ZOOM', 19),
    ],

    // Map centre when there is no point yet (Dar es Salaam).
    'default_center' => [-6.7924, 39.2083],

    // Accepted coordinates (Tanzania, with a margin). Anything outside is rejected as invalid.
    'bounds' => ['lat_min' => -12.2, 'lat_max' => -0.8, 'lng_min' => 29.0, 'lng_max' => 41.0],

    // Points less accurate than this (metres) are refused; above "warn" the customer is asked to retry outdoors.
    'max_accuracy_m' => (int) env('GPS_MAX_ACCURACY_M', 3000),
    'warn_accuracy_m' => (int) env('GPS_WARN_ACCURACY_M', 100),

    // Live sharing: session length, minimum seconds between stored updates, movement (m) below which
    // an update is treated as a duplicate unless "heartbeat" seconds have passed.
    'live' => [
        'session_minutes' => (int) env('GPS_LIVE_SESSION_MINUTES', 60),
        'min_interval_seconds' => (int) env('GPS_LIVE_MIN_INTERVAL', 5),
        'min_movement_m' => (int) env('GPS_LIVE_MIN_MOVEMENT_M', 8),
        'heartbeat_seconds' => (int) env('GPS_LIVE_HEARTBEAT', 60),
        'poll_seconds' => (int) env('GPS_LIVE_POLL_SECONDS', 10),   // rider/care map refresh when WebSockets are unavailable
    ],

    // Privacy: live trail points are deleted after this many days (shared pins stay with the order).
    'retention_days' => (int) env('GPS_RETENTION_DAYS', 30),
];
