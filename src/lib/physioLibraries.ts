// Auto-generated verbatim from legacy-php/includes/physio_special_tests_library_data.php & physio_exercise_library_data.php

export interface PhysioLibraryGroup {
  label: string;
  items: string[];
}

export interface PhysioLibraryCategory {
  category: string;
  is_intro?: boolean;
  red_flag?: boolean;
  items?: string[];
  groups?: PhysioLibraryGroup[];
}

export interface PhysioLibraryData {
  byJoint: PhysioLibraryCategory[];
  byCondition: PhysioLibraryCategory[];
}

export const SPECIAL_TESTS_LIBRARY: PhysioLibraryData = {
    "byJoint": [
        {
            "category": "MASTER LIBRARY — JOINT-WISE",
            "items": [
                "Orthopaedic + sports | Clinically standardised reference list."
            ]
        },
        {
            "category": "1. CERVICAL SPINE",
            "groups": [
                {
                    "label": "Mobility / Mechanical",
                    "items": [
                        "Cervical Compression Test",
                        "Cervical Distraction Test",
                        "Spurling's Test",
                        "Cervical Rotation Test (C1–C2)"
                    ]
                },
                {
                    "label": "Neurological",
                    "items": [
                        "Valsalva Maneuver",
                        "Upper Limb Tension Test (ULTT 1–4)",
                        "Sharp-Purser Test (Atlantoaxial instability)"
                    ]
                },
                {
                    "label": "Vascular / Red Flag",
                    "items": [
                        "Vertebral Artery Test",
                        "Alar Ligament Test"
                    ]
                }
            ]
        },
        {
            "category": "2. THORACIC SPINE",
            "items": [
                "Thoracic Spring Test",
                "Slump Test (thoracic bias)",
                "Rib Compression Test",
                "Costovertebral Joint Springing"
            ]
        },
        {
            "category": "3. LUMBAR SPINE",
            "groups": [
                {
                    "label": "Disc / Neural",
                    "items": [
                        "Straight Leg Raise (SLR)",
                        "Crossed SLR",
                        "Slump Test",
                        "Femoral Nerve Stretch Test"
                    ]
                },
                {
                    "label": "Stability",
                    "items": [
                        "Prone Instability Test",
                        "Passive Lumbar Extension Test"
                    ]
                },
                {
                    "label": "SI Joint",
                    "items": [
                        "FABER Test",
                        "Gaenslen's Test",
                        "Thigh Thrust Test",
                        "Compression / Distraction Test"
                    ]
                }
            ]
        },
        {
            "category": "4. SHOULDER",
            "groups": [
                {
                    "label": "Impingement",
                    "items": [
                        "Neer's Test",
                        "Hawkins–Kennedy Test",
                        "Painful Arc"
                    ]
                },
                {
                    "label": "Rotator Cuff",
                    "items": [
                        "Empty Can (Jobe's)",
                        "Drop Arm Test",
                        "External Rotation Lag Sign",
                        "Lift-Off Test",
                        "Belly Press Test"
                    ]
                },
                {
                    "label": "Instability",
                    "items": [
                        "Apprehension Test",
                        "Relocation Test",
                        "Sulcus Sign",
                        "Load and Shift Test"
                    ]
                },
                {
                    "label": "Labrum",
                    "items": [
                        "O'Brien's Test",
                        "Crank Test",
                        "Speed's Test",
                        "Yergason's Test"
                    ]
                }
            ]
        },
        {
            "category": "5. ELBOW",
            "groups": [
                {
                    "label": "Lateral / Medial Epicondylitis",
                    "items": [
                        "Cozen's Test",
                        "Mill's Test",
                        "Golfer's Elbow Test"
                    ]
                },
                {
                    "label": "Ligamentous",
                    "items": [
                        "Valgus Stress Test",
                        "Varus Stress Test",
                        "Moving Valgus Stress Test"
                    ]
                },
                {
                    "label": "Nerve",
                    "items": [
                        "Tinel's Sign (Cubital Tunnel)"
                    ]
                }
            ]
        },
        {
            "category": "6. WRIST & HAND",
            "groups": [
                {
                    "label": "Carpal Tunnel / Nerve",
                    "items": [
                        "Phalen's Test",
                        "Reverse Phalen's",
                        "Tinel's Sign (Median nerve)"
                    ]
                },
                {
                    "label": "Ligament / Joint",
                    "items": [
                        "Finkelstein's Test",
                        "Watson's (Scaphoid shift)",
                        "Grind Test (CMC joint)"
                    ]
                }
            ]
        },
        {
            "category": "7. HIP",
            "groups": [
                {
                    "label": "Labral / Intra-articular",
                    "items": [
                        "FADIR Test",
                        "FABER Test",
                        "Scour Test"
                    ]
                },
                {
                    "label": "Muscle Length",
                    "items": [
                        "Thomas Test",
                        "Ely's Test",
                        "Ober's Test"
                    ]
                },
                {
                    "label": "Stability",
                    "items": [
                        "Trendelenburg Test"
                    ]
                }
            ]
        },
        {
            "category": "8. KNEE",
            "groups": [
                {
                    "label": "Ligaments",
                    "items": [
                        "Lachman Test",
                        "Anterior Drawer Test",
                        "Posterior Drawer Test",
                        "Valgus Stress Test",
                        "Varus Stress Test",
                        "Pivot Shift Test"
                    ]
                },
                {
                    "label": "Meniscus",
                    "items": [
                        "McMurray's Test",
                        "Thessaly Test",
                        "Apley's Compression Test"
                    ]
                },
                {
                    "label": "Patellofemoral",
                    "items": [
                        "Clarke's Test",
                        "Patellar Grind Test",
                        "Patellar Apprehension Test"
                    ]
                }
            ]
        },
        {
            "category": "9. ANKLE & FOOT",
            "groups": [
                {
                    "label": "Ligamentous",
                    "items": [
                        "Anterior Drawer Test (Ankle)",
                        "Talar Tilt Test",
                        "External Rotation Stress Test"
                    ]
                },
                {
                    "label": "Tendon / Fascia",
                    "items": [
                        "Thompson Test (Achilles)",
                        "Windlass Test (Plantar Fascia)"
                    ]
                },
                {
                    "label": "Foot Structure",
                    "items": [
                        "Navicular Drop Test",
                        "Coleman Block Test"
                    ]
                }
            ]
        },
        {
            "category": "10. TMJ",
            "items": [
                "TMJ Compression Test",
                "TMJ Distraction Test",
                "Deviation on Opening",
                "Auscultation / Crepitus Test"
            ]
        },
        {
            "category": "11. NEURODYNAMIC TESTS (GLOBAL)",
            "items": [
                "Straight Leg Raise (Neural bias)",
                "Slump Test",
                "Median Nerve Tension Test",
                "Ulnar Nerve Tension Test",
                "Radial Nerve Tension Test"
            ]
        }
    ],
    "byCondition": [
        {
            "category": "PART II — CONDITION-WISE LIBRARY",
            "is_intro": true,
            "items": [
                "Product-grade: structures, tests, and diagnostic notes by condition."
            ]
        },
        {
            "category": "Cervical Radiculopathy",
            "groups": [
                {
                    "label": "Structures",
                    "items": [
                        "Nerve root (C5–C8)",
                        "Intervertebral disc / foramina"
                    ]
                },
                {
                    "label": "Primary tests",
                    "items": [
                        "Spurling's Test",
                        "Cervical Distraction Test",
                        "Cervical Compression Test"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Upper Limb Tension Test (ULTT)",
                        "Cervical ROM (limited + painful)",
                        "Shoulder abduction relief sign"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "Spurling + ULTT + dermatomal symptoms → High probability",
                        "Distraction reduces pain → Confirms neural compression"
                    ]
                }
            ]
        },
        {
            "category": "Cervical Myelopathy (RED FLAG)",
            "red_flag": true,
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Hoffmann's Sign",
                        "Babinski Sign",
                        "Clonus"
                    ]
                },
                {
                    "label": "Supporting findings",
                    "items": [
                        "Gait disturbance",
                        "Bilateral symptoms",
                        "Loss of fine motor control"
                    ]
                },
                {
                    "label": "Action",
                    "items": [
                        "Immediate referral (urgent)"
                    ]
                }
            ]
        },
        {
            "category": "Rotator Cuff Tendinopathy / Tear",
            "groups": [
                {
                    "label": "Structures",
                    "items": [
                        "Supraspinatus, Infraspinatus, Subscapularis"
                    ]
                },
                {
                    "label": "Primary tests",
                    "items": [
                        "Empty Can (Jobe's)",
                        "External Rotation Lag Sign",
                        "Lift-Off / Belly Press (Subscapularis)"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Drop Arm Test",
                        "Painful Arc",
                        "Resisted ER/IR weakness"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "Weakness + pain → tendinopathy",
                        "Lag sign / inability → tear"
                    ]
                }
            ]
        },
        {
            "category": "Subacromial Impingement Syndrome",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Neer's Test",
                        "Hawkins–Kennedy Test",
                        "Painful Arc (60–120°)"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Scapular dyskinesis observation",
                        "RC strength tests"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "≥2 impingement tests positive → probable impingement",
                        "Pain improves with scapular correction → functional cause"
                    ]
                }
            ]
        },
        {
            "category": "Shoulder Instability (Anterior)",
            "groups": [
                {
                    "label": "Structures",
                    "items": [
                        "Labrum",
                        "Anterior capsule"
                    ]
                },
                {
                    "label": "Primary tests",
                    "items": [
                        "Apprehension Test",
                        "Relocation Test"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Sulcus Sign",
                        "Load & Shift Test"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "Apprehension relieved by relocation → true instability",
                        "Pain only (no fear) → likely RC / impingement"
                    ]
                }
            ]
        },
        {
            "category": "SLAP / Labral Lesion",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "O'Brien's Test",
                        "Crank Test"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Speed's Test",
                        "Yergason's Test"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "Deep joint pain + clicking + positive O’Brien’s → SLAP"
                    ]
                }
            ]
        },
        {
            "category": "Lateral Epicondylitis (Tennis Elbow)",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Cozen's Test",
                        "Mill's Test"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Grip strength pain",
                        "Resisted wrist extension"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "Pain at lateral epicondyle with resisted wrist extension → positive"
                    ]
                }
            ]
        },
        {
            "category": "Medial Epicondylitis (Golfer's Elbow)",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Golfer's Elbow Test",
                        "Resisted wrist flexion + pronation"
                    ]
                }
            ]
        },
        {
            "category": "Carpal Tunnel Syndrome",
            "groups": [
                {
                    "label": "Structures",
                    "items": [
                        "Median nerve"
                    ]
                },
                {
                    "label": "Primary tests",
                    "items": [
                        "Phalen's Test",
                        "Tinel's Sign"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Reverse Phalen's",
                        "Thenar wasting"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "Night pain + tingling + Phalen’s → CTS likely"
                    ]
                }
            ]
        },
        {
            "category": "De Quervain's Tenosynovitis",
            "groups": [
                {
                    "label": "Primary test",
                    "items": [
                        "Finkelstein's Test"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "Sharp pain over radial styloid → positive"
                    ]
                }
            ]
        },
        {
            "category": "Femoroacetabular Impingement (FAI)",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "FADIR Test",
                        "Scour Test"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Limited hip IR",
                        "Deep groin pain"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "FADIR + deep pain → FAI suspected"
                    ]
                }
            ]
        },
        {
            "category": "Hip Labral Tear",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Scour Test",
                        "FABER Test"
                    ]
                },
                {
                    "label": "Supporting signs",
                    "items": [
                        "Clicking / locking",
                        "Pain with pivoting"
                    ]
                }
            ]
        },
        {
            "category": "ACL Injury",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Lachman Test",
                        "Pivot Shift Test"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Anterior Drawer Test"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "Lachman positive = gold standard"
                    ]
                }
            ]
        },
        {
            "category": "PCL Injury",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Posterior Drawer Test",
                        "Sag Sign"
                    ]
                }
            ]
        },
        {
            "category": "Meniscal Injury",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Thessaly Test",
                        "McMurray's Test"
                    ]
                },
                {
                    "label": "Secondary tests",
                    "items": [
                        "Apley's Compression Test"
                    ]
                },
                {
                    "label": "Diagnostic logic",
                    "items": [
                        "Joint line pain + clicking + Thessaly → meniscus"
                    ]
                }
            ]
        },
        {
            "category": "Patellofemoral Pain Syndrome",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Patellar Apprehension Test",
                        "Clarke's Test (use cautiously)"
                    ]
                },
                {
                    "label": "Supporting findings",
                    "items": [
                        "Maltracking",
                        "VMO weakness"
                    ]
                }
            ]
        },
        {
            "category": "Lateral Ankle Sprain (ATFL)",
            "groups": [
                {
                    "label": "Primary tests",
                    "items": [
                        "Anterior Drawer Test (Ankle)",
                        "Talar Tilt Test"
                    ]
                }
            ]
        },
        {
            "category": "Achilles Tendon Rupture",
            "groups": [
                {
                    "label": "Primary test",
                    "items": [
                        "Thompson Test"
                    ]
                }
            ]
        },
        {
            "category": "Plantar Fasciitis",
            "groups": [
                {
                    "label": "Primary test",
                    "items": [
                        "Windlass Test"
                    ]
                },
                {
                    "label": "Supporting signs",
                    "items": [
                        "Morning heel pain",
                        "Medial calcaneal tenderness"
                    ]
                }
            ]
        },
        {
            "category": "Sacroiliac Joint Dysfunction",
            "groups": [
                {
                    "label": "Primary test cluster",
                    "items": [
                        "Thigh Thrust",
                        "Compression Test",
                        "Distraction Test",
                        "Gaenslen's Test",
                        "FABER Test"
                    ]
                }
            ]
        }
    ]
};

