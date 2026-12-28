<?php

declare(strict_types=1);

namespace App\Exceptions;

use LogicException;

/** Tenant data was touched without a tenant context, or across tenants. Always a bug. */
class TenantContextException extends LogicException {}
