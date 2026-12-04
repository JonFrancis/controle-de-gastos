<?php

namespace App\Services;

use App\Models\PaymentMethod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class BillingPeriodService
{
    public function __construct(private readonly PaymentMethodInvoiceSettingService $invoiceSettings) {}

    public function date(?PaymentMethod $method, CarbonInterface $purchasedAt, ?CarbonInterface $dueDate = null): ?CarbonImmutable
    {
        if ($method === null) {
            return null;
        }
        if ($method->type === PaymentMethod::TYPE_CREDIT) {
            $details = $this->invoiceSettings->detailsFor($method, $purchasedAt);

            return $details === null ? null : CarbonImmutable::instance($details['dueDate'] ?? $details['closingDate']);
        }
        if ($method->type === PaymentMethod::TYPE_LOAN) {
            return $dueDate === null ? null : CarbonImmutable::instance($dueDate);
        }

        return CarbonImmutable::instance($purchasedAt);
    }
}