export const EXERCISE_LIBRARY: PhysioLibraryData = {
    "byJoint": [
        {
            "category": "MASTER LIBRARY — JOINT-WISE",
            "items": [
                "Orthopaedic + sports rehabilitation | Evidence-informed exercise reference."
            ]
        },
        {
            "category": "1. CERVICAL SPINE (Neck)",
            "groups": [
                {
                    "label": "Mobility / ROM",
                    "items": [
                        "Cervical flexion / extension AROM",
                        "Cervical rotation AROM",
                        "Cervical side flexion AROM",
                        "Cervical retraction (chin tuck)",
                        "Upper cervical nods",
                        "Sustained natural apophyseal glides (SNAGs – assisted)"
                    ]
                },
                {
                    "label": "Isometrics",
                    "items": [
                        "Cervical flexion isometric",
                        "Cervical extension isometric",
                        "Cervical rotation isometric",
                        "Cervical side-flexion isometric"
                    ]
                },
                {
                    "label": "Strengthening",
                    "items": [
                        "Deep neck flexor activation (supine chin tuck)",
                        "Prone cervical extension",
                        "Resistance band cervical movements",
                        "Quadruped cervical control drills"
                    ]
                },
                {
                    "label": "Scapulo-cervical Control",
                    "items": [
                        "Scapular setting",
                        "Shoulder shrugs (controlled)",
                        "Lower trapezius activation",
                        "Serratus anterior punches"
                    ]
                },
                {
                    "label": "Functional / Endurance",
                    "items": [
                        "Postural endurance holds",
                        "Work-station posture drills",
                        "Sport-specific neck loading (later phase)"
                    ]
                }
            ]
        },
        {
            "category": "2. THORACIC SPINE",
            "groups": [
                {
                    "label": "Mobility",
                    "items": [
                        "Thoracic flexion/extension AROM",
                        "Thoracic rotation (sitting / quadruped)",
                        "Cat-camel",
                        "Foam roller thoracic extension",
                        "Open book stretch"
                    ]
                },
                {
                    "label": "Strength & Control",
                    "items": [
                        "Prone Y / T / W",
                        "Thoracic extension holds",
                        "Quadruped thoracic control",
                        "Seated resisted rotations"
                    ]
                }
            ]
        },
        {
            "category": "3. LUMBAR SPINE",
            "groups": [
                {
                    "label": "Mobility",
                    "items": [
                        "Pelvic tilts",
                        "Knee-to-chest",
                        "Lumbar rotations (hooklying)",
                        "Cat-camel"
                    ]
                },
                {
                    "label": "Core Activation",
                    "items": [
                        "Abdominal bracing",
                        "Drawing-in maneuver",
                        "Pelvic floor activation"
                    ]
                },
                {
                    "label": "Strength & Stability",
                    "items": [
                        "Bridging",
                        "Dead bug",
                        "Bird dog",
                        "Planks (front / side)",
                        "Pallof press"
                    ]
                },
                {
                    "label": "Functional",
                    "items": [
                        "Sit-to-stand mechanics",
                        "Hip hinge drills",
                        "Lifting pattern retraining"
                    ]
                }
            ]
        },
        {
            "category": "4. SHOULDER COMPLEX",
            "groups": [
                {
                    "label": "Mobility / ROM",
                    "items": [
                        "Pendulum exercises",
                        "Shoulder flexion AROM",
                        "Shoulder abduction AROM",
                        "External / internal rotation AROM",
                        "Wand exercises",
                        "Pulley exercises"
                    ]
                },
                {
                    "label": "Isometrics",
                    "items": [
                        "Shoulder flexion isometric",
                        "Shoulder extension isometric",
                        "ER / IR isometric",
                        "Scapular isometrics"
                    ]
                },
                {
                    "label": "Rotator Cuff Strength",
                    "items": [
                        "Theraband ER/IR (neutral & 90°)",
                        "Side-lying ER",
                        "Prone ER",
                        "Cable ER/IR"
                    ]
                },
                {
                    "label": "Scapular Strength",
                    "items": [
                        "Serratus punches",
                        "Scapular retraction",
                        "Rows",
                        "Push-up plus",
                        "Wall slides"
                    ]
                },
                {
                    "label": "Functional / Advanced",
                    "items": [
                        "Overhead carries",
                        "Plyometric throws",
                        "Closed-chain stability drills"
                    ]
                }
            ]
        },
        {
            "category": "5. ELBOW",
            "groups": [
                {
                    "label": "ROM",
                    "items": [
                        "Elbow flexion / extension AROM",
                        "Forearm pronation / supination"
                    ]
                },
                {
                    "label": "Strengthening",
                    "items": [
                        "Biceps curls",
                        "Triceps extensions",
                        "Isometric elbow flex/ext",
                        "Eccentric loading (tennis / golfer’s elbow)"
                    ]
                },
                {
                    "label": "Functional",
                    "items": [
                        "Weight-bearing drills",
                        "Grip integration"
                    ]
                }
            ]
        },
        {
            "category": "6. WRIST & HAND",
            "groups": [
                {
                    "label": "ROM",
                    "items": [
                        "Wrist flexion / extension",
                        "Radial / ulnar deviation",
                        "Finger flexion / extension",
                        "Thumb opposition"
                    ]
                },
                {
                    "label": "Strength",
                    "items": [
                        "Wrist curls (flex/ext)",
                        "Putty exercises",
                        "Grip strengthening",
                        "Pinch strengthening",
                        "Rubber band finger extension"
                    ]
                },
                {
                    "label": "Functional",
                    "items": [
                        "Fine motor tasks",
                        "Weight-bearing tolerance drills"
                    ]
                }
            ]
        },
        {
            "category": "7. HIP",
            "groups": [
                {
                    "label": "Mobility",
                    "items": [
                        "Hip flexion / extension AROM",
                        "Hip abduction / adduction AROM",
                        "Hip internal / external rotation",
                        "Thomas stretch",
                        "Piriformis stretch"
                    ]
                },
                {
                    "label": "Strength",
                    "items": [
                        "Glute bridges",
                        "Clamshells",
                        "Hip abduction (band)",
                        "Hip extension (band / cable)",
                        "Adductor strengthening"
                    ]
                },
                {
                    "label": "Functional",
                    "items": [
                        "Squats",
                        "Lunges",
                        "Step-ups",
                        "Hip hinge",
                        "Single-leg stance drills"
                    ]
                }
            ]
        },
        {
            "category": "8. KNEE",
            "groups": [
                {
                    "label": "ROM",
                    "items": [
                        "Heel slides",
                        "Passive knee extension",
                        "Active knee flexion",
                        "Wall slides"
                    ]
                },
                {
                    "label": "Strength",
                    "items": [
                        "Quadriceps sets",
                        "Straight leg raises",
                        "Short arc quads",
                        "Hamstring curls",
                        "Terminal knee extension (TKE)"
                    ]
                },
                {
                    "label": "Neuromuscular Control",
                    "items": [
                        "Weight shifts",
                        "Mini squats",
                        "Step-downs",
                        "Balance board drills"
                    ]
                },
                {
                    "label": "Advanced",
                    "items": [
                        "Jump-landing drills",
                        "Change of direction drills",
                        "Sport-specific loading"
                    ]
                }
            ]
        },
        {
            "category": "9. ANKLE & FOOT",
            "groups": [
                {
                    "label": "ROM",
                    "items": [
                        "Ankle dorsiflexion / plantarflexion",
                        "Inversion / eversion",
                        "Toe flexion / extension"
                    ]
                },
                {
                    "label": "Strength",
                    "items": [
                        "Theraband ankle exercises",
                        "Heel raises (double → single leg)",
                        "Toe raises",
                        "Intrinsic foot strengthening (short foot)"
                    ]
                },
                {
                    "label": "Balance / Proprioception",
                    "items": [
                        "Single-leg stance",
                        "Balance board",
                        "Star excursion",
                        "Hopping drills"
                    ]
                }
            ]
        },
        {
            "category": "10. TEMPOROMANDIBULAR JOINT (TMJ)",
            "groups": [
                {
                    "label": "Mobility",
                    "items": [
                        "Controlled mouth opening",
                        "Lateral deviation AROM",
                        "Protrusion / retraction"
                    ]
                },
                {
                    "label": "Control",
                    "items": [
                        "Tongue-to-palate exercises",
                        "Isometric jaw resistance",
                        "Postural correction drills"
                    ]
                }
            ]
        },
        {
            "category": "11. GENERAL / WHOLE-BODY",
            "groups": [
                {
                    "label": "Cardiopulmonary",
                    "items": [
                        "Breathing exercises",
                        "Diaphragmatic breathing",
                        "Aerobic conditioning"
                    ]
                },
                {
                    "label": "Neural Mobility",
                    "items": [
                        "Sciatic nerve glides",
                        "Median / ulnar / radial nerve glides"
                    ]
                },
                {
                    "label": "Functional Rehab",
                    "items": [
                        "Gait training",
                        "Running mechanics",
                        "Agility ladder drills"
                    ]
                }
            ]
        }
    ],
    "byCondition": [
        {
            "category": "CONDITION-SPECIFIC EXERCISE BUNDLES",
            "is_intro": true,
            "items": [
                "Phased bundles for common diagnoses — insert full protocol or expand details per card."
            ]
        },
        {
            "category": "Rotator Cuff Tendinopathy / Partial Tear",
            "groups": [
                {
                    "label": "Goals",
                    "items": [
                        "Pain reduction",
                        "Restore ROM",
                        "Improve RC + scapular control",
                        "Return to overhead function"
                    ]
                },
                {
                    "label": "Phase 1 – Pain & Activation",
                    "items": [
                        "Pendulum exercises",
                        "Shoulder flexion/abduction AROM (pain-free)",
                        "Isometric ER / IR",
                        "Scapular setting",
                        "Postural correction"
                    ]
                },
                {
                    "label": "Phase 2 – Strength",
                    "items": [
                        "Theraband ER / IR (neutral)",
                        "Side-lying ER",
                        "Serratus punches",
                        "Prone Y / T",
                        "Closed-chain wall push-ups"
                    ]
                },
                {
                    "label": "Phase 3 – Functional",
                    "items": [
                        "ER/IR at 90°",
                        "Overhead carries",
                        "Plyometric wall throws",
                        "Sport-specific drills"
                    ]
                },
                {
                    "label": "Progress",
                    "items": [
                        "Progress if: pain <3/10, full AROM, good scapular control"
                    ]
                }
            ]
        },
        {
            "category": "Frozen Shoulder (Adhesive Capsulitis)",
            "groups": [
                {
                    "label": "Goals",
                    "items": [
                        "Restore capsular mobility",
                        "Gradual strengthening"
                    ]
                },
                {
                    "label": "Phase 1 – Pain Relief",
                    "items": [
                        "Pendulum",
                        "Gentle passive ROM",
                        "Heat + breathing",
                        "Scapular mobility"
                    ]
                },
                {
                    "label": "Phase 2 – Mobility",
                    "items": [
                        "Wand exercises",
                        "Pulley exercises",
                        "Posterior capsule stretch",
                        "Inferior capsule stretch"
                    ]
                },
                {
                    "label": "Phase 3 – Strength",
                    "items": [
                        "Isometric → isotonic RC strengthening",
                        "Scapular strengthening"
                    ]
                },
                {
                    "label": "Notes",
                    "items": [
                        "Progress slowly – pain-guided"
                    ]
                }
            ]
        },
        {
            "category": "ACL Reconstruction (Post-op)",
            "groups": [
                {
                    "label": "Phase 1 (0–2 weeks)",
                    "items": [
                        "Quad sets",
                        "Heel slides",
                        "SLR",
                        "Ankle pumps",
                        "Weight shift drills"
                    ]
                },
                {
                    "label": "Phase 2 (2–6 weeks)",
                    "items": [
                        "Mini squats",
                        "TKE",
                        "Step-ups",
                        "Hamstring curls",
                        "Balance drills"
                    ]
                },
                {
                    "label": "Phase 3 (6–12 weeks)",
                    "items": [
                        "Lunges",
                        "RDLs",
                        "Single-leg squats",
                        "Perturbation training"
                    ]
                },
                {
                    "label": "Phase 4 (3–6 months)",
                    "items": [
                        "Plyometrics",
                        "Cutting drills",
                        "Sprint mechanics",
                        "Sport simulation"
                    ]
                },
                {
                    "label": "Progress",
                    "items": [
                        "Criteria-based progression mandatory"
                    ]
                }
            ]
        },
        {
            "category": "Meniscal Injury (Conservative / Post-op)",
            "groups": [
                {
                    "label": "Phase 1",
                    "items": [
                        "ROM (0–90°)",
                        "Quad activation",
                        "Heel raises"
                    ]
                },
                {
                    "label": "Phase 2",
                    "items": [
                        "Closed-chain strengthening",
                        "Step-downs",
                        "Balance drills"
                    ]
                },
                {
                    "label": "Phase 3",
                    "items": [
                        "Agility drills",
                        "Deceleration training",
                        "Sport-specific drills"
                    ]
                },
                {
                    "label": "Notes",
                    "items": [
                        "Avoid deep squats early"
                    ]
                }
            ]
        },
        {
            "category": "Patellofemoral Pain Syndrome (PFPS)",
            "groups": [
                {
                    "label": "Focus",
                    "items": [
                        "Quad + hip control",
                        "Patellar tracking"
                    ]
                },
                {
                    "label": "Exercises",
                    "items": [
                        "Quad sets",
                        "SLR",
                        "Hip abduction",
                        "Glute bridges",
                        "Step-downs",
                        "Squat re-education"
                    ]
                },
                {
                    "label": "Progress",
                    "items": [
                        "Progress load before depth"
                    ]
                }
            ]
        },
        {
            "category": "Lumbar Disc Bulge / Prolapse",
            "groups": [
                {
                    "label": "Phase 1 – Pain Control",
                    "items": [
                        "Prone lying",
                        "McKenzie extension (if indicated)",
                        "Pelvic tilts",
                        "Diaphragmatic breathing"
                    ]
                },
                {
                    "label": "Phase 2 – Core Stability",
                    "items": [
                        "Dead bug",
                        "Bird dog",
                        "Side planks",
                        "Pallof press"
                    ]
                },
                {
                    "label": "Phase 3 – Functional",
                    "items": [
                        "Hip hinge",
                        "Lifting drills",
                        "Return-to-work conditioning"
                    ]
                }
            ]
        },
        {
            "category": "Mechanical Low Back Pain",
            "groups": [
                {
                    "label": "Exercises",
                    "items": [
                        "Core bracing",
                        "Glute strengthening",
                        "Thoracic mobility",
                        "Endurance planks",
                        "Functional retraining"
                    ]
                }
            ]
        },
        {
            "category": "Scoliosis (Adolescent / Adult)",
            "groups": [
                {
                    "label": "Goals",
                    "items": [
                        "Curve-specific control",
                        "Postural endurance",
                        "Pain reduction"
                    ]
                },
                {
                    "label": "Exercises",
                    "items": [
                        "Breathing correction",
                        "Side-shift exercises",
                        "Curve-specific elongation",
                        "Core asymmetrical strengthening",
                        "Scapular stabilization"
                    ]
                },
                {
                    "label": "Notes",
                    "items": [
                        "Avoid generic symmetrical loading only"
                    ]
                }
            ]
        },
        {
            "category": "Ankle Sprain (Grade I–III)",
            "groups": [
                {
                    "label": "Phase 1",
                    "items": [
                        "ROM",
                        "Isometrics",
                        "Swelling control"
                    ]
                },
                {
                    "label": "Phase 2",
                    "items": [
                        "Theraband strengthening",
                        "Heel raises",
                        "Balance drills"
                    ]
                },
                {
                    "label": "Phase 3",
                    "items": [
                        "Hopping",
                        "Change of direction",
                        "Sport-specific drills"
                    ]
                }
            ]
        },
        {
            "category": "Plantar Fasciitis",
            "groups": [
                {
                    "label": "Exercises",
                    "items": [
                        "Plantar fascia stretch",
                        "Calf stretching",
                        "Intrinsic foot strengthening",
                        "Heel raises (slow eccentrics)",
                        "Load management drills"
                    ]
                }
            ]
        },
        {
            "category": "Tennis / Golfer's Elbow",
            "groups": [
                {
                    "label": "Phase 1",
                    "items": [
                        "Isometrics",
                        "Pain-free ROM"
                    ]
                },
                {
                    "label": "Phase 2",
                    "items": [
                        "Eccentric wrist loading",
                        "Grip strengthening"
                    ]
                },
                {
                    "label": "Phase 3",
                    "items": [
                        "Functional gripping",
                        "Sport-specific loading"
                    ]
                }
            ]
        },
        {
            "category": "Hip OA / Hip Pain",
            "groups": [
                {
                    "label": "Exercises",
                    "items": [
                        "Hip mobility drills",
                        "Glute strengthening",
                        "Sit-to-stand",
                        "Gait retraining",
                        "Endurance conditioning"
                    ]
                }
            ]
        }
    ]
};
