<?php
/**
 * Known package session totals (must stay aligned with complete_payment.php).
 *
 * @return array{physio:int,snc:int,psych:int}
 */
declare(strict_types=1);

function patient_package_catalog_session_totals(string $packageLabel): array
{
    $k = strtolower(trim($packageLabel));
    if ($k === '') {
        return ['physio' => 0, 'snc' => 0, 'psych' => 0];
    }
    $k = str_replace([' ', '-'], '_', $k);
    $k = preg_replace('/_+/', '_', $k);

    switch ($k) {
        case 'rehab_1week':
            return ['physio' => 7, 'snc' => 0, 'psych' => 0];
        case 'rehab_15day':
            return ['physio' => 15, 'snc' => 0, 'psych' => 0];
        case 'rehab_1month':
            return ['physio' => 30, 'snc' => 0, 'psych' => 0];
        case 'snc_1month':
            return ['physio' => 0, 'snc' => 16, 'psych' => 0];
        case 'integrated_performance':
            return ['physio' => 4, 'snc' => 16, 'psych' => 8];
        default:
            return ['physio' => 0, 'snc' => 0, 'psych' => 0];
    }
}
