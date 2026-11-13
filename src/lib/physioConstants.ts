// Exact SVG body regions, color ramps, joint ROM/MMT tables, Muscle Tone scale, and Gait options
// ported directly from legacy-php/includes/physio_report_form.inc.php & physio_report_workspace_scripts.php

export interface PainBodyRegion {
  id: string;
  name: string;
  d: string;
}

export const ANTERIOR_PAIN_REGIONS: PainBodyRegion[] = [
  { id: 'ant-forehead', name: 'Forehead', d: 'M 126,45 C 126,10 174,10 174,45 Q 150,50 126,45 Z' },
  { id: 'ant-face-left', name: 'Left Face', d: 'M 150,46.5 L 126,45 Q 124,65 132,72 L 150,72 Z' },
  { id: 'ant-face-right', name: 'Right Face', d: 'M 150,46.5 L 174,45 Q 176,65 168,72 L 150,72 Z' },
  { id: 'ant-jaw', name: 'Jaw / Chin', d: 'M 132,72 L 168,72 Q 160,88 150,90 Q 140,88 132,72 Z' },
  { id: 'ant-neck', name: 'Neck (Front)', d: 'M 136,83 Q 150,92 164,83 L 168,105 L 132,105 Z' },
  { id: 'ant-upper-chest-left', name: 'Left Upper Chest', d: 'M 150,105 L 132,105 Q 95,105 75,120 L 105,160 L 150,160 Z' },
  { id: 'ant-upper-chest-right', name: 'Right Upper Chest', d: 'M 150,105 L 168,105 Q 205,105 225,120 L 195,160 L 150,160 Z' },
  { id: 'ant-lower-chest-left', name: 'Left Lower Chest', d: 'M 150,160 L 105,160 L 115,210 L 150,210 Z' },
  { id: 'ant-lower-chest-right', name: 'Right Lower Chest', d: 'M 150,160 L 195,160 L 185,210 L 150,210 Z' },
  { id: 'ant-abdomen-upper', name: 'Upper Abdomen', d: 'M 115,210 L 185,210 L 182,250 L 118,250 Z' },
  { id: 'ant-abdomen-lower', name: 'Lower Abdomen', d: 'M 118,250 L 182,250 L 190,290 L 150,300 L 110,290 Z' },
  { id: 'ant-pelvis', name: 'Pelvis / Groin', d: 'M 110,290 L 150,300 L 190,290 L 200,320 L 150,340 L 100,320 Z' },
  { id: 'ant-shoulder-left', name: 'Left Shoulder', d: 'M 75,120 Q 60,130 63,150 L 95,165 L 105,160 Z' },
  { id: 'ant-upper-arm-left', name: 'Left Upper Arm', d: 'M 63,150 L 95,165 L 85,235 L 57,230 Z' },
  { id: 'ant-elbow-left', name: 'Left Elbow', d: 'M 57,230 L 85,235 L 82,255 L 53,250 Z' },
  { id: 'ant-forearm-left', name: 'Left Forearm', d: 'M 53,250 L 82,255 L 70,320 L 45,315 Z' },
  { id: 'ant-wrist-left', name: 'Left Wrist', d: 'M 45,315 L 70,320 L 68,335 L 43,330 Z' },
  { id: 'ant-palm-left', name: 'Left Palm', d: 'M 43,330 L 68,335 L 64,360 L 39,355 Z' },
  { id: 'ant-fingers-left', name: 'Left Fingers', d: 'M 39,355 L 64,360 Q 60,390 54,390 Q 40,390 39,355 Z' },
  { id: 'ant-shoulder-right', name: 'Right Shoulder', d: 'M 225,120 Q 240,130 237,150 L 205,165 L 195,160 Z' },
  { id: 'ant-upper-arm-right', name: 'Right Upper Arm', d: 'M 237,150 L 205,165 L 215,235 L 243,230 Z' },
  { id: 'ant-elbow-right', name: 'Right Elbow', d: 'M 243,230 L 215,235 L 218,255 L 247,250 Z' },
  { id: 'ant-forearm-right', name: 'Right Forearm', d: 'M 247,250 L 218,255 L 230,320 L 255,315 Z' },
  { id: 'ant-wrist-right', name: 'Right Wrist', d: 'M 255,315 L 230,320 L 232,335 L 257,330 Z' },
  { id: 'ant-palm-right', name: 'Right Palm', d: 'M 257,330 L 232,335 L 236,360 L 261,355 Z' },
  { id: 'ant-fingers-right', name: 'Right Fingers', d: 'M 261,355 L 236,360 Q 240,390 246,390 Q 260,390 261,355 Z' },
  { id: 'ant-upper-thigh-left', name: 'Left Upper Thigh', d: 'M 100,320 L 150,340 L 145,400 L 95,390 Z' },
  { id: 'ant-lower-thigh-left', name: 'Left Lower Thigh', d: 'M 95,390 L 145,400 L 138,460 L 100,455 Z' },
  { id: 'ant-knee-left', name: 'Left Knee', d: 'M 100,455 L 138,460 L 135,485 L 100,480 Z' },
  { id: 'ant-lower-leg-left', name: 'Left Lower Leg', d: 'M 100,480 L 135,485 L 130,560 L 108,555 Z' },
  { id: 'ant-ankle-left', name: 'Left Ankle', d: 'M 108,555 L 130,560 L 128,575 L 106,570 Z' },
  { id: 'ant-foot-top-left', name: 'Left Top of Foot', d: 'M 106,570 L 128,575 L 132,605 L 100,600 Z' },
  { id: 'ant-toes-left', name: 'Left Toes', d: 'M 100,600 L 132,605 Q 125,620 115,620 Q 100,615 100,600 Z' },
  { id: 'ant-upper-thigh-right', name: 'Right Upper Thigh', d: 'M 200,320 L 150,340 L 155,400 L 205,390 Z' },
  { id: 'ant-lower-thigh-right', name: 'Right Lower Thigh', d: 'M 205,390 L 155,400 L 162,460 L 200,455 Z' },
  { id: 'ant-knee-right', name: 'Right Knee', d: 'M 200,455 L 162,460 L 165,485 L 200,480 Z' },
  { id: 'ant-lower-leg-right', name: 'Right Lower Leg', d: 'M 200,480 L 165,485 L 170,560 L 192,555 Z' },
  { id: 'ant-ankle-right', name: 'Right Ankle', d: 'M 192,555 L 170,560 L 172,575 L 194,570 Z' },
  { id: 'ant-foot-top-right', name: 'Right Top of Foot', d: 'M 194,570 L 172,575 L 168,605 L 200,600 Z' },
  { id: 'ant-toes-right', name: 'Right Toes', d: 'M 200,600 L 168,605 Q 175,620 185,620 Q 200,615 200,600 Z' }
];

