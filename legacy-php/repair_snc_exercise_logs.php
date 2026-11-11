<?php
require_once __DIR__ . '/config/db.php';
declare(strict_types=1);

function pick_assoc(array $source, array $keys, string $default = ''): string
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $source)) {
            return trim((string) $source[$key]);
        }
    }

    $normalized = [];
    foreach ($source as $source_key => $source_value) {
        $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', (string) $source_key));
        $normalized[$nk] = $source_value;
    }

    foreach ($keys as $key) {
        $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', $key));
        if (array_key_exists($nk, $normalized)) {
            return trim((string) $normalized[$nk]);
        }
    }

    return $default;
}

function pick_row_first_non_empty(array $row, array $keys, $default = '')
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $row)) {
            $value = $row[$key];
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($value !== '' && $value !== null) {
                return $value;
            }
        }
    }

    $normalized = [];
    foreach ($row as $source_key => $source_value) {
        $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', (string) $source_key));
        if ($nk !== '') {
            $normalized[$nk] = $source_value;
        }
    }

    foreach ($keys as $key) {
        $nk = strtolower((string) preg_replace('/[^a-z0-9]/', '', $key));
        if (!array_key_exists($nk, $normalized)) {
            continue;
        }
        $value = $normalized[$nk];
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value !== '' && $value !== null) {
            return $value;
        }
    }

    return $default;
}

function decode_json_variants($raw)
{
    if (!is_string($raw)) {
        return is_array($raw) ? $raw : null;
    }

    $base = trim($raw);
    if ($base === '') {
        return null;
    }

    $candidates = [$base];
    $candidates[] = ltrim($base, "'\xEF\xBB\xBF");
    $candidates[] = stripslashes($base);
    $candidates[] = str_replace('""', '"', $base);

    if (strlen($base) >= 2 && $base[0] === '"' && substr($base, -1) === '"') {
        $unquoted = substr($base, 1, -1);
        $unquoted = str_replace(['\\"', '""'], ['"', '"'], $unquoted);
        $candidates[] = $unquoted;
        $candidates[] = stripslashes($unquoted);
    }

    foreach ($candidates as $candidate) {
        $decoded = json_decode((string) $candidate, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            continue;
        }
        if (is_string($decoded)) {
            $decoded2 = json_decode($decoded, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded2;
            }
        }
        return $decoded;
    }

    return null;
}

function normalize_exercises($raw): array
{
    $decoded = decode_json_variants($raw);
    if ($decoded === null) {
        return [];
    }
    if (is_array($decoded) && isset($decoded['exercises']) && is_array($decoded['exercises'])) {
        $decoded = $decoded['exercises'];
    }
    if (!is_array($decoded)) {
        return [];
    }
    if (array_keys($decoded) !== range(0, count($decoded) - 1)) {
        $decoded = [$decoded];
    }

    $rows = [];
    foreach ($decoded as $item) {
        if (is_string($item)) {
            $item = decode_json_variants($item);
        }
        if (!is_array($item)) {
            continue;
        }
        $name = pick_assoc($item, ['exercise_name', 'exerciseName', 'name', 'exercise']);
        if ($name === '') {
            continue;
        }
        $rows[] = [
            'exercise_name' => $name,
            'sets' => pick_assoc($item, ['sets', 'set', 'set_count']),
            'reps' => pick_assoc($item, ['reps', 'rep', 'repetitions']),
            'load' => pick_assoc($item, ['load', 'load_kg', 'loadKg', 'weight', 'weight_kg']),
            'rest' => pick_assoc($item, ['rest', 'rest_sec', 'restSec', 'rest_seconds']),
            'time' => pick_assoc($item, ['time', 'time_seconds', 'time_sec']),
            'distance' => pick_assoc($item, ['distance', 'distance_m', 'distance_meters'])
        ];
    }

    return $rows;
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    fwrite(STDERR, "Database connection failed.\n");
    exit(1);
}
$conn->set_charset('utf8mb4');

$q = $conn->query("\n    SELECT id, exercise_log, report_payload, performance_metrics\n    FROM snc_session_reports\n    WHERE report_payload IS NOT NULL\n");
if (!$q) {
    fwrite(STDERR, "Failed to query reports: " . $conn->error . "\n");
    $conn->close();
    exit(1);
}

$update = $conn->prepare("UPDATE snc_session_reports SET exercise_log = ?, performance_metrics = ? WHERE id = ?");
if (!$update) {
    fwrite(STDERR, "Failed to prepare update: " . $conn->error . "\n");
    $conn->close();
    exit(1);
}

$checked = 0;
$updated = 0;

while ($row = $q->fetch_assoc()) {
    $checked++;
    $id = (int) ($row['id'] ?? 0);

    $existing_norm = normalize_exercises((string) ($row['exercise_log'] ?? ''));
    $source_norm = $existing_norm;

    if (empty($source_norm)) {
        $payload = decode_json_variants((string) ($row['report_payload'] ?? ''));
        if (is_array($payload)) {
            $raw_from_payload = pick_row_first_non_empty($payload, ['exercise_log', 'exercise log', 'exercises', 'Exercises', 'exerciseData', 'ExerciseData'], []);
            $source_norm = normalize_exercises($raw_from_payload);
        }
    }

    if (empty($source_norm)) {
        continue;
    }

    $existing_json = json_encode($existing_norm, JSON_UNESCAPED_UNICODE);
    $source_json = json_encode($source_norm, JSON_UNESCAPED_UNICODE);

    if ($existing_json === $source_json && !empty($row['performance_metrics'])) {
        continue;
    }

    $perf_json = json_encode(['exercises' => $source_norm], JSON_UNESCAPED_UNICODE);
    $update->bind_param('ssi', $source_json, $perf_json, $id);
    if ($update->execute()) {
        $updated++;
    }
}

$update->close();
$q->close();
$conn->close();

echo "Checked: {$checked}\n";
echo "Updated: {$updated}\n";
