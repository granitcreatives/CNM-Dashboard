<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce\Exceptions;

use RuntimeException;

/**
 * Thrown when required payment gateway credentials or secrets are unconfigured.
 */
class CommerceConfigurationException extends RuntimeException {}
