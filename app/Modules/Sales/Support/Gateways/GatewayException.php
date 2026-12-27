<?php

namespace App\Modules\Sales\Support\Gateways;

use RuntimeException;

/** Square or PayPal said no, or can't be reached. The message is fit for staff to read. */
final class GatewayException extends RuntimeException {}