export const POSTERIOR_PAIN_REGIONS: PainBodyRegion[] = [
  { id: 'post-crown', name: 'Crown (Top of Head)', d: 'M 126,45 C 126,10 174,10 174,45 Q 150,50 126,45 Z' },
  { id: 'post-head-left', name: 'Left Back of Head', d: 'M 150,46.5 L 126,45 Q 124,65 132,72 L 150,72 Z' },
  { id: 'post-head-right', name: 'Right Back of Head', d: 'M 150,46.5 L 174,45 Q 176,65 168,72 L 150,72 Z' },
  { id: 'post-base-skull', name: 'Base of Skull', d: 'M 132,72 L 168,72 Q 160,88 150,90 Q 140,88 132,72 Z' },
  { id: 'post-neck', name: 'Neck (Back)', d: 'M 136,83 Q 150,92 164,83 L 168,105 L 132,105 Z' },
  { id: 'post-upper-back-left', name: 'Left Upper Back', d: 'M 150,105 L 132,105 Q 95,105 75,120 L 105,160 L 150,160 Z' },
  { id: 'post-upper-back-right', name: 'Right Upper Back', d: 'M 150,105 L 168,105 Q 205,105 225,120 L 195,160 L 150,160 Z' },
  { id: 'post-mid-back-left', name: 'Left Mid Back', d: 'M 150,160 L 105,160 L 115,210 L 150,210 Z' },
  { id: 'post-mid-back-right', name: 'Right Mid Back', d: 'M 150,160 L 195,160 L 185,210 L 150,210 Z' },
  { id: 'post-lower-back-left', name: 'Left Lower Back', d: 'M 150,210 L 115,210 L 118,250 L 114,270 L 150,270 Z' },
  { id: 'post-lower-back-right', name: 'Right Lower Back', d: 'M 150,210 L 185,210 L 182,250 L 186,270 L 150,270 Z' },
  { id: 'post-glutes-left', name: 'Left Glute', d: 'M 150,270 L 114,270 L 110,290 L 100,320 L 150,340 Z' },
  { id: 'post-glutes-right', name: 'Right Glute', d: 'M 150,270 L 186,270 L 190,290 L 200,320 L 150,340 Z' },
  { id: 'post-shoulder-left', name: 'Left Shoulder', d: 'M 75,120 Q 60,130 63,150 L 95,165 L 105,160 Z' },
  { id: 'post-upper-arm-left', name: 'Left Upper Arm', d: 'M 63,150 L 95,165 L 85,235 L 57,230 Z' },
  { id: 'post-elbow-left', name: 'Left Elbow', d: 'M 57,230 L 85,235 L 82,255 L 53,250 Z' },
  { id: 'post-forearm-left', name: 'Left Forearm', d: 'M 53,250 L 82,255 L 70,320 L 45,315 Z' },
  { id: 'post-wrist-left', name: 'Left Wrist', d: 'M 45,315 L 70,320 L 68,335 L 43,330 Z' },
  { id: 'post-hand-back-left', name: 'Left Back of Hand', d: 'M 43,330 L 68,335 L 64,360 L 39,355 Z' },
  { id: 'post-fingers-back-left', name: 'Left Fingers', d: 'M 39,355 L 64,360 Q 60,390 54,390 Q 40,390 39,355 Z' },
  { id: 'post-shoulder-right', name: 'Right Shoulder', d: 'M 225,120 Q 240,130 237,150 L 205,165 L 195,160 Z' },
  { id: 'post-upper-arm-right', name: 'Right Upper Arm', d: 'M 237,150 L 205,165 L 215,235 L 243,230 Z' },
  { id: 'post-elbow-right', name: 'Right Elbow', d: 'M 243,230 L 215,235 L 218,255 L 247,250 Z' },
  { id: 'post-forearm-right', name: 'Right Forearm', d: 'M 247,250 L 218,255 L 230,320 L 255,315 Z' },
  { id: 'post-wrist-right', name: 'Right Wrist', d: 'M 255,315 L 230,320 L 232,335 L 257,330 Z' },
  { id: 'post-hand-back-right', name: 'Right Back of Hand', d: 'M 257,330 L 232,335 L 236,360 L 261,355 Z' },
  { id: 'post-fingers-back-right', name: 'Right Fingers', d: 'M 261,355 L 236,360 Q 240,390 246,390 Q 260,390 261,355 Z' },
  { id: 'post-upper-thigh-left', name: 'Left Upper Thigh', d: 'M 100,320 L 150,340 L 145,400 L 95,390 Z' },
  { id: 'post-lower-thigh-left', name: 'Left Lower Thigh', d: 'M 95,390 L 145,400 L 138,460 L 100,455 Z' },
  { id: 'post-knee-left', name: 'Left Back of Knee', d: 'M 100,455 L 138,460 L 135,485 L 100,480 Z' },
  { id: 'post-calf-left', name: 'Left Calf', d: 'M 100,480 L 135,485 L 130,560 L 108,555 Z' },
  { id: 'post-ankle-left', name: 'Left Ankle', d: 'M 108,555 L 130,560 L 128,575 L 106,570 Z' },
  { id: 'post-heel-left', name: 'Left Heel', d: 'M 106,570 L 128,575 L 132,605 L 100,600 Z' },
  { id: 'post-sole-left', name: 'Left Sole', d: 'M 100,600 L 132,605 Q 125,620 115,620 Q 100,615 100,600 Z' },
  { id: 'post-upper-thigh-right', name: 'Right Upper Thigh', d: 'M 200,320 L 150,340 L 155,400 L 205,390 Z' },
  { id: 'post-lower-thigh-right', name: 'Right Lower Thigh', d: 'M 205,390 L 155,400 L 162,460 L 200,455 Z' },
  { id: 'post-knee-right', name: 'Right Back of Knee', d: 'M 200,455 L 162,460 L 165,485 L 200,480 Z' },
  { id: 'post-calf-right', name: 'Right Calf', d: 'M 200,480 L 165,485 L 170,560 L 192,555 Z' },
  { id: 'post-ankle-right', name: 'Right Ankle', d: 'M 192,555 L 170,560 L 172,575 L 194,570 Z' },
  { id: 'post-heel-right', name: 'Right Heel', d: 'M 194,570 L 172,575 L 168,605 L 200,600 Z' },
  { id: 'post-sole-right', name: 'Right Sole', d: 'M 200,600 L 168,605 Q 175,620 185,620 Q 200,615 200,600 Z' }
];

