<?php

namespace App\Exceptions;

use RuntimeException;

/** A customer-facing cart validation failure; its message is safe to show. */
class CartException extends RuntimeException {}
