<?php

namespace App\Domain\Billing\Services;

use RuntimeException;

/** A billing action cannot run right now; the message is safe to show the user. */
final class BillingUnavailable extends RuntimeException {}