export const ALL_PAIN_REGION_NAMES: Record<string, string> = Object.fromEntries(
  [...ANTERIOR_PAIN_REGIONS, ...POSTERIOR_PAIN_REGIONS].map((r) => [r.id, r.name])
);

export const PAIN_SEVERITY_COLORS: Record<number, string> = {
  0: '#e5e7eb',
  1: '#d9f99d',
  2: '#bef264',
  3: '#fef08a',
  4: '#facc15',
  5: '#fb923c',
  6: '#f97316',
  7: '#ea580c',
  8: '#ef4444',
  9: '#dc2626',
  10: '#991b1b'
};

export const JOINT_DATA: Record<string, string[]> = {
  'Cervical Spine': ['Flexion', 'Extension', 'Lateral Flexion Left', 'Lateral Flexion Right', 'Rotation Left', 'Rotation Right'],
  'Shoulder': ['Flexion', 'Extension', 'Abduction', 'Adduction', 'Internal Rotation', 'External Rotation'],
  'Elbow': ['Flexion', 'Extension'],
  'Forearm': ['Supination', 'Pronation'],
  'Wrist': ['Flexion', 'Extension'],
  'Hand and thumb': ['CMC Flexion', 'CMC Extension', 'MP Flexion', 'MP Extension'],
  'Fingers': ['MP Flexion', 'PIP Flexion', 'DIP Flexion'],
  'Trunk and thoracic': ['Flexion', 'Extension', 'Rotation L/R'],
  'Hip': ['Flexion', 'Extension', 'Abduction', 'Adduction', 'Internal Rotation', 'External Rotation'],
  'Knee': ['Flexion', 'Extension'],
  'Ankle': ['Dorsiflexion', 'Plantarflexion', 'Inversion', 'Eversion'],
  'Tarsal': ['Inversion', 'Eversion'],
  'Foot': ['Flexors', 'Extensors'],
  'Trunk': ['Flexors', 'Extensor', 'R. Bending', 'L. Bending', 'R. Rotation', 'L. Rotation']
};

