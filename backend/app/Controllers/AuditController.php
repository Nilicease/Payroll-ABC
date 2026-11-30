<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;

/**
 * Exposes a bounded, administrator-only view of audit events.
 */
final class AuditController
{
    public function __construct(
        private AuditRepository $audit,
        private AccessControl $access
    ) {
    }

    public function list(): string
    {
        if ($this->access->userFor(['admin']) === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required.');
        }
        return ApiResponse::json('success', 'Audit log retrieved.', ['audit' => $this->audit->latest()]);
    }
}
