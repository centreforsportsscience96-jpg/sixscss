<?php
/**
 * Shared field schema for the Youth Athlete Nutritional Assessment Form (Nutrition Report).
 * Used by both nutrition_session_report.php (specialist fill/edit) and nutrition_report_view.php
 * (patient-facing read-only view), so the two can never drift out of sync.
 */

function nutrition_report_form_sections(): array
{
    return [
        [
            'title' => 'Section A — Child & Administrative Details',
            'fields' => [
                ['full_name', 'Full Name', 'text'],
                ['date_of_assessment', 'Date of Assessment', 'date'],
                ['date_of_birth', 'Date of Birth', 'date'],
                ['age', 'Age (yrs, months)', 'text'],
                ['sex', 'Sex', 'text'],
                ['school_grade', 'School / Grade', 'text'],
                ['sport_event', 'Sport / Event', 'text'],
                ['competitive_level', 'Competitive Level', 'text'],
                ['squad_coach', 'Squad / Coach', 'text'],
                ['training_phase', 'Current Training Phase', 'text'],
                ['assessor_name', 'Assessor Name', 'text'],
                ['registration_no', 'Registration No.', 'text'],
            ],
        ],
        [
            'title' => 'Parent / Guardian Details',
            'fields' => [
                ['parent_guardian_name', 'Parent / Guardian Name', 'text'],
                ['relationship_to_child', 'Relationship to Child', 'text'],
                ['contact_number', 'Contact Number', 'text'],
                ['email', 'Email', 'email'],
                ['consent_assessment', 'Consent for Assessment Obtained', 'select', ['', 'Yes', 'No']],
                ['consent_data_sharing', 'Consent for Data Sharing (multi-department)', 'select', ['', 'Yes', 'No']],
            ],
            'note' => 'For all participants under 18 years, written parental/guardian consent is mandatory prior to assessment. Assent should also be sought from the child in age-appropriate language.',
        ],
        [
            'title' => 'Section B — Growth, Maturation & Pubertal Development',
            'fields' => [
                ['growth_trajectory', 'Growth trajectory: historical height/weight vs WHO/IAP charts; any recent percentile-line crossing (upward or downward)', 'textarea'],
                ['pubertal_stage', 'Estimated stage of pubertal development', 'select', ['', 'Pre-pubertal', 'Early pubertal', 'Mid-pubertal', 'Late/post-pubertal']],
                ['menarche_history', 'Age at menarche (girls, where applicable) and menstrual history: cycle regularity, current status, any amenorrhoea', 'textarea'],
                ['growth_spurt_timing', 'Reported timing of growth spurt relative to peers', 'select', ['', 'Early maturer', 'On-time maturer', 'Late maturer']],
            ],
        ],
        [
            'title' => 'Section C — Medical & Training History',
            'fields' => [
                ['medical_history', 'Relevant medical history, current diagnoses, medications, supplements currently used (including any prescribed by other clinicians)', 'textarea'],
                ['injury_history', 'Injury history: type, site, recurrence, current rehabilitation status', 'textarea'],
                ['gi_tolerance', 'GI tolerance history: known intolerances, allergies, fuelling issues during training/competition', 'textarea'],
                ['sleep_quality', 'Sleep duration and quality (average hours/night; screen-time before bed)', 'textarea'],
                ['training_volume', 'Current training volume: sessions/week, hours/session, primary training modality, concurrent school-sport load', 'textarea'],
                ['screen_time', 'Screen time and sedentary behaviour', 'textarea'],
                ['academic_load', 'Academic/exam load or other stressors affecting eating and training routine', 'textarea'],
            ],
        ],
        [
            'title' => 'Section E — Energy, Macronutrient & Dietary Intake Assessment',
            'fields' => [
                ['food_diary_notes', '3-day food diary (2 training days + 1 rest day) — weighed/detailed portion estimate, including school/tiffin meals: notes', 'textarea'],
                ['estimated_energy_intake', 'Estimated energy intake (kcal/day) from diary analysis', 'text'],
                ['eer', 'Estimated Energy Requirement (EER), per ICMR-NIN 2020 RDA by age/sex/PAL, adjusted for training load and growth increment', 'textarea'],
                ['eee', 'Exercise energy expenditure (EEE) — training load/heart-rate or METs-based estimate where VO2 unavailable', 'textarea'],
                ['growth_energy_allowance', 'Additional energy allowance for growth (residual energy for tissue deposition, paediatric-specific)', 'textarea'],
                ['meal_pattern', 'Meal pattern and frequency: meals/snacks per day relative to school and training schedule', 'textarea'],
                ['hydration_habits', 'Hydration habits — typical fluid intake across the school and training day', 'textarea'],
            ],
        ],
        [
            'title' => 'Section F — Micronutrient & Growth-Specific Risk Screen',
            'fields' => [
                ['iron_status', 'Iron: haem-iron intake frequency, history of anaemia/fatigue; higher risk in adolescent girls post-menarche and vegetarian athletes', 'textarea'],
                ['calcium_vitamin_d', 'Calcium & Vitamin D: dairy/fortified food intake, sun exposure, history of stress fractures/bone pain', 'textarea'],
                ['b12_protein', 'Vitamin B12 and overall protein quality', 'textarea'],
                ['zinc_folate', 'Zinc, folate and general micronutrient adequacy flags from the food diary', 'textarea'],
                ['supplements_used', 'Use of nutritional/herbal supplements — brand, dose, source, anti-doping/contamination risk awareness', 'textarea'],
            ],
        ],
        [
            'title' => 'Section G — Psychological & Behavioural Screen',
            'fields' => [
                ['food_relationship', 'Relationship with food / eating behaviour screen', 'textarea'],
                ['stress_impact', 'Stress, anxiety, academic pressure or performance pressure affecting eating patterns', 'textarea'],
                ['family_mealtime', 'Family mealtime environment and any dieting behaviour observed in the household', 'textarea'],
                ['disordered_eating_screen', 'Screening for signs of disordered eating or restrictive behaviour (not diagnostic)', 'textarea'],
            ],
        ],
        [
            'title' => 'Section I — Assessment Summary & Plan',
            'fields' => [
                ['key_findings', 'Key findings', 'textarea'],
                ['growth_concerns', 'Growth trajectory concerns (Y/N, details)', 'textarea'],
                ['risk_flags', 'Risk flags (RED-S/LEA, deficiency, GI, psychological, growth faltering)', 'textarea'],
                ['referrals_made', 'Referrals made (department, date)', 'textarea'],
                ['nutrition_goals', 'Nutrition goals (this phase)', 'textarea'],
                ['plan_summary', 'Plan summary', 'textarea'],
                ['parent_education', 'Parent/guardian education provided (topics covered)', 'textarea'],
                ['next_review_date', 'Next review date', 'date'],
            ],
        ],
        [
            'title' => 'Sign-off',
            'fields' => [
                ['signoff_nutritionist', 'Nutritionist — Name & Signature/Date', 'text'],
                ['signoff_parent', 'Parent/Guardian (consent to assessment & data sharing) — Name & Signature/Date', 'text'],
                ['signoff_athlete', 'Athlete (assent, where age-appropriate) — Name & Signature/Date', 'text'],
                ['signoff_coach', 'Coach (where applicable) — Name & Signature/Date', 'text'],
                ['signoff_physician', 'Referring Paediatrician/Physician (where applicable) — Name & Signature/Date', 'text'],
            ],
        ],
    ];
}

// Section D (Anthropometry) is a fixed measurement table, kept separate from the label/value sections above.
function nutrition_report_anthro_rows(): array
{
    return [
        ['height', 'Height (Standing)', 'cm'],
        ['sitting_height', 'Sitting Height / Estimated Leg Length', 'cm'],
        ['weight', 'Weight', 'kg'],
        ['bmi', 'BMI', 'kg/m²'],
        ['muac', 'Mid-Upper Arm Circumference (MUAC)', 'cm'],
        ['waist', 'Waist Circumference', 'cm'],
        ['body_fat', 'Body Fat % (age-appropriate method)', '%'],
        ['fat_mass', 'Fat Mass', 'kg'],
        ['ffm', 'Fat-Free Mass (FFM)', 'kg'],
        ['skinfolds', 'Sum of Skinfolds (triceps, subscapular, ±others per ISAK)', 'mm'],
    ];
}
