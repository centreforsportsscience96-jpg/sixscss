<?php
declare(strict_types=1);

/**
 * Stable fingerprint for Today's Queue (matches specialist_dashboard $today_queue_list items).
 *
 * @param array<int, array<string, mixed>> $today_queue_list
 */
function specialist_queue_sig_from_today_list(array $today_queue_list): string
{
    $keys = [];
    foreach ($today_queue_list as $item) {
        $row = $item['row'] ?? [];
        $rid = (int) ($row['id'] ?? 0);
        if ($rid <= 0) {
            continue;
        }
        $startTs = (int) ($item['start_ts'] ?? 0);
        if ($startTs <= 0) {
            continue;
        }
        $keys[] = $rid . '|' . date('Y-m-d H:i', $startTs);
    }
    sort($keys, SORT_STRING);

    return md5(implode(',', $keys));
}
