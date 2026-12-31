<?php

namespace App\Core;

/**
 * Shared reads and writes for rent payment periods. Every status display goes
 * through here so "this period" means the same thing on all screens. Payments
 * are attached to the property; the tenancy link is only historical detail.
 */
class RentLedger
{
    private const LOOKBACK_PERIODS = 12;

    /** Exempting a period is deliberately limited to admins and landlords. */
    public static function canExempt(array $user): bool
    {
        return \has_role($user, 'admin') || \has_role($user, 'landlord');
    }

    /** @param array<string, mixed> $property */
    public static function dueDay(array $property): int
    {
        return RentPeriod::dueDay($property['rent_due_day'] ?? null);
    }

    /** @return list<array<string, mixed>> */
    private static function paymentRows(int $propertyId): array
    {
        return Database::fetchAll(
            "SELECT p.id, p.property_id, p.property_tenant_id, p.tenant_name_snapshot, p.amount,
                    p.payment_date, p.period_start, p.is_security_deposit, p.archived_at, pt.moved_out_at
             FROM payments p
             LEFT JOIN property_tenant pt ON pt.id = p.property_tenant_id
             WHERE p.property_id = ?",
            [$propertyId]
        );
    }

    /** @return list<array<string, mixed>> */
    private static function exemptionRows(int $propertyId): array
    {
        return Database::fetchAll(
            "SELECT e.property_id, e.property_tenant_id, e.period_start, e.reason
             FROM rent_period_exemptions e
             WHERE e.property_id = ?",
            [$propertyId]
        );
    }

    /** @return list<array<string, mixed>> */
    private static function tenancyRows(int $propertyId): array
    {
        return Database::fetchAll(
            "SELECT pt.id, pt.is_main_tenant, pt.moved_out_at, pt.move_out_date, pt.lease_start, pt.assigned_at,
                    u.archived_at AS tenant_archived_at
             FROM property_tenant pt JOIN users u ON u.id = pt.tenant_id
             WHERE pt.property_id = ?
             ORDER BY COALESCE(pt.lease_start, DATE(pt.assigned_at)), pt.id",
            [$propertyId]
        );
    }

    /**
     * The current, active tenancy (if any), using the app's single definition
     * of an active link: not moved out and the tenant account not archived.
     *
     * @return array<string, mixed>|null
     */
    public static function activeTenancy(int $propertyId): ?array
    {
        return Database::fetch(
            "SELECT pt.id, pt.tenant_id, pt.is_main_tenant, pt.move_out_date,
                    COALESCE(DATE(pt.lease_start), DATE(pt.assigned_at)) AS starts_on
             FROM property_tenant pt JOIN users u ON u.id = pt.tenant_id
             WHERE pt.property_id = ? AND " . Tenancy::activeLinkCondition('pt', 'u') . "
             ORDER BY pt.is_main_tenant DESC, pt.id LIMIT 1",
            [$propertyId]
        );
    }

    /** @param array<string, mixed> $payment */
    private static function periodOf(array $payment, int $dueDay): string
    {
        $periodStart = (string) ($payment['period_start'] ?? '');
        return $periodStart !== ''
            ? $periodStart
            : RentPeriod::forDate((string) $payment['payment_date'], $dueDay);
    }

    /** @param array<string, mixed> $payment */
    private static function countsForPayment(array $payment): bool
    {
        // A scheduled move-out archives every payment of that tenancy, and a
        // hard delete clears the tenancy link. Both are history, not reversals.
        return empty($payment['archived_at'])
            || !empty($payment['moved_out_at'])
            || empty($payment['property_tenant_id']);
    }

    /**
     * Whether a tenancy actually covered this period. Payments, deposits and
     * archived rows are history only; they never make a vacant period owed.
     *
     * @param list<array<string, mixed>> $tenancies
     */
    private static function periodIsOccupied(string $start, string $end, array $tenancies): bool
    {
        foreach ($tenancies as $tenancy) {
            $startsOn = !empty($tenancy['lease_start'])
                ? substr((string) $tenancy['lease_start'], 0, 10)
                : substr((string) $tenancy['assigned_at'], 0, 10);
            if (!empty($tenancy['moved_out_at'])) {
                $endsOn = substr((string) $tenancy['moved_out_at'], 0, 10);
            } elseif (!empty($tenancy['tenant_archived_at'])) {
                $endsOn = substr((string) $tenancy['tenant_archived_at'], 0, 10);
            } elseif (!empty($tenancy['move_out_date'])) {
                $endsOn = substr((string) $tenancy['move_out_date'], 0, 10);
            } else {
                $endsOn = (new \DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d');
            }
            if ($end >= $startsOn && $start <= $endsOn) {
                return true;
            }
        }
        return false;
    }

    private static function nextMonthDate(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('first day of next month')->format('Y-m-d');
    }

    public static function validPeriodStart(string $start, int $dueDay): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1
            && (int) substr($start, 8, 2) === $dueDay
            && $start === RentPeriod::forDate($start, $dueDay);
    }

