<?php

function internship_assessment_ensure_table(mysqli $conn) {
    $conn->query("CREATE TABLE IF NOT EXISTS internship_assessment_config (
        assessment_type VARCHAR(64) NOT NULL PRIMARY KEY,
        payload_json LONGTEXT NOT NULL,
        updated_by INT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
}

function internship_assessment_default_pre_eval() {
    $data = @include __DIR__ . '/../intern_pre_evaluation_data.php';
    if (is_array($data) && isset($data['correct'], $data['sections'])) return $data;
    return ['correct' => [], 'sections' => [], 'subjective' => []];
}

function internship_assessment_default_final() {
    return [
        'questions' => [
            ['section' => 'Clinical Physiotherapy', 'question' => 'A positive Lachman test most likely indicates:', 'A' => 'General ligament laxity', 'B' => 'ACL Sprain', 'C' => 'PCL tear', 'D' => 'Posterior capsule restriction', 'answer' => 'B', 'marks' => 1],
            ['section' => 'Clinical Physiotherapy', 'question' => 'An athlete has pain-free full ROM but has knee pain during loading tasks like jumping and running. This most likely suggests:', 'A' => 'Joint stiffness', 'B' => 'Tendon load intolerance', 'C' => 'Ligament instability', 'D' => 'Neural involvement', 'answer' => 'B', 'marks' => 1],
            ['section' => 'Clinical Physiotherapy', 'question' => 'Manual therapy reduces pain, but movement quality is still poor. What should you do next?', 'A' => 'Start movement retraining with loading', 'B' => 'Continue manual therapy alone', 'C' => 'Stop treatment', 'D' => 'Avoid loading until pain-free', 'answer' => 'A', 'marks' => 1],
            ['section' => 'Clinical Physiotherapy', 'question' => 'Needling and cupping are best used:', 'A' => 'As main treatment', 'B' => 'Instead of exercise', 'C' => 'Along with active rehab', 'D' => 'Only for pain relief', 'answer' => 'C', 'marks' => 1],
            ['section' => 'Clinical Physiotherapy', 'question' => 'A patient is not improving despite following the program. What should you reassess first?', 'A' => 'Exercise variety', 'B' => 'Type of modalities used', 'C' => 'Session timing', 'D' => 'Diagnosis and load prescription', 'answer' => 'D', 'marks' => 1],
            ['section' => 'Sports Physiotherapy', 'question' => 'During on-field assessment, what is your first priority?', 'A' => 'Ligament testing', 'B' => 'Pain assessment', 'C' => 'Airway, breathing, circulation', 'D' => 'Functional testing', 'answer' => 'C', 'marks' => 1],
            ['section' => 'Sports Physiotherapy', 'question' => 'What is most important before return-to-play?', 'A' => 'Time since injury', 'B' => 'Pain-free at rest', 'C' => 'Sport-specific functional readiness', 'D' => 'Full ROM', 'answer' => 'C', 'marks' => 1],
            ['section' => 'Sports Physiotherapy', 'question' => 'How much time does a physio have for onfield management?', 'A' => '10 minutes', 'B' => '1-2 minutes', 'C' => '30 seconds', 'D' => '5 minutes', 'answer' => 'B', 'marks' => 1],
            ['section' => 'Sports Physiotherapy', 'question' => 'Non-contact injuries are most often related to:', 'A' => 'External force', 'B' => 'Poor neuromuscular control', 'C' => 'Equipment issues', 'D' => 'Surface conditions', 'answer' => 'B', 'marks' => 1],
            ['section' => 'Sports Physiotherapy', 'question' => 'Which of the following is the current guideline for acute injury management?', 'A' => 'RICE', 'B' => 'PRICE', 'C' => 'POLICE', 'D' => 'PEACE AND LOVE', 'answer' => 'D', 'marks' => 1],
            ['section' => 'Biomechanics & Sports Science', 'question' => 'How many frames per second should be used to capture a vertical jump?', 'A' => '24 fps', 'B' => '120 fps', 'C' => '60 fps', 'D' => '30 fps', 'answer' => 'B', 'marks' => 1],
            ['section' => 'Biomechanics & Sports Science', 'question' => 'In an isokinetic testing, what will a 60 degree/sec velocity measure?', 'A' => 'Muscle power', 'B' => 'Muscle Endurance', 'C' => 'Muscle Length', 'D' => 'Muscle Strength', 'answer' => 'D', 'marks' => 1],
            ['section' => 'Biomechanics & Sports Science', 'question' => 'In an anthropometric result, what does a value of 2-6-5 mean:', 'A' => 'Mesomorphy-Ectomorphy dominant', 'B' => 'Endomorphy dominant', 'C' => 'Ectomorphy-endomorphy dominant', 'D' => 'Mesomorphy dominant', 'answer' => 'A', 'marks' => 1],
            ['section' => 'Biomechanics & Sports Science', 'question' => 'Which equipment is currently the gold standard for strength assessment?', 'A' => 'Manual Muscle testing', 'B' => 'Hand Held Dynamometer', 'C' => 'Isokinetic dynamometer', 'D' => 'Functional Movement screening', 'answer' => 'C', 'marks' => 1],
            ['section' => 'Biomechanics & Sports Science', 'question' => 'Which of the following can introduce an error in measurement of tests?', 'A' => 'Poor knowledge of testing', 'B' => 'Inadequate instructions', 'C' => 'Faulty equipment', 'D' => 'All of the above', 'answer' => 'D', 'marks' => 1],
            ['section' => 'Strength & Conditioning', 'question' => 'What is the main purpose of periodisation in training?', 'A' => 'To systematically vary load and intensity to optimise performance and recovery', 'B' => 'To progressively increase load in a linear manner throughout the season', 'C' => 'To maintain consistent training intensity to avoid overtraining', 'D' => 'To separate strength, power, and endurance into completely independent phases', 'answer' => 'A', 'marks' => 1],
            ['section' => 'Strength & Conditioning', 'question' => 'Plyometric training mainly improves:', 'A' => 'Flexibility', 'B' => 'Power', 'C' => 'Endurance', 'D' => 'Stability', 'answer' => 'B', 'marks' => 1],
            ['section' => 'Strength & Conditioning', 'question' => 'How should exercise progression be decided?', 'A' => 'Based on predefined timelines', 'B' => 'Based on athlete response, movement quality, and performance', 'C' => 'Based on achieving full pain-free range of motion first', 'D' => 'Based on symmetry with the dominant side', 'answer' => 'B', 'marks' => 1],
            ['section' => 'Strength & Conditioning', 'question' => 'Olympic lifts (e.g., clean, snatch) are most effective in improving which aspect of performance?', 'A' => 'Maximal force production at slow velocities', 'B' => 'Muscular endurance during repeated efforts.', 'C' => 'Rate of force development under high velocity conditions', 'D' => 'Isolated joint stability during loading', 'answer' => 'C', 'marks' => 1],
            ['section' => 'Strength & Conditioning', 'question' => 'During a Yo-Yo test, when should the test be stopped?', 'A' => 'When the athlete fails to reach the line in time on two consecutive occasions', 'B' => 'When the athlete is unable to continue due to fatigue', 'C' => 'When heart rate approaches maximal predicted levels', 'D' => 'When running speed appears inconsistent', 'answer' => 'A', 'marks' => 1],
        ]
    ];
}

/**
 * Weekly assessments: rating rubric per specialist track (matches DB column names in save_*_weekly_eval.php).
 * Coordinators edit group titles and criterion labels; `field` must stay stable for submissions to save.
 */
function internship_assessment_default_weekly_v2() {
    return [
        'weekly_1' => [
            'display_title' => 'Sports Science',
            'groups' => [
                [
                    'title' => 'Core Professional Skills (Rate 1–5)',
                    'items' => [
                        ['field' => 'professionalism', 'label' => 'Professionalism (punctuality, attire, communication)'],
                        ['field' => 'communication_athletes_staff', 'label' => 'Communication with athletes and staff'],
                        ['field' => 'proactiveness_learning', 'label' => 'Proactiveness in learning'],
                        ['field' => 'responsibility_tasks', 'label' => 'Responsibility in assigned tasks'],
                        ['field' => 'accountability_data', 'label' => 'Accountability for data and reporting'],
                    ],
                ],
                [
                    'title' => 'Sports Science Competencies (Rate 1–5)',
                    'items' => [
                        ['field' => 'understanding_testing_protocols', 'label' => 'Understanding of testing protocols'],
                        ['field' => 'accuracy_data_collection', 'label' => 'Accuracy during data collection'],
                        ['field' => 'familiarity_equipment', 'label' => 'Familiarity with sports science equipment'],
                        ['field' => 'attention_measurement_detail', 'label' => 'Attention to measurement detail'],
                        ['field' => 'ability_assist_testing', 'label' => 'Ability to assist in testing sessions'],
                        ['field' => 'interpretation_collected_data', 'label' => 'Basic interpretation of collected data'],
                    ],
                ],
                [
                    'title' => 'Work Approach (Rate 1–5)',
                    'items' => [
                        ['field' => 'analytical_thinking', 'label' => 'Analytical thinking'],
                        ['field' => 'follow_scientific_procedures', 'label' => 'Ability to follow scientific procedures'],
                        ['field' => 'curiosity_performance_metrics', 'label' => 'Curiosity to understand performance metrics'],
                        ['field' => 'responsiveness_mentor_feedback', 'label' => 'Responsiveness to mentor feedback'],
                    ],
                ],
            ],
        ],
        'weekly_2' => [
            'display_title' => 'Sports Physiotherapy',
            'groups' => [
                [
                    'title' => 'Core Professional Skills (Rate 1–5)',
                    'items' => [
                        ['field' => 'professionalism', 'label' => 'Professionalism'],
                        ['field' => 'rapport_athletes', 'label' => 'Rapport with athletes'],
                        ['field' => 'proactiveness_learning', 'label' => 'Proactiveness in learning'],
                        ['field' => 'responsibility_sessions', 'label' => 'Responsibility during sessions'],
                        ['field' => 'accountability_tasks', 'label' => 'Accountability for assigned tasks'],
                    ],
                ],
                [
                    'title' => 'Sports Physio Competencies (Rate 1–5)',
                    'items' => [
                        ['field' => 'understanding_injury_management', 'label' => 'Understanding of sports injury management'],
                        ['field' => 'assist_rehab_sessions', 'label' => 'Ability to assist in rehabilitation sessions'],
                        ['field' => 'exercise_instruction_rehab', 'label' => 'Exercise instruction for rehab programs'],
                        ['field' => 'observation_movement_biomechanics', 'label' => 'Observation of movement and biomechanics'],
                        ['field' => 'safety_awareness_rehab', 'label' => 'Safety awareness during rehab exercises'],
                        ['field' => 'readiness_onfield_gym', 'label' => 'Readiness during on-field / gym sessions'],
                    ],
                ],
                [
                    'title' => 'Engagement & Learning (Rate 1–5)',
                    'items' => [
                        ['field' => 'initiative_injury_discussions', 'label' => 'Initiative during injury management discussions'],
                        ['field' => 'communication_athletes', 'label' => 'Communication with athletes'],
                        ['field' => 'follow_rehab_protocols', 'label' => 'Ability to follow rehab protocols'],
                        ['field' => 'application_mentor_feedback', 'label' => 'Application of mentor feedback'],
                    ],
                ],
            ],
        ],
        'weekly_3' => [
            'display_title' => 'Clinical Physiotherapy',
            'groups' => [
                [
                    'title' => 'Core Professional Skills (Rate 1–5)',
                    'items' => [
                        ['field' => 'professionalism_clinic_etiquette', 'label' => 'Professionalism and clinic etiquette'],
                        ['field' => 'rapport_patients', 'label' => 'Rapport with patients'],
                        ['field' => 'proactiveness_learning', 'label' => 'Proactiveness in learning'],
                        ['field' => 'responsibility_patient_handling', 'label' => 'Responsibility in patient handling'],
                        ['field' => 'accountability_assigned_work', 'label' => 'Accountability for assigned work'],
                    ],
                ],
                [
                    'title' => 'Clinical Competencies (Rate 1–5)',
                    'items' => [
                        ['field' => 'observation_skills_patient_assessment', 'label' => 'Observation skills during patient assessment'],
                        ['field' => 'understanding_basic_clinical_conditions', 'label' => 'Understanding of basic clinical conditions'],
                        ['field' => 'assistance_treatment_procedures', 'label' => 'Assistance during treatment procedures'],
                        ['field' => 'ability_explain_exercises_patients', 'label' => 'Ability to explain exercises to patients'],
                        ['field' => 'hygiene_patient_safety_awareness', 'label' => 'Hygiene and patient safety awareness'],
                        ['field' => 'documentation_case_note_understanding', 'label' => 'Documentation and case note understanding'],
                    ],
                ],
                [
                    'title' => 'Learning Behaviour (Rate 1–5)',
                    'items' => [
                        ['field' => 'curiosity_questioning_cases', 'label' => 'Curiosity and questioning during cases'],
                        ['field' => 'connect_theory_practice', 'label' => 'Ability to connect theory with practice'],
                        ['field' => 'attention_patient_comfort', 'label' => 'Attention to patient comfort'],
                        ['field' => 'responsiveness_mentor_feedback', 'label' => 'Responsiveness to mentor feedback'],
                    ],
                ],
            ],
        ],
        'weekly_4' => [
            'display_title' => 'Strength & Conditioning',
            'groups' => [
                [
                    'title' => 'Core Professional Skills (Rate 1–5)',
                    'items' => [
                        ['field' => 'professionalism_punctuality_attire', 'label' => 'Professionalism (punctuality, attire, communication)'],
                        ['field' => 'rapport_athletes_clients', 'label' => 'Rapport with athletes/clients'],
                        ['field' => 'proactiveness_learning', 'label' => 'Proactiveness in learning'],
                        ['field' => 'responsibility_reliability', 'label' => 'Responsibility & reliability'],
                        ['field' => 'accountability_assigned_tasks', 'label' => 'Accountability for assigned tasks'],
                    ],
                ],
                [
                    'title' => 'SnC Technical Competencies (Rate 1–5)',
                    'items' => [
                        ['field' => 'understanding_exercise_techniques', 'label' => 'Understanding of exercise techniques'],
                        ['field' => 'ability_demonstrate_exercises', 'label' => 'Ability to demonstrate exercises correctly'],
                        ['field' => 'coaching_cues_communication_training', 'label' => 'Coaching cues and communication during training'],
                        ['field' => 'awareness_safety_training_sessions', 'label' => 'Awareness of safety during training sessions'],
                        ['field' => 'ability_assist_session_setup', 'label' => 'Ability to assist in session setup'],
                        ['field' => 'understanding_basic_program_structure', 'label' => 'Understanding of basic program structure'],
                    ],
                ],
                [
                    'title' => 'Engagement & Work Ethic (Rate 1–5)',
                    'items' => [
                        ['field' => 'initiative_ask_questions', 'label' => 'Initiative to ask questions'],
                        ['field' => 'attention_detail_sessions', 'label' => 'Attention to detail during sessions'],
                        ['field' => 'willingness_help_team_members', 'label' => 'Willingness to help team members'],
                        ['field' => 'ability_receive_apply_feedback', 'label' => 'Ability to receive and apply feedback'],
                    ],
                ],
            ],
        ],
    ];
}

/** @deprecated Legacy MCQ-shaped weekly rows; use internship_assessment_default_weekly_v2 */
function internship_assessment_default_weekly() {
    return ['questions' => [], '_legacy' => true];
}

/**
 * Normalize weekly payload from DB: migrate legacy `questions` to v2 structure.
 */
function internship_assessment_normalize_weekly_payload(array $decoded) {
    if (!empty($decoded['weekly_1']) && is_array($decoded['weekly_1']) && isset($decoded['weekly_1']['groups'])) {
        $base = internship_assessment_default_weekly_v2();
        foreach (['weekly_1', 'weekly_2', 'weekly_3', 'weekly_4'] as $wk) {
            if (empty($decoded[$wk]) || !is_array($decoded[$wk])) {
                $decoded[$wk] = $base[$wk];
                continue;
            }
            if (empty($decoded[$wk]['groups']) || !is_array($decoded[$wk]['groups'])) {
                $decoded[$wk] = $base[$wk];
                continue;
            }
            $decoded[$wk]['display_title'] = trim((string)($decoded[$wk]['display_title'] ?? $base[$wk]['display_title']));
            if ($decoded[$wk]['display_title'] === '') {
                $decoded[$wk]['display_title'] = $base[$wk]['display_title'];
            }
            // Merge labels onto canonical fields (drop unknown fields)
            $decoded[$wk]['groups'] = internship_assessment_merge_weekly_groups($base[$wk]['groups'], $decoded[$wk]['groups']);
        }
        unset($decoded['questions'], $decoded['_legacy']);
        return $decoded;
    }
    if (!empty($decoded['questions']) && is_array($decoded['questions'])) {
        return internship_assessment_migrate_legacy_weekly_questions($decoded['questions']);
    }
    return internship_assessment_default_weekly_v2();
}

/**
 * @param list<array{title:string,items:list}> $canonical
 * @param list<array{title?:string,items?:list}> $saved
 */
function internship_assessment_merge_weekly_groups(array $canonical, array $saved) {
    $out = [];
    foreach ($canonical as $gi => $cg) {
        $sg = $saved[$gi] ?? [];
        $title = trim((string)($sg['title'] ?? ''));
        if ($title === '') {
            $title = $cg['title'];
        }
        $items = [];
        foreach ($cg['items'] as $ii => $citem) {
            $field = $citem['field'];
            $label = $citem['label'];
            $sit = isset($sg['items'][$ii]) && is_array($sg['items'][$ii]) ? $sg['items'][$ii] : [];
            $slabel = trim((string)($sit['label'] ?? ''));
            if ($slabel !== '') {
                $label = $slabel;
            }
            $items[] = ['field' => $field, 'label' => $label, 'max_rating' => 5];
        }
        $out[] = ['title' => $title, 'items' => $items];
    }
    return $out;
}

/**
 * Map old "Weekly N - Group | question text" rows onto v2 defaults (preserve criterion text as labels).
 */
function internship_assessment_migrate_legacy_weekly_questions(array $questions) {
    $base = internship_assessment_default_weekly_v2();
    $byWeek = ['weekly_1' => [], 'weekly_2' => [], 'weekly_3' => [], 'weekly_4' => []];
    foreach ($questions as $q) {
        if (!is_array($q)) {
            continue;
        }
        $sec = trim((string)($q['section'] ?? ''));
        $text = trim((string)($q['question'] ?? ''));
        if ($sec === '' || $text === '') {
            continue;
        }
        if (preg_match('/^Weekly\s*([1-4])\s*-\s*(.+)$/i', $sec, $m)) {
            $wk = 'weekly_' . (int) $m[1];
            $gname = trim($m[2]);
            if (!isset($byWeek[$wk])) {
                continue;
            }
            $byWeek[$wk][] = ['group_hint' => $gname, 'label' => $text];
        }
    }
    foreach (['weekly_1', 'weekly_2', 'weekly_3', 'weekly_4'] as $wk) {
        $flat = $byWeek[$wk];
        $gi = 0;
        $ii = 0;
        $groups = $base[$wk]['groups'];
        foreach ($flat as $row) {
            if (!isset($groups[$gi])) {
                break;
            }
            $items = $groups[$gi]['items'];
            if (!isset($items[$ii])) {
                $gi++;
                $ii = 0;
                if (!isset($groups[$gi])) {
                    break;
                }
                $items = $groups[$gi]['items'];
            }
            if (isset($items[$ii])) {
                $groups[$gi]['items'][$ii]['label'] = $row['label'];
                $ii++;
            }
        }
        $base[$wk]['groups'] = $groups;
    }
    return $base;
}

/**
 * Flat list of MCQ rows for coordinator UI (from pre_evaluation payload).
 *
 * @return list<array{section:string,question:string,A:string,B:string,C:string,D:string,answer:string,marks:int}>
 */
function internship_assessment_pre_eval_cfg_to_flat(array $cfg) {
    $rows = [];
    $correct = $cfg['correct'] ?? [];
    foreach ($cfg['sections'] ?? [] as $sec) {
        if (!is_array($sec)) {
            continue;
        }
        $title = trim((string)($sec['title'] ?? 'Section'));
        $qs = $sec['questions'] ?? [];
        if (!is_array($qs)) {
            continue;
        }
        ksort($qs, SORT_NUMERIC);
        foreach ($qs as $num => $q) {
            if (!is_array($q)) {
                continue;
            }
            $opts = $q['options'] ?? [];
            if (!is_array($opts)) {
                $opts = [];
            }
            $n = (string) $num;
            $ans = strtoupper(trim((string)($correct[$n] ?? 'A')));
            if (!in_array($ans, ['A', 'B', 'C', 'D'], true)) {
                $ans = 'A';
            }
            $rows[] = [
                'section' => $title,
                'question' => trim((string)($q['text'] ?? '')),
                'A' => trim((string)($opts['A'] ?? '')),
                'B' => trim((string)($opts['B'] ?? '')),
                'C' => trim((string)($opts['C'] ?? '')),
                'D' => trim((string)($opts['D'] ?? '')),
                'answer' => $ans,
                'marks' => 1,
            ];
        }
    }
    return $rows;
}

/**
 * Build pre_evaluation payload for DB (intern_pre_evaluation.php expects q1–q20 + subjective 21–22).
 *
 * @param list<array{section?:string,question?:string,A?:string,B?:string,C?:string,D?:string,answer?:string,marks?:int}> $flat
 */
/**
 * Build one weekly_* entry from POST (coordinator form). Field keys are fixed to match specialist DB columns.
 *
 * @param array<string,mixed> $post
 * @return array{display_title:string,groups:list}
 */
function internship_assessment_weekly_week_from_request($weekKey, array $post) {
    if (!preg_match('/^weekly_[1-4]$/', (string) $weekKey)) {
        return internship_assessment_default_weekly_v2()['weekly_1'];
    }
    $base = internship_assessment_default_weekly_v2()[$weekKey];
    $disp = trim((string)($post['weekly_display_title'] ?? ''));
    if ($disp === '') {
        $disp = $base['display_title'];
    }
    $groupsIn = $post['weekly_groups'] ?? [];
    if (!is_array($groupsIn)) {
        $groupsIn = [];
    }
    $outG = [];
    foreach ($base['groups'] as $gi => $cg) {
        $g = isset($groupsIn[$gi]) && is_array($groupsIn[$gi]) ? $groupsIn[$gi] : [];
        $gt = trim((string)($g['title'] ?? ''));
        if ($gt === '') {
            $gt = $cg['title'];
        }
        $items = [];
        $itemsIn = isset($g['items']) && is_array($g['items']) ? $g['items'] : [];
        foreach ($cg['items'] as $ii => $citem) {
            $it = isset($itemsIn[$ii]) && is_array($itemsIn[$ii]) ? $itemsIn[$ii] : [];
            $lab = trim((string)($it['label'] ?? ''));
            if ($lab === '') {
                $lab = $citem['label'];
            }
            $items[] = ['field' => $citem['field'], 'label' => $lab, 'max_rating' => 5];
        }
        $outG[] = ['title' => $gt, 'items' => $items];
    }

    return ['display_title' => $disp, 'groups' => $outG];
}

function internship_assessment_pre_eval_build_from_flat(array $flat, $subjective_21, $subjective_22) {
    $correct = [];
    $sections_map = [];
    $section_order = [];
    $num = 1;
    foreach ($flat as $row) {
        if (!is_array($row)) {
            continue;
        }
        $text = trim((string)($row['question'] ?? ''));
        if ($text === '') {
            continue;
        }
        $stitle = trim((string)($row['section'] ?? 'Section'));
        if ($stitle === '') {
            $stitle = 'Section';
        }
        if (!isset($sections_map[$stitle])) {
            $sections_map[$stitle] = ['title' => $stitle, 'questions' => []];
            $section_order[] = $stitle;
        }
        $ans = strtoupper(trim((string)($row['answer'] ?? 'A')));
        if (!in_array($ans, ['A', 'B', 'C', 'D'], true)) {
            $ans = 'A';
        }
        $sections_map[$stitle]['questions'][$num] = [
            'text' => $text,
            'options' => [
                'A' => trim((string)($row['A'] ?? '')),
                'B' => trim((string)($row['B'] ?? '')),
                'C' => trim((string)($row['C'] ?? '')),
                'D' => trim((string)($row['D'] ?? '')),
            ],
        ];
        $correct[(string) $num] = $ans;
        $num++;
    }
    $sections = [];
    foreach ($section_order as $t) {
        if (isset($sections_map[$t])) {
            $sections[] = $sections_map[$t];
        }
    }
    $s21 = trim((string) $subjective_21);
    $s22 = trim((string) $subjective_22);
    if ($s21 === '') {
        $s21 = 'Question 21';
    }
    if ($s22 === '') {
        $s22 = 'Question 22';
    }
    return [
        'correct' => $correct,
        'sections' => $sections,
        'subjective' => [21 => $s21, 22 => $s22],
    ];
}

function internship_assessment_get(mysqli $conn, $type) {
    internship_assessment_ensure_table($conn);
    $defaults = [
        'pre_evaluation' => internship_assessment_default_pre_eval(),
        'weekly_assessments' => internship_assessment_default_weekly_v2(),
        'final_assessment' => internship_assessment_default_final(),
    ];
    $fallback = $defaults[$type] ?? ['questions' => []];
    $st = $conn->prepare("SELECT payload_json FROM internship_assessment_config WHERE assessment_type = ? LIMIT 1");
    if (!$st) return $fallback;
    $st->bind_param("s", $type);
    $st->execute();
    $r = $st->get_result();
    $row = $r ? $r->fetch_assoc() : null;
    $st->close();
    if (!$row || empty($row['payload_json'])) return $fallback;
    $decoded = json_decode($row['payload_json'], true);
    if (!is_array($decoded)) return $fallback;
    if ($type === 'weekly_assessments') {
        return internship_assessment_normalize_weekly_payload($decoded);
    }
    return $decoded;
}

function internship_assessment_save(mysqli $conn, $type, array $payload, $user_id = null) {
    internship_assessment_ensure_table($conn);
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) return false;
    $uid = $user_id !== null ? (int)$user_id : null;
    $st = $conn->prepare("INSERT INTO internship_assessment_config (assessment_type, payload_json, updated_by) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE payload_json = VALUES(payload_json), updated_by = VALUES(updated_by)");
    if (!$st) return false;
    $st->bind_param("ssi", $type, $json, $uid);
    $ok = $st->execute();
    $st->close();
    return $ok;
}