export const JOINT_HAS_SIDE: Record<string, boolean> = {
  'Shoulder': true,
  'Elbow': true,
  'Forearm': true,
  'Wrist': true,
  'Hand and thumb': true,
  'Fingers': true,
  'Hip': true,
  'Knee': true,
  'Ankle': true,
  'Tarsal': true,
  'Foot': true,
  'Trunk': true,
  'Trunk and thoracic': true
};

export const ROM_SELECT_JOINTS: string[] = [
  'Cervical Spine',
  'Shoulder',
  'Elbow',
  'Forearm',
  'Wrist',
  'Hand and thumb',
  'Fingers',
  'Trunk and thoracic',
  'Hip',
  'Knee',
  'Ankle',
  'Tarsal'
];

export const MMT_SELECT_JOINTS: string[] = [
  ...ROM_SELECT_JOINTS,
  'Foot',
  'Trunk'
];

export const MMT_SCALE_FULL: Record<string, string> = {
  '0': 'No contraction present',
  '1': 'Contraction visible without movement',
  '2': 'Movement possible without gravity or incomplete against gravity',
  '3': 'Movement possible against gravity into the fullest available range',
  '4': 'Movement possible against gravity and an added moderate resistance',
  '5': 'Muscle functions normally'
};

export const MUSCLE_TONE_DATA: Record<string, string[]> = {
  'Hip': ['Flexors', 'Extensors', 'Abductors', 'Adductors', 'Lateral Rot.', 'Medial Rot.'],
  'Knee': ['Flexors', 'Extensors'],
  'Ankle': ['Dorsi Flex.', 'Plantar Flex.', 'Inversors', 'Eversors'],
  'Foot': ['Flexors', 'Extensors'],
  'Trunk': ['Flexors', 'Extensor', 'R. Bending', 'L. Bending', 'R. Rotation', 'L. Rotation'],
  'Shoulder': ['Flexors', 'Extensors', 'Abductors', 'Adductors', 'Lateral Rot.', 'Medial Rot.', 'Elevators', 'Depressors', 'Antepulsors', 'Retropulsors'],
  'Elbow': ['Flexors', 'Extensors'],
  'Forearm': ['Supinators', 'Pronators'],
  'Wrist': ['Flexors', 'Extensors'],
  'Fingers': ['Flexors', 'Extensors', 'Abductors', 'Opposition']
};