    public static function isExempt(int $propertyId, string $start): bool
    {
        return Database::fetch(
            "SELECT 1 FROM rent_period_exemptions WHERE property_id = ? AND period_start = ?",
            [$propertyId, $start]
        ) !== null;
    }

    public static function exempt(int $propertyId, ?int $propertyTenantId, string $start, int $userId, string $reason): void
    {
        Database::execute(
            "INSERT INTO rent_period_exemptions (property_id, property_tenant_id, period_start, reason, marked_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE reason = VALUES(reason), marked_by = VALUES(marked_by),
                property_tenant_id = VALUES(property_tenant_id), updated_at = NOW()",
            [$propertyId, $propertyTenantId, $start, $reason !== '' ? $reason : null, $userId]
        );
    }

    public static function unexempt(int $propertyId, string $start): void
    {
        Database::execute(
            "DELETE FROM rent_period_exemptions WHERE property_id = ? AND period_start = ?",
            [$propertyId, $start]
        );
    }

    /**
     * Every period with rent data, plus the current and next one. Rows for
     * past tenancies stay in the list so no payment history is lost. Vacant
     * periods keep their history but are never marked as expected.
     *
     * @param array<string, mixed> $property
     * @return list<array<string, mixed>>
     */
    public static function periods(int $propertyId, array $property): array
    {
        $dueDay = self::dueDay($property);
        $rent = (float) ($property['rent_amount'] ?? 0);
        $tenancies = self::tenancyRows($propertyId);
        $payments = self::paymentRows($propertyId);
        $exemptions = self::exemptionRows($propertyId);
        $active = self::activeTenancy($propertyId);

        $dates = [date('Y-m-d')];
        foreach ($tenancies as $tenancy) {
            if (!empty($tenancy['lease_start'])) {
                $dates[] = substr((string) $tenancy['lease_start'], 0, 10);
            }
            if (!empty($tenancy['assigned_at'])) {
                $dates[] = substr((string) $tenancy['assigned_at'], 0, 10);
            }
            if (!empty($tenancy['move_out_date'])) {
                $dates[] = substr((string) $tenancy['move_out_date'], 0, 10);
            }
        }
        foreach ($payments as $payment) {
            $dates[] = substr((string) $payment['payment_date'], 0, 10);
            if (!empty($payment['period_start'])) {
                $dates[] = (string) $payment['period_start'];
            }
        }
        foreach ($exemptions as $exemption) {
            $dates[] = (string) $exemption['period_start'];
        }

        $horizonEndDate = (new \DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d');
        $activeMoveOutDate = !empty($active['move_out_date']) ? substr((string) $active['move_out_date'], 0, 10) : '';
        if ($activeMoveOutDate !== '' && $activeMoveOutDate <= $horizonEndDate) {
            $horizonEndDate = $activeMoveOutDate;
        }
        if ($active !== null) {
            $dates[] = $horizonEndDate;
        }

        sort($dates);

        $first = RentPeriod::forDate($dates[0], $dueDay);
        $last = RentPeriod::forDate(self::nextMonthDate($dates[count($dates) - 1]), $dueDay);

        $currentStart = RentPeriod::forDate(date('Y-m-d'), $dueDay);
        $rows = [];
        foreach (RentPeriod::starts($first, $last, $dueDay) as $start) {
            $paid = 0.0;
            $paymentCount = 0;
            foreach ($payments as $payment) {
                if (!empty($payment['is_security_deposit']) || !self::countsForPayment($payment)) {
                    continue;
                }
                if (self::periodOf($payment, $dueDay) === $start) {
                    $paid += (float) $payment['amount'];
                    $paymentCount++;
                }
            }

            $exemption = null;
            foreach ($exemptions as $candidate) {
                if ((string) $candidate['period_start'] === $start) {
                    $exemption = $candidate;
                    break;
                }
            }

            $end = RentPeriod::end($start, $dueDay);
            $occupied = $active !== null || $start < $currentStart
                ? self::periodIsOccupied($start, $end, $tenancies)
                : false;
            if ($rent <= 0) {
                $status = 'not_set';
            } elseif (!$occupied) {
                $status = 'vacant';
            } elseif ($exemption !== null) {
                $status = 'exempt';
            } elseif ($paid >= $rent) {
                $status = 'paid';
            } elseif ($paid > 0) {
                $status = 'partial';
            } else {
                $status = 'unpaid';
            }

            $rows[] = [
                'start' => $start,
                'end' => $end,
                'label' => RentPeriod::label($start, $dueDay),
                'paid_amount' => $paid,
                'payment_count' => $paymentCount,
                'status' => $status,
                'expected' => $occupied && $rent > 0,
                'exempt' => $exemption !== null,
                'exempt_reason' => $exemption['reason'] ?? null,
                'property_tenant_id' => (int) ($active['id'] ?? 0),
            ];
        }
        return $rows;
    }

    /**
     * Status of the period containing today. A property with no active tenant
     * expects no rent and reports 'vacant'.
     *
     * @param array<string, mixed> $property
     * @return array<string, mixed>
     */
    public static function status(int $propertyId, array $property): array
    {
        $start = RentPeriod::forDate(date('Y-m-d'), self::dueDay($property));
        $fallback = [
            'start' => $start,
            'end' => RentPeriod::end($start, self::dueDay($property)),
            'label' => RentPeriod::label($start, self::dueDay($property)),
            'paid_amount' => 0.0,
            'payment_count' => 0,
            'status' => self::activeTenancy($propertyId) === null ? 'vacant' : 'unpaid',
            'expected' => false,
            'exempt' => false,
        ];
        $active = self::activeTenancy($propertyId);
        if ($active === null) {
            $fallback['status'] = (float) ($property['rent_amount'] ?? 0) > 0 ? 'vacant' : 'not_set';
            return $fallback;
        }
        foreach (self::periods($propertyId, $property) as $row) {
            if ($row['start'] === $start) {
                return $row;
            }
        }
        return $fallback;
    }

    /**
     * Default to the period after the most recent paid-in-full period.
     * If no paid-in-full period is found, default to the current period.
     *
     * @param array<string, mixed> $property
     */
    public static function defaultPeriod(int $propertyId, array $property, int $propertyTenantId): string
    {
        $dueDay = self::dueDay($property);
        $rent = (float) ($property['rent_amount'] ?? 0);
        $today = date('Y-m-d');
        $current = RentPeriod::forDate($today, $dueDay);
        if ($rent <= 0) {
            return $current;
        }

        $tenancyStart = null;
        $tenancies = self::tenancyRows($propertyId);
        foreach ($tenancies as $tenancy) {
            if ((int) $tenancy['id'] === $propertyTenantId) {
                $tenancyStart = !empty($tenancy['lease_start'])
                    ? substr((string) $tenancy['lease_start'], 0, 10)
                    : substr((string) $tenancy['assigned_at'], 0, 10);
                break;
            }
        }

        $payments = self::paymentRows($propertyId);
        $exemptions = self::exemptionRows($propertyId);
        $mostRecentPaid = null;

        for ($i = self::LOOKBACK_PERIODS; $i >= 0; $i--) {
            $start = RentPeriod::offset($current, -$i, $dueDay);
            if ($start > $today) {
                continue;
            }
            if ($tenancyStart !== null && RentPeriod::end($start, $dueDay) < $tenancyStart) {
                continue;
            }
            $isExempt = false;
            foreach ($exemptions as $exemption) {
                if ((string) $exemption['period_start'] === $start) {
                    $isExempt = true;
                    break;
                }
            }
            if ($isExempt) {
                continue;
            }
            $paid = 0.0;
            foreach ($payments as $payment) {
                if ((int) ($payment['property_tenant_id'] ?? 0) !== $propertyTenantId) {
                    continue;
                }
                if (!empty($payment['is_security_deposit']) || !empty($payment['archived_at'])) {
                    continue;
                }
                if (self::periodOf($payment, $dueDay) === $start) {
                    $paid += (float) $payment['amount'];
                }
            }
            if ($paid >= $rent) {
                $mostRecentPaid = $start;
            }
        }

        if ($mostRecentPaid !== null) {
            $candidate = RentPeriod::offset($mostRecentPaid, 1, $dueDay);
            $active = self::activeTenancy($propertyId);
            $horizonEndDate = (new \DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d');
            $activeMoveOutDate = !empty($active['move_out_date']) ? substr((string) $active['move_out_date'], 0, 10) : '';
            if ($activeMoveOutDate !== '' && $activeMoveOutDate <= $horizonEndDate) {
                $horizonEndDate = $activeMoveOutDate;
            }
            $maxPeriod = RentPeriod::forDate($horizonEndDate, $dueDay);
            if ($candidate > $maxPeriod) {
                return $maxPeriod;
            }
            return $candidate;
        }

        return $current;
    }
}
