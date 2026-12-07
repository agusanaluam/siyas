<?php

namespace App\Services;

final class ProgramActivityReportReceiptPathValidator
{
    public static function isValid(?string $path, int $campaignId, int $reportId): bool
    {
        if (! is_string($path) || str_contains($path, '\\')) {
            return false;
        }

        $matches = [];
        if (preg_match('#\Areport-receipts/(\d+)/(\d+)/([A-Za-z0-9][A-Za-z0-9._-]*)\z#D', $path, $matches) !== 1) {
            return false;
        }

        return (int) $matches[1] === $campaignId
            && (int) $matches[2] === $reportId
            && $matches[3] !== '.'
            && $matches[3] !== '..'
            && ! str_contains($matches[3], '..');
    }
}
