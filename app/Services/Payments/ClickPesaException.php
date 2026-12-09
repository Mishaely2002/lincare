<?php

namespace App\Services\Payments;

use RuntimeException;

class ClickPesaException extends RuntimeException
{
    public function __construct(string $message, public array $context = [])
    {
        parent::__construct($message);
    }
}
