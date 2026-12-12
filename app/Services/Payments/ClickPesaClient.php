<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ClickPesaClient
{
    private const TOKEN_CACHE_KEY = 'clickpesa.token';

    public function isConfigured(): bool
    {
        return filled(config('services.clickpesa.client_id')) && filled(config('services.clickpesa.api_key'));
    }

    public function generateCheckoutLink(array $body): array
    {
        $body = array_filter($body, fn ($v) => $v !== null && $v !== '');
        if ($key = config('services.clickpesa.checksum_key')) {
            $body['checksum'] = self::checksum($body, $key);
        }

        $response = $this->authed(fn (PendingRequest $http) => $http->post('/checkout-link/generate-checkout-url', $body));

        $link = $response->json('checkoutLink');
        if (! $response->successful() || ! is_string($link) || ! str_starts_with($link, 'https://')) {
            throw new ClickPesaException('ClickPesa did not return a checkout link (HTTP '.$response->status().').', $response->json() ?? []);
        }

        return $response->json();
    }

    public function queryPayments(string $orderReference): array
    {
        $response = $this->authed(fn (PendingRequest $http) => $http->get('/payments/'.rawurlencode($orderReference)));

        if ($response->status() === 404) {
            return [];
        }
        if (! $response->successful()) {
            throw new ClickPesaException('ClickPesa payment query failed (HTTP '.$response->status().').', $response->json() ?? []);
        }

        $data = $response->json();

        return is_array($data) && array_is_list($data) ? $data : (is_array($data) ? [$data] : []);
    }

    public static function checksum(array $payload, string $key): string
    {
        unset($payload['checksum'], $payload['checksumMethod']);

        return hash_hmac('sha256', json_encode(self::sortRecursive($payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $key);
    }

    private static function sortRecursive(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $k => $v) {
            if (is_array($v)) {
                $value[$k] = self::sortRecursive($v);
            }
        }

        return $value;
    }

    private function token(bool $fresh = false): string
    {
        if ($fresh) {
            Cache::forget(self::TOKEN_CACHE_KEY);
        }

        return Cache::remember(self::TOKEN_CACHE_KEY, now()->addMinutes(55), function () {
            $response = $this->http()->withHeaders([
                'client-id' => config('services.clickpesa.client_id'),
                'api-key' => config('services.clickpesa.api_key'),
            ])->post('/generate-token');

            $token = $response->json('token');
            if (! $response->successful() || ! is_string($token) || $token === '') {
                throw new ClickPesaException('Could not authenticate with ClickPesa (HTTP '.$response->status().'). Check CLICKPESA_CLIENT_ID / CLICKPESA_API_KEY.');
            }

            return str_starts_with($token, 'Bearer ') ? $token : 'Bearer '.$token;
        });
    }

    private function authed(callable $call): Response
    {
        if (! $this->isConfigured()) {
            throw new ClickPesaException('ClickPesa credentials are not configured.');
        }

        $response = $call($this->http()->withHeaders(['Authorization' => $this->token()]));

        if ($response->status() === 401) {
            $response = $call($this->http()->withHeaders(['Authorization' => $this->token(fresh: true)]));
        }

        return $response;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.clickpesa.base_url'), '/'))
            ->acceptJson()
            ->asJson()
            ->timeout(config('services.clickpesa.timeout', 20))
            ->connectTimeout(10);
    }
}
