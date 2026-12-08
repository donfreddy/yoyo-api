<?php

namespace App\Services\Payment;

use RuntimeException;

/** The request did not come from the provider (bad or missing signature). */
class InvalidWebhookException extends RuntimeException {}
