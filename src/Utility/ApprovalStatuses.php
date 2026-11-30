<?php

namespace Drupal\esn_membership_manager\Utility;

use Drupal\esn_membership_manager\Object\Status;

class ApprovalStatuses
{
    public const string Pending = 'Pending';
    public const string Approved = 'Approved';
    public const string Rejected = 'Rejected';
    public const string Paid = 'Paid';
    public const string Issued = 'Issued';
    public const string Delivered = 'Delivered';
    public const string Blacklisted = 'Blacklisted';

    public const array PositiveStatuses = [
        self::Approved,
        self::Paid,
        self::Issued,
        self::Delivered,
    ];

    public const array PaidStatuses = [
        self::Paid,
        self::Issued,
        self::Delivered,
    ];

    public const array NegativeStatuses = [
        self::Rejected,
    ];

    public const array PendingStatuses = [
        self::Pending,
    ];

    public const array AuxiliaryStatuses = [
        self::Blacklisted,
    ];

    /**
     * @return Status[]
     */
    public static function getStatuses(string $status): array
    {
        $statuses = [];

        $reasonsSplit = str_contains($status, '/') ? explode('/', $status) : [$status];
        foreach ($reasonsSplit as $reason) {
            $reasonParts = explode('-', $reason);
            $statuses[] = new Status(
                trim($reasonParts[0]),
                trim($reasonParts[1] ?? ''),
                trim($reasonParts[2] ?? '')
            );
        }
        return $statuses;
    }

    public static function getDominantStatus(string $rawStatus): Status
    {
        if (!str_contains($rawStatus, '/')) {
            preg_match('/^([a-zA-Z]+)/', $rawStatus, $matches);
            return new Status($matches[1] ?? $rawStatus);
        }

        $statuses = self::getStatuses($rawStatus);

        $hasPending = false;
        $positiveIndex = -1;
        $hasBlacklisted = false;

        foreach ($statuses as $status) {
            if (in_array($status->status, self::NegativeStatuses)) {
                return $status->clearIssue();
            }
            if ($status->status == self::Blacklisted) {
                $hasBlacklisted = true;
                continue;
            }
            if (in_array($status->status, self::PendingStatuses)) {
                $hasPending = true;
                continue;
            }
            $index = array_search($status->status, self::PositiveStatuses);
            if ($index !== false && $index > $positiveIndex) {
                $positiveIndex = $index;
            }
        }

        if ($hasBlacklisted) {
            return new Status(self::Blacklisted);
        }
        if ($hasPending) {
            return new Status(self::Pending);
        }
        if ($positiveIndex > -1) {
            return new Status(self::PositiveStatuses[$positiveIndex]);
        }
        return self::getDominantStatus($statuses[0]->status);
    }

    private static function checkApprovalStatusIssue(string $currentDominant, string $newStatus, array $categoryStatuses): ?string
    {
        if ($newStatus === $categoryStatuses[0]) {
            if (!in_array($currentDominant, self::PendingStatuses)) {
                return 'This application already been approved or rejected.';
            }
        } else {
            if ($currentDominant === $newStatus) {
                return 'This status has already been applied.';
            }
            for ($i = 1; $i < count($categoryStatuses) - 1; $i++) {
                if ($categoryStatuses[$i] === $newStatus) {
                    if ($currentDominant !== $categoryStatuses[$i - 1]) {
                        return 'This status has been applied out of order.';
                    } else {
                        break;
                    }
                }
            }
        }
        return null;
    }

    public static function canAddStatus(string $currentRawStatus, string $newStatus): ?string
    {
        $currentDominant = self::getDominantStatus($currentRawStatus);

        $newDominant = self::getDominantStatus($newStatus);
        if (in_array($newDominant->status, self::PositiveStatuses)) {
            $issue = self::checkApprovalStatusIssue($currentDominant->status, $newDominant->status, self::PositiveStatuses);
            if (!empty($issue)) {
                return $issue;
            }
        } elseif (in_array($newDominant->status, self::NegativeStatuses)) {
            $issue = self::checkApprovalStatusIssue($currentDominant->status, $newDominant->status, self::NegativeStatuses);
            if (!empty($issue)) {
                return $issue;
            }
        } elseif (in_array($newDominant->status, self::AuxiliaryStatuses)) {
            if (in_array($currentDominant->status, self::PendingStatuses)) {
                return 'This status cannot be applied to a pending application.';
            }
        }
        return null;
    }

    public static function addStatus(string $currentRawStatus, string $newStatus): string
    {
        return "$currentRawStatus/$newStatus";
    }

    public static function removeStatus(string $currentRawStatus, string $statusToRemove): string
    {
        $newStatus = str_replace($statusToRemove, '', $currentRawStatus);
        return trim(str_replace('//', '/', $newStatus), "/");
    }
}