export const MUSCLE_TONE_GROUPS = [
  { group: 'Lower Limb', joints: ['Hip', 'Knee', 'Ankle', 'Foot', 'Trunk'] },
  { group: 'Upper Limb', joints: ['Shoulder', 'Elbow', 'Forearm', 'Wrist', 'Fingers'] }
];

export const MUSCLE_TONE_SCALE: Record<string, string> = {
  '0': 'No increase in tone',
  '1': 'Slight increase in tone giving a catch when limb is moved',
  '2': 'More marked increase in tone',
  '3': 'Considerable increase in tone – passive movement difficult',
  '4': 'Limb rigid'
};

export const GAIT_OPTIONS: { value: string; shortLabel: string; fullLabel: string }[] = [
  { value: 'Normal', shortLabel: 'Normal', fullLabel: 'Normal' },
  { value: 'Antalgic', shortLabel: 'Antalgic', fullLabel: 'Antalgic (short stance on affected side)' },
  { value: 'Propulsive', shortLabel: 'Propulsive', fullLabel: 'Propulsive (parkinsonian)' },
  { value: 'Spastic', shortLabel: 'Spastic', fullLabel: 'Spastic (hemiplagic)' },
  { value: 'Scissors', shortLabel: 'Scissors', fullLabel: 'Scissors (crossing legs)' },
  { value: 'Crouch', shortLabel: 'Crouch', fullLabel: 'Crouch (flexed knee)' },
  { value: 'Ataxic', shortLabel: 'Ataxic', fullLabel: 'Ataxic (drunken-man)' },
  { value: 'Steppage', shortLabel: 'Steppage', fullLabel: 'Steppage (foot drop)' },
  { value: 'Waddling', shortLabel: 'Waddling', fullLabel: 'Waddling (duck like)' },
  { value: 'Trendelenburg', shortLabel: 'Trendelenburg', fullLabel: 'Trendelenburg (pelvic drop)' },
  { value: 'Magnetic', shortLabel: 'Magnetic', fullLabel: 'Magnetic (shuffling - feet stuck on ground)' },
  { value: 'Limping', shortLabel: 'Limping', fullLabel: 'Limping (painful)' }
];

export const PHYSIO_SECTION_TOGGLES: { id: string; label: string }[] = [
  { id: 'section-subjective', label: 'Subjective Assessment' },
  { id: 'section-pain', label: 'Pain Assessment' },
  { id: 'section-observation', label: 'Observation' },
  { id: 'section-palpation', label: 'Palpation' },
  { id: 'section-neuro', label: 'Neuro Assessment' },
  { id: 'section-examination', label: 'On Examination' },
  { id: 'section-diagnosis', label: 'Diagnosis & Investigation' },
  { id: 'section-management', label: 'Physiotherapy Management' }
];

export const SNC_SECTION_TOGGLES: { id: string; label: string }[] = [
  { id: 'section-pdf', label: 'Upload PDF' },
  { id: 'section-periodization', label: 'Season Periodization' },
  { id: 'section-training', label: 'Training Details' },
  { id: 'section-log', label: 'Exercise Log' },
  { id: 'section-wellness', label: 'Wellness Score' },
  { id: 'section-acwr', label: 'ACWR Monitoring' },
  { id: 'section-screening', label: 'Injury Risk Screening' },
  { id: 'section-coach-notes', label: 'Coach Notes' }
];

export const PATIENT_EDUCATION_OPTIONS: string[] = [
  'Explained the condition in detail',
  'Explained the outcome of short-term and long-term goals',
  'Explained the advantages and complications of the condition'
];

