<?php

function biomech_ai_config_value(string $key, string $default = ''): string
{
    $value = getenv($key);
    if ($value === false || trim((string)$value) === '') {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    }
    return trim((string)$value);
}

function biomech_ai_absolute_upload_path(string $relative_path): string
{
    $relative_path = ltrim(str_replace('\\', '/', trim($relative_path)), '/');
    if ($relative_path === '' || strpos($relative_path, '..') !== false) {
        return '';
    }
    if (strpos($relative_path, 'uploads/biomech/') !== 0 && strpos($relative_path, 'uploads/biomech_external/') !== 0) {
        return '';
    }
    $target = realpath(__DIR__ . '/../' . $relative_path);
    $base_one = realpath(__DIR__ . '/../uploads/biomech');
    $base_two = realpath(__DIR__ . '/../uploads/biomech_external');
    if (!$target || !is_file($target)) {
        return '';
    }
    $allowed = false;
    foreach ([$base_one, $base_two] as $base) {
        if ($base && strpos($target, $base) === 0) {
            $allowed = true;
            break;
        }
    }
    return $allowed ? $target : '';
}

function biomech_ai_create_audit(mysqli $conn, int $case_id, ?int $upload_id, string $file_path, int $user_id, string $model): int
{
    $stmt = $conn->prepare("INSERT INTO biomech_ai_extractions (case_id, upload_id, file_path, user_id, model, status) VALUES (?, ?, ?, ?, ?, 'pending')");
    if (!$stmt) {
        return 0;
    }
    $upload_id_param = $upload_id;
    $stmt->bind_param("iisis", $case_id, $upload_id_param, $file_path, $user_id, $model);
    $stmt->execute();
    $id = (int)$conn->insert_id;
    $stmt->close();
    return $id;
}

function biomech_ai_update_audit(mysqli $conn, int $audit_id, string $status, $payload = null, string $error = ''): void
{
    if ($audit_id <= 0) {
        return;
    }
    $json = $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE);
    $stmt = $conn->prepare("UPDATE biomech_ai_extractions SET status = ?, extracted_json = ?, error_message = ?, updated_at = NOW() WHERE id = ?");
    if (!$stmt) {
        return;
    }
    $stmt->bind_param("sssi", $status, $json, $error, $audit_id);
    $stmt->execute();
    $stmt->close();
}

function biomech_ai_load_catalog(mysqli $conn): array
{
    $rows = [];
    $res = $conn->query("SELECT id, category, test_name, data_type, parameter_group, unit, aggregation, aggregation_method, trial_count, min_value, max_value FROM biomech_test_catalog ORDER BY category, parameter_group, test_name");
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    return $rows;
}

function biomech_ai_load_case_context(mysqli $conn, int $case_id): array
{
    $context = [
        'case' => null,
        'demographics' => [],
        'existing_values' => [],
        'catalog' => biomech_ai_load_catalog($conn),
    ];

    $case_stmt = $conn->prepare("SELECT bc.id, bc.athlete_id, bc.specialist_id, bc.status, r.full_name, r.gender, r.dob, r.sport FROM biomech_cases bc INNER JOIN registrations r ON r.id = bc.athlete_id WHERE bc.id = ? LIMIT 1");
    if ($case_stmt) {
        $case_stmt->bind_param("i", $case_id);
        $case_stmt->execute();
        $context['case'] = $case_stmt->get_result()->fetch_assoc();
        $case_stmt->close();
    }

    $demo_stmt = $conn->prepare("SELECT parameter_name, value FROM biomech_demographic_data WHERE case_id = ? ORDER BY subcategory, parameter_name");
    if ($demo_stmt) {
        $demo_stmt->bind_param("i", $case_id);
        $demo_stmt->execute();
        $res = $demo_stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $context['demographics'][] = $row;
        }
        $demo_stmt->close();
    }

    $value_stmt = $conn->prepare("SELECT tc.id AS test_catalog_id, tc.category, tc.test_name, sd.trial_1_value, sd.trial_2_value, sd.trial_3_value, sd.trial_4_value, sd.trial_5_value, sd.trial_6_value, sd.final_value, sd.unit, sd.notes FROM biomech_session_data sd INNER JOIN biomech_test_catalog tc ON tc.id = sd.test_catalog_id WHERE sd.case_id = ? ORDER BY tc.category, tc.test_name");
    if ($value_stmt) {
        $value_stmt->bind_param("i", $case_id);
        $value_stmt->execute();
        $res = $value_stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $context['existing_values'][] = $row;
        }
        $value_stmt->close();
    }

    return $context;
}

function biomech_ai_compact_catalog_for_prompt(array $catalog): array
{
    $out = [];
    foreach ($catalog as $row) {
        $out[] = [
            'id' => (int)($row['id'] ?? 0),
            'category' => (string)($row['category'] ?? ''),
            'test_name' => (string)($row['test_name'] ?? ''),
            'data_type' => (string)($row['data_type'] ?? ''),
            'parameter_group' => (string)($row['parameter_group'] ?? ''),
            'unit' => (string)($row['unit'] ?? ''),
            'aggregation_method' => (string)($row['aggregation_method'] ?? ''),
            'trial_count' => (int)($row['trial_count'] ?? 1),
        ];
    }
    return $out;
}

function biomech_ai_metric_schema(): array
{
    return [
        'type' => 'object',
        'additionalProperties' => false,
        'properties' => [
            'metrics' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'properties' => [
                        'detected_metric' => ['type' => 'string'],
                        'matched_test_catalog_id' => ['type' => ['integer', 'null']],
                        'matched_test_name' => ['type' => ['string', 'null']],
                        'value' => ['type' => ['string', 'null']],
                        'unit' => ['type' => ['string', 'null']],
                        'trials' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                        ],
                        'confidence' => ['type' => 'number'],
                        'evidence' => ['type' => 'string'],
                        'warning' => ['type' => ['string', 'null']],
                    ],
                    'required' => ['detected_metric', 'matched_test_catalog_id', 'matched_test_name', 'value', 'unit', 'trials', 'confidence', 'evidence', 'warning'],
                ],
            ],
            'unmatched_metrics' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'properties' => [
                        'detected_metric' => ['type' => 'string'],
                        'value' => ['type' => ['string', 'null']],
                        'unit' => ['type' => ['string', 'null']],
                        'confidence' => ['type' => 'number'],
                        'evidence' => ['type' => 'string'],
                        'warning' => ['type' => ['string', 'null']],
                    ],
                    'required' => ['detected_metric', 'value', 'unit', 'confidence', 'evidence', 'warning'],
                ],
            ],
            'document_summary' => ['type' => 'string'],
        ],
        'required' => ['metrics', 'unmatched_metrics', 'document_summary'],
    ];
}

function biomech_ai_prompt(array $context, string $upload_label): string
{
    $payload = [
        'uploaded_report_label' => $upload_label,
        'athlete_case' => $context['case'],
        'demographics' => $context['demographics'],
        'known_biomech_tests' => biomech_ai_compact_catalog_for_prompt($context['catalog']),
        'existing_values' => $context['existing_values'],
    ];

    return "You are extracting objective biomechanics metrics from a software-generated PDF report. The PDF may contain selectable text, scanned content, images, charts, graphs, tables, screenshots, force-plate plots, jump profiles, balance plots, or movement-analysis images.\n\n"
        . "Task:\n"
        . "1. Read the full PDF, including values shown in tables, labels on charts, graph annotations, and image-based report panels.\n"
        . "2. Extract only objective metrics that can map to the provided known_biomech_tests catalog.\n"
        . "3. Return strict JSON matching the schema. Do not add prose outside JSON.\n"
        . "4. matched_test_catalog_id must be one of the catalog IDs, or null if uncertain.\n"
        . "5. Use confidence 0 to 1. Use confidence below 0.60 when chart/image reading is unclear.\n"
        . "6. Put unclear or unmapped values in unmatched_metrics.\n"
        . "7. Do not invent values. If a chart trend has no readable number, do not extract it as a value.\n\n"
        . "Case/catalog context JSON:\n" . json_encode($payload, JSON_UNESCAPED_UNICODE);
}

function biomech_ai_curl_json(string $url, array $headers, array $payload): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => array_merge($headers, ['Content-Type: application/json']),
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 120,
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $err !== '') {
        throw new RuntimeException('OpenAI request failed: ' . $err);
    }
    $decoded = json_decode((string)$body, true);
    if ($code < 200 || $code >= 300) {
        $message = is_array($decoded) ? (string)($decoded['error']['message'] ?? $body) : (string)$body;
        throw new RuntimeException('OpenAI returned HTTP ' . $code . ': ' . $message);
    }
    if (!is_array($decoded)) {
        throw new RuntimeException('OpenAI returned an unreadable response.');
    }
    return $decoded;
}

function biomech_ai_upload_file(string $api_key, string $absolute_path): string
{
    $ch = curl_init('https://api.openai.com/v1/files');
    $post = [
        'purpose' => 'user_data',
        'file' => new CURLFile($absolute_path, 'application/pdf', basename($absolute_path)),
    ];
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $api_key],
        CURLOPT_POSTFIELDS => $post,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 120,
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $err !== '') {
        throw new RuntimeException('OpenAI file upload failed: ' . $err);
    }
    $decoded = json_decode((string)$body, true);
    if ($code < 200 || $code >= 300 || !is_array($decoded)) {
        $message = is_array($decoded) ? (string)($decoded['error']['message'] ?? $body) : (string)$body;
        throw new RuntimeException('OpenAI file upload returned HTTP ' . $code . ': ' . $message);
    }
    $file_id = (string)($decoded['id'] ?? '');
    if ($file_id === '') {
        throw new RuntimeException('OpenAI file upload did not return a file ID.');
    }
    return $file_id;
}

function biomech_ai_response_text(array $response): string
{
    if (isset($response['output_text']) && is_string($response['output_text'])) {
        return $response['output_text'];
    }
    $chunks = [];
    $walk = static function ($node) use (&$walk, &$chunks): void {
        if (is_array($node)) {
            if (($node['type'] ?? '') === 'output_text' && isset($node['text'])) {
                $chunks[] = (string)$node['text'];
            }
            foreach ($node as $value) {
                $walk($value);
            }
        }
    };
    $walk($response);
    return trim(implode("\n", $chunks));
}

function biomech_ai_extract_pdf_metrics(mysqli $conn, int $case_id, int $upload_id, string $file_path, string $upload_label, int $user_id): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL is required for OpenAI extraction.');
    }
    $api_key = biomech_ai_config_value('OPENAI_API_KEY');
    if ($api_key === '') {
        throw new RuntimeException('OPENAI_API_KEY is not configured on the server.');
    }
    $model = biomech_ai_config_value('BIOMECH_OPENAI_MODEL', 'gpt-5.4');
    $absolute_path = biomech_ai_absolute_upload_path($file_path);
    if ($absolute_path === '') {
        throw new RuntimeException('PDF file could not be found or is outside the allowed upload directory.');
    }
    if (strtolower(pathinfo($absolute_path, PATHINFO_EXTENSION)) !== 'pdf') {
        throw new RuntimeException('Only PDF files can be analyzed by this extractor.');
    }

    $audit_id = biomech_ai_create_audit($conn, $case_id, $upload_id > 0 ? $upload_id : null, $file_path, $user_id, $model);
    try {
        $context = biomech_ai_load_case_context($conn, $case_id);
        $file_id = biomech_ai_upload_file($api_key, $absolute_path);
        $prompt = biomech_ai_prompt($context, $upload_label);
        $response = biomech_ai_curl_json('https://api.openai.com/v1/responses', ['Authorization: Bearer ' . $api_key], [
            'model' => $model,
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_file', 'file_id' => $file_id],
                    ['type' => 'input_text', 'text' => $prompt],
                ],
            ]],
            'text' => [
                'format' => [
                    'type' => 'json_schema',
                    'name' => 'biomech_pdf_metric_extraction',
                    'strict' => true,
                    'schema' => biomech_ai_metric_schema(),
                ],
            ],
        ]);
        $text = biomech_ai_response_text($response);
        $parsed = json_decode($text, true);
        if (!is_array($parsed)) {
            throw new RuntimeException('OpenAI response was not valid JSON.');
        }
        $parsed['audit_id'] = $audit_id;
        $parsed['model'] = $model;
        biomech_ai_update_audit($conn, $audit_id, 'success', $parsed);
        return $parsed;
    } catch (Throwable $e) {
        biomech_ai_update_audit($conn, $audit_id, 'failed', null, $e->getMessage());
        throw $e;
    }
}

function biomech_ai_catalog_by_id(array $catalog): array
{
    $out = [];
    foreach ($catalog as $row) {
        $out[(int)$row['id']] = $row;
    }
    return $out;
}

