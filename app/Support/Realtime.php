<?php

namespace App\Support;

/** Browser-side settings for maps and live updates (no secrets: the Reverb app key is public by design). */
final class Realtime
{
    /** Reverb connection for Laravel Echo, or null when WebSockets are not configured (maps then poll). */
    public static function echoConfig(): ?array
    {
        if (config('broadcasting.default') !== 'reverb' || blank(config('broadcasting.connections.reverb.key'))) {
            return null;
        }
        $o = config('broadcasting.connections.reverb.options', []);
        $scheme = $o['scheme'] ?? 'https';
        $port = (int) ($o['port'] ?? ($scheme === 'https' ? 443 : 80));

        return [
            'broadcaster' => 'reverb',
            'key' => config('broadcasting.connections.reverb.key'),
            'wsHost' => $o['host'] ?? request()->getHost(),
            'wsPort' => $port,
            'wssPort' => $port,
            'forceTLS' => $scheme === 'https',
            'enabledTransports' => ['ws', 'wss'],
            'authEndpoint' => url('/broadcasting/auth'),
        ];
    }

    public static function mapConfig(): array
    {
        return [
            'tiles' => [
                'url' => config('gps.tiles.url'),
                'attribution' => config('gps.tiles.attribution'),
                'maxZoom' => (int) config('gps.tiles.max_zoom', 19),
            ],
            'center' => config('gps.default_center'),
            'timezone' => config('app.timezone'),
            'warnAccuracy' => (int) config('gps.warn_accuracy_m', 100),
            'maxAccuracy' => (int) config('gps.max_accuracy_m', 3000),
            'live' => [
                'minInterval' => (int) config('gps.live.min_interval_seconds', 5),
                'poll' => (int) config('gps.live.poll_seconds', 10),
            ],
            'echo' => self::echoConfig(),
        ];
    }
}
