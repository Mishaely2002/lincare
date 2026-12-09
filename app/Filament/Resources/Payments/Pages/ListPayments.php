<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Payments\PaymentResource;
use Filament\Resources\Pages\ListRecords;

class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;

    public function getSubheading(): ?string
    {
        return app(\App\Services\Payments\ClickPesaClient::class)->isConfigured()
            ? null
            : 'ClickPesa is NOT configured (CLICKPESA_CLIENT_ID / CLICKPESA_API_KEY missing in .env). Customers cannot pay or place orders.';
    }
}