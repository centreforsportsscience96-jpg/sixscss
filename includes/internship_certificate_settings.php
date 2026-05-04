<?php
/**
 * Global internship certificate settings (coordinator-managed).
 * Stored in app_settings (same table as mentor_management_enabled).
 */

function internship_cert_settings_ensure_table(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS app_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL,
        setting_value TEXT,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_setting_key (setting_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/**
 * @return list<string>
 */
function internship_cert_get_program_options(mysqli $conn): array
{
    internship_cert_settings_ensure_table($conn);
    $r = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'internship_cert_program_options' LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $row = $r->fetch_assoc();
        $decoded = json_decode((string)($row['setting_value'] ?? '[]'), true);
        if (is_array($decoded)) {
            $out = [];
            foreach ($decoded as $line) {
                $t = trim((string)$line);
                if ($t !== '') {
                    $out[] = $t;
                }
            }
            if (!empty($out)) {
                return array_values(array_unique($out));
            }
        }
    }
    return ['Internship Program'];
}

/**
 * @return array{coordinator_name: string, director_name: string}
 */
function internship_cert_get_general_defaults(mysqli $conn): array
{
    internship_cert_settings_ensure_table($conn);
    $defaults = ['coordinator_name' => 'Gayatri', 'director_name' => 'Antony Chacko', 'director_signature' => ''];
    $r = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'internship_cert_general' LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $row = $r->fetch_assoc();
        $decoded = json_decode((string)($row['setting_value'] ?? '{}'), true);
        if (is_array($decoded)) {
            if (!empty($decoded['coordinator_name'])) {
                $defaults['coordinator_name'] = trim((string)$decoded['coordinator_name']);
            }
            if (!empty($decoded['director_name'])) {
                $defaults['director_name'] = trim((string)$decoded['director_name']);
            }
            if (!empty($decoded['director_signature'])) {
                $defaults['director_signature'] = trim((string)$decoded['director_signature']);
            }
        }
    }
    return $defaults;
}

/**
 * @return array<string,string>
 */
function internship_cert_get_text_defaults(mysqli $conn): array
{
    internship_cert_settings_ensure_table($conn);
    $defaults = [
        'institution_title' => 'Sports Science Engine',
        'association_line' => '(In Association with Department of Youth Empowerment and Sports, Govt. of Karnataka)',
        'address_line' => 'Gate no. 8 & 10, Sree Kanteerava Stadium, Bangalore, 560027.',
        'certificate_title' => 'CERTIFICATE',
        'certificate_subtitle' => 'OF COMPLETION',
        'certify_line' => 'This is to certify',
        'completion_line' => 'for the successful completion of the',
        'held_from_prefix' => 'held from',
        'held_to_connector' => 'to',
        'milestone_heading' => 'Assessment Milestones',
        'milestone_status_heading' => 'Status',
        'milestone_pre_label' => 'Pre - Evaluation',
        'milestone_w1_label' => 'Weekly Assessment - 1',
        'milestone_w2_label' => 'Weekly Assessment - 2',
        'milestone_w3_label' => 'Weekly Assessment - 3',
        'milestone_w4_label' => 'Weekly Assessment - 4',
        'milestone_final_label' => 'Final Assessment',
        'coordinator_designation' => 'Internship Coordinator',
        'director_designation' => 'Director',
        'seal_text' => 'OFFICIAL SEAL',
        'issued_on_prefix' => 'Issued on',
        'watermark_text' => 'ILITMYSPORT',
    ];
    $r = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'internship_cert_texts' LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $row = $r->fetch_assoc();
        $decoded = json_decode((string)($row['setting_value'] ?? '{}'), true);
        if (is_array($decoded)) {
            foreach ($defaults as $k => $v) {
                if (isset($decoded[$k])) {
                    $t = trim((string)$decoded[$k]);
                    if ($t !== '') {
                        $defaults[$k] = $t;
                    }
                }
            }
        }
    }
    return $defaults;
}

/**
 * @param list<string> $options
 * @param array{coordinator_name?: string, director_name?: string} $general
 * @param array<string,string> $texts
 */
function internship_cert_save_global_settings(mysqli $conn, array $options, array $general, array $texts = []): bool
{
    internship_cert_settings_ensure_table($conn);
    $options = array_values(array_unique(array_filter(array_map('trim', $options), function ($s) {
        return $s !== '';
    })));
    if (empty($options)) {
        $options = ['Internship Program'];
    }
    $jsonOpts = json_encode($options, JSON_UNESCAPED_UNICODE);
    $gen = [
        'coordinator_name' => trim((string)($general['coordinator_name'] ?? 'Gayatri')) ?: 'Gayatri',
        'director_name' => trim((string)($general['director_name'] ?? 'Antony Chacko')) ?: 'Antony Chacko',
        'director_signature' => trim((string)($general['director_signature'] ?? '')),
    ];
    $jsonGen = json_encode($gen, JSON_UNESCAPED_UNICODE);
    $textDefaults = internship_cert_get_text_defaults($conn);
    $normalizedTexts = [];
    foreach ($textDefaults as $k => $v) {
        $normalizedTexts[$k] = trim((string)($texts[$k] ?? $v)) ?: $v;
    }
    $jsonTexts = json_encode($normalizedTexts, JSON_UNESCAPED_UNICODE);

    $st = $conn->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    if (!$st) {
        return false;
    }
    $k1 = 'internship_cert_program_options';
    $st->bind_param('ss', $k1, $jsonOpts);
    if (!$st->execute()) {
        $st->close();
        return false;
    }
    $st->close();

    $st2 = $conn->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    if (!$st2) {
        return false;
    }
    $k2 = 'internship_cert_general';
    $st2->bind_param('ss', $k2, $jsonGen);
    $ok = $st2->execute();
    $st2->close();
    if (!$ok) return false;

    $st3 = $conn->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    if (!$st3) {
        return false;
    }
    $k3 = 'internship_cert_texts';
    $st3->bind_param('ss', $k3, $jsonTexts);
    $ok3 = $st3->execute();
    $st3->close();
    return $ok3;
}
