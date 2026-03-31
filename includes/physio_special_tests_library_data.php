<?php
declare(strict_types=1);
/**
 * Master joint-wise + condition-wise special tests for physiotherapy report modal.
 * Consumed as JSON in physio_report_workspace_scripts.php (tabs: By Joint / By Condition).
 */
return [
    'byJoint' => [
    [
        'category' => 'MASTER LIBRARY — JOINT-WISE',
        'items' => [
            'Orthopaedic + sports | Clinically standardised reference list.',
        ],
    ],
    [
        'category' => '1. CERVICAL SPINE',
        'groups' => [
            ['label' => 'Mobility / Mechanical', 'items' => [
                'Cervical Compression Test',
                'Cervical Distraction Test',
                "Spurling's Test",
                'Cervical Rotation Test (C1–C2)',
            ]],
            ['label' => 'Neurological', 'items' => [
                'Valsalva Maneuver',
                'Upper Limb Tension Test (ULTT 1–4)',
                'Sharp-Purser Test (Atlantoaxial instability)',
            ]],
            ['label' => 'Vascular / Red Flag', 'items' => [
                'Vertebral Artery Test',
                'Alar Ligament Test',
            ]],
        ],
    ],
    [
        'category' => '2. THORACIC SPINE',
        'items' => [
            'Thoracic Spring Test',
            'Slump Test (thoracic bias)',
            'Rib Compression Test',
            'Costovertebral Joint Springing',
        ],
    ],
    [
        'category' => '3. LUMBAR SPINE',
        'groups' => [
            ['label' => 'Disc / Neural', 'items' => [
                'Straight Leg Raise (SLR)',
                'Crossed SLR',
                'Slump Test',
                'Femoral Nerve Stretch Test',
            ]],
            ['label' => 'Stability', 'items' => [
                'Prone Instability Test',
                'Passive Lumbar Extension Test',
            ]],
            ['label' => 'SI Joint', 'items' => [
                'FABER Test',
                "Gaenslen's Test",
                'Thigh Thrust Test',
                'Compression / Distraction Test',
            ]],
        ],
    ],
    [
        'category' => '4. SHOULDER',
        'groups' => [
            ['label' => 'Impingement', 'items' => [
                "Neer's Test",
                'Hawkins–Kennedy Test',
                'Painful Arc',
            ]],
            ['label' => 'Rotator Cuff', 'items' => [
                'Empty Can (Jobe\'s)',
                'Drop Arm Test',
                'External Rotation Lag Sign',
                'Lift-Off Test',
                'Belly Press Test',
            ]],
            ['label' => 'Instability', 'items' => [
                'Apprehension Test',
                'Relocation Test',
                'Sulcus Sign',
                'Load and Shift Test',
            ]],
            ['label' => 'Labrum', 'items' => [
                "O'Brien's Test",
                'Crank Test',
                "Speed's Test",
                "Yergason's Test",
            ]],
        ],
    ],
    [
        'category' => '5. ELBOW',
        'groups' => [
            ['label' => 'Lateral / Medial Epicondylitis', 'items' => [
                "Cozen's Test",
                "Mill's Test",
                "Golfer's Elbow Test",
            ]],
            ['label' => 'Ligamentous', 'items' => [
                'Valgus Stress Test',
                'Varus Stress Test',
                'Moving Valgus Stress Test',
            ]],
            ['label' => 'Nerve', 'items' => [
                "Tinel's Sign (Cubital Tunnel)",
            ]],
        ],
    ],
    [
        'category' => '6. WRIST & HAND',
        'groups' => [
            ['label' => 'Carpal Tunnel / Nerve', 'items' => [
                "Phalen's Test",
                'Reverse Phalen\'s',
                "Tinel's Sign (Median nerve)",
            ]],
            ['label' => 'Ligament / Joint', 'items' => [
                "Finkelstein's Test",
                "Watson's (Scaphoid shift)",
                'Grind Test (CMC joint)',
            ]],
        ],
    ],
    [
        'category' => '7. HIP',
        'groups' => [
            ['label' => 'Labral / Intra-articular', 'items' => [
                'FADIR Test',
                'FABER Test',
                'Scour Test',
            ]],
            ['label' => 'Muscle Length', 'items' => [
                'Thomas Test',
                "Ely's Test",
                "Ober's Test",
            ]],
            ['label' => 'Stability', 'items' => [
                'Trendelenburg Test',
            ]],
        ],
    ],
    [
        'category' => '8. KNEE',
        'groups' => [
            ['label' => 'Ligaments', 'items' => [
                'Lachman Test',
                'Anterior Drawer Test',
                'Posterior Drawer Test',
                'Valgus Stress Test',
                'Varus Stress Test',
                'Pivot Shift Test',
            ]],
            ['label' => 'Meniscus', 'items' => [
                "McMurray's Test",
                'Thessaly Test',
                "Apley's Compression Test",
            ]],
            ['label' => 'Patellofemoral', 'items' => [
                "Clarke's Test",
                'Patellar Grind Test',
                'Patellar Apprehension Test',
            ]],
        ],
    ],
    [
        'category' => '9. ANKLE & FOOT',
        'groups' => [
            ['label' => 'Ligamentous', 'items' => [
                'Anterior Drawer Test (Ankle)',
                'Talar Tilt Test',
                'External Rotation Stress Test',
            ]],
            ['label' => 'Tendon / Fascia', 'items' => [
                'Thompson Test (Achilles)',
                'Windlass Test (Plantar Fascia)',
            ]],
            ['label' => 'Foot Structure', 'items' => [
                'Navicular Drop Test',
                'Coleman Block Test',
            ]],
        ],
    ],
    [
        'category' => '10. TMJ',
        'items' => [
            'TMJ Compression Test',
            'TMJ Distraction Test',
            'Deviation on Opening',
            'Auscultation / Crepitus Test',
        ],
    ],
    [
        'category' => '11. NEURODYNAMIC TESTS (GLOBAL)',
        'items' => [
            'Straight Leg Raise (Neural bias)',
            'Slump Test',
            'Median Nerve Tension Test',
            'Ulnar Nerve Tension Test',
            'Radial Nerve Tension Test',
        ],
    ],
    ],
    'byCondition' => [
    [
        'category' => 'PART II — CONDITION-WISE LIBRARY',
        'is_intro' => true,
        'items' => [
            'Product-grade: structures, tests, and diagnostic notes by condition.',
        ],
    ],

    // Cervical
    [
        'category' => 'Cervical Radiculopathy',
        'groups' => [
            ['label' => 'Structures', 'items' => [
                'Nerve root (C5–C8)',
                'Intervertebral disc / foramina',
            ]],
            ['label' => 'Primary tests', 'items' => [
                "Spurling's Test",
                'Cervical Distraction Test',
                'Cervical Compression Test',
            ]],
            ['label' => 'Secondary tests', 'items' => [
                'Upper Limb Tension Test (ULTT)',
                'Cervical ROM (limited + painful)',
                'Shoulder abduction relief sign',
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'Spurling + ULTT + dermatomal symptoms → High probability',
                'Distraction reduces pain → Confirms neural compression',
            ]],
        ],
    ],
    [
        'category' => 'Cervical Myelopathy (RED FLAG)',
        'red_flag' => true,
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                "Hoffmann's Sign",
                'Babinski Sign',
                'Clonus',
            ]],
            ['label' => 'Supporting findings', 'items' => [
                'Gait disturbance',
                'Bilateral symptoms',
                'Loss of fine motor control',
            ]],
            ['label' => 'Action', 'items' => [
                'Immediate referral (urgent)',
            ]],
        ],
    ],

    // Shoulder
    [
        'category' => 'Rotator Cuff Tendinopathy / Tear',
        'groups' => [
            ['label' => 'Structures', 'items' => [
                'Supraspinatus, Infraspinatus, Subscapularis',
            ]],
            ['label' => 'Primary tests', 'items' => [
                'Empty Can (Jobe\'s)',
                'External Rotation Lag Sign',
                'Lift-Off / Belly Press (Subscapularis)',
            ]],
            ['label' => 'Secondary tests', 'items' => [
                'Drop Arm Test',
                'Painful Arc',
                'Resisted ER/IR weakness',
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'Weakness + pain → tendinopathy',
                'Lag sign / inability → tear',
            ]],
        ],
    ],
    [
        'category' => 'Subacromial Impingement Syndrome',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                "Neer's Test",
                'Hawkins–Kennedy Test',
                'Painful Arc (60–120°)',
            ]],
            ['label' => 'Secondary tests', 'items' => [
                'Scapular dyskinesis observation',
                'RC strength tests',
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                '≥2 impingement tests positive → probable impingement',
                'Pain improves with scapular correction → functional cause',
            ]],
        ],
    ],
    [
        'category' => 'Shoulder Instability (Anterior)',
        'groups' => [
            ['label' => 'Structures', 'items' => [
                'Labrum',
                'Anterior capsule',
            ]],
            ['label' => 'Primary tests', 'items' => [
                'Apprehension Test',
                'Relocation Test',
            ]],
            ['label' => 'Secondary tests', 'items' => [
                'Sulcus Sign',
                'Load & Shift Test',
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'Apprehension relieved by relocation → true instability',
                'Pain only (no fear) → likely RC / impingement',
            ]],
        ],
    ],
    [
        'category' => 'SLAP / Labral Lesion',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                "O'Brien's Test",
                'Crank Test',
            ]],
            ['label' => 'Secondary tests', 'items' => [
                "Speed's Test",
                "Yergason's Test",
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'Deep joint pain + clicking + positive O’Brien’s → SLAP',
            ]],
        ],
    ],

    // Elbow
    [
        'category' => 'Lateral Epicondylitis (Tennis Elbow)',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                "Cozen's Test",
                "Mill's Test",
            ]],
            ['label' => 'Secondary tests', 'items' => [
                'Grip strength pain',
                'Resisted wrist extension',
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'Pain at lateral epicondyle with resisted wrist extension → positive',
            ]],
        ],
    ],
    [
        'category' => 'Medial Epicondylitis (Golfer\'s Elbow)',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                "Golfer's Elbow Test",
                'Resisted wrist flexion + pronation',
            ]],
        ],
    ],

    // Wrist & hand
    [
        'category' => 'Carpal Tunnel Syndrome',
        'groups' => [
            ['label' => 'Structures', 'items' => [
                'Median nerve',
            ]],
            ['label' => 'Primary tests', 'items' => [
                "Phalen's Test",
                "Tinel's Sign",
            ]],
            ['label' => 'Secondary tests', 'items' => [
                'Reverse Phalen\'s',
                'Thenar wasting',
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'Night pain + tingling + Phalen’s → CTS likely',
            ]],
        ],
    ],
    [
        'category' => 'De Quervain\'s Tenosynovitis',
        'groups' => [
            ['label' => 'Primary test', 'items' => [
                "Finkelstein's Test",
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'Sharp pain over radial styloid → positive',
            ]],
        ],
    ],

    // Hip
    [
        'category' => 'Femoroacetabular Impingement (FAI)',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                'FADIR Test',
                'Scour Test',
            ]],
            ['label' => 'Secondary tests', 'items' => [
                'Limited hip IR',
                'Deep groin pain',
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'FADIR + deep pain → FAI suspected',
            ]],
        ],
    ],
    [
        'category' => 'Hip Labral Tear',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                'Scour Test',
                'FABER Test',
            ]],
            ['label' => 'Supporting signs', 'items' => [
                'Clicking / locking',
                'Pain with pivoting',
            ]],
        ],
    ],

    // Knee
    [
        'category' => 'ACL Injury',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                'Lachman Test',
                'Pivot Shift Test',
            ]],
            ['label' => 'Secondary tests', 'items' => [
                'Anterior Drawer Test',
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'Lachman positive = gold standard',
            ]],
        ],
    ],
    [
        'category' => 'PCL Injury',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                'Posterior Drawer Test',
                'Sag Sign',
            ]],
        ],
    ],
    [
        'category' => 'Meniscal Injury',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                'Thessaly Test',
                "McMurray's Test",
            ]],
            ['label' => 'Secondary tests', 'items' => [
                "Apley's Compression Test",
            ]],
            ['label' => 'Diagnostic logic', 'items' => [
                'Joint line pain + clicking + Thessaly → meniscus',
            ]],
        ],
    ],
    [
        'category' => 'Patellofemoral Pain Syndrome',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                'Patellar Apprehension Test',
                "Clarke's Test (use cautiously)",
            ]],
            ['label' => 'Supporting findings', 'items' => [
                'Maltracking',
                'VMO weakness',
            ]],
        ],
    ],

    // Ankle & foot
    [
        'category' => 'Lateral Ankle Sprain (ATFL)',
        'groups' => [
            ['label' => 'Primary tests', 'items' => [
                'Anterior Drawer Test (Ankle)',
                'Talar Tilt Test',
            ]],
        ],
    ],
    [
        'category' => 'Achilles Tendon Rupture',
        'groups' => [
            ['label' => 'Primary test', 'items' => [
                'Thompson Test',
            ]],
        ],
    ],
    [
        'category' => 'Plantar Fasciitis',
        'groups' => [
            ['label' => 'Primary test', 'items' => [
                'Windlass Test',
            ]],
            ['label' => 'Supporting signs', 'items' => [
                'Morning heel pain',
                'Medial calcaneal tenderness',
            ]],
        ],
    ],

    // SI
    [
        'category' => 'Sacroiliac Joint Dysfunction',
        'groups' => [
            ['label' => 'Primary test cluster', 'items' => [
                'Thigh Thrust',
                'Compression Test',
                'Distraction Test',
                "Gaenslen's Test",
                'FABER Test',
            ]],
        ],
    ],
    ],
];