function biomech_ai_apply_metrics(mysqli $conn, int $case_id, array $metrics, string $file_reference): int
{
    $catalog = biomech_ai_catalog_by_id(biomech_ai_load_catalog($conn));
    $applied = 0;

    foreach ($metrics as $metric) {
        if (!is_array($metric)) {
            continue;
        }
        $test_id = (int)($metric['matched_test_catalog_id'] ?? 0);
        if ($test_id <= 0 || !isset($catalog[$test_id])) {
            continue;
        }
        $confidence = (float)($metric['confidence'] ?? 0);
        if ($confidence < 0.60) {
            continue;
        }
        $meta = $catalog[$test_id];
        $trials = [];
        if (isset($metric['trials']) && is_array($metric['trials'])) {
            foreach ($metric['trials'] as $value) {
                $value = trim((string)$value);
                if ($value !== '') {
                    $trials[] = $value;
                }
            }
        }
        if (empty($trials)) {
            $value = trim((string)($metric['value'] ?? ''));
            if ($value !== '') {
                $trials[] = $value;
            }
        }
        if (empty($trials)) {
            continue;
        }
        $trials = array_slice(array_pad($trials, 6, ''), 0, 6);
        $aggregation_method = (string)($meta['aggregation_method'] ?? biomech_default_aggregation_method((string)$meta['category'], (string)($meta['parameter_group'] ?? ''), (string)($meta['aggregation'] ?? '')));
        $trial_count = ((string)$meta['data_type'] === 'Multiple Trials') ? max(1, min(6, count(array_filter($trials, static fn($v) => trim((string)$v) !== '')))) : 1;
        $final_value = biomech_calculate_final_value(array_slice($trials, 0, $trial_count), $aggregation_method);
        $notes = 'AI extracted from PDF';
        if (!empty($metric['detected_metric'])) {
            $notes .= ': ' . substr((string)$metric['detected_metric'], 0, 160);
        }
        $structured_payload = json_encode([
            'assessment_id' => $case_id,
            'category' => (string)$meta['category'],
            'test_name' => (string)$meta['test_name'],
            'parameter' => (string)$meta['test_name'],
            'unit' => (string)($meta['unit'] ?? ''),
            'aggregation_method' => $aggregation_method,
            'trial_count' => $trial_count,
            'final_value' => $final_value,
            'source_type' => 'external',
            'file_reference' => $file_reference,
            'ai_extraction' => $metric,
        ], JSON_UNESCAPED_UNICODE);

        $stmt = $conn->prepare("INSERT INTO biomech_session_data (case_id, test_catalog_id, trial_1_value, trial_2_value, trial_3_value, trial_4_value, trial_5_value, trial_6_value, file_path, notes, unit, aggregation, aggregation_method, trial_count, final_value, source_type, source_file_reference, structured_payload) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'external', ?, ?) ON DUPLICATE KEY UPDATE trial_1_value=VALUES(trial_1_value), trial_2_value=VALUES(trial_2_value), trial_3_value=VALUES(trial_3_value), trial_4_value=VALUES(trial_4_value), trial_5_value=VALUES(trial_5_value), trial_6_value=VALUES(trial_6_value), file_path=VALUES(file_path), notes=VALUES(notes), unit=VALUES(unit), aggregation=VALUES(aggregation), aggregation_method=VALUES(aggregation_method), trial_count=VALUES(trial_count), final_value=VALUES(final_value), source_type='external', source_file_reference=VALUES(source_file_reference), structured_payload=VALUES(structured_payload)");
        if (!$stmt) {
            continue;
        }
        $t1 = (string)$trials[0];
        $t2 = (string)$trials[1];
        $t3 = (string)$trials[2];
        $t4 = (string)$trials[3];
        $t5 = (string)$trials[4];
        $t6 = (string)$trials[5];
        $unit = (string)($meta['unit'] ?? '');
        $aggregation = (string)($meta['aggregation'] ?? 'NONE');
        $stmt->bind_param("iisssssssssssisss", $case_id, $test_id, $t1, $t2, $t3, $t4, $t5, $t6, $file_reference, $notes, $unit, $aggregation, $aggregation_method, $trial_count, $final_value, $file_reference, $structured_payload);
        if ($stmt->execute()) {
            biomech_replace_assessment_values($conn, $case_id, $meta, array_slice($trials, 0, $trial_count), $final_value, 'external', $file_reference, $aggregation_method);
            $applied++;
        }
        $stmt->close();
    }

    return $applied;
}
