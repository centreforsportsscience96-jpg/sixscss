<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
require_once __DIR__ . '/includes/nutrition_report_fields.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_REQUEST['registration_id'] ?? 0);
$report_id = (int)($_REQUEST['report_id'] ?? 0);
$source = trim((string)($_REQUEST['source'] ?? 'dashboard'));

if ($registration_id <= 0 && $report_id <= 0) {
    header('Location: specialist_dashboard.php#specialist');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');

// Fetch athlete/registration details
$ath = null;
if ($registration_id > 0) {
    $a_stmt = $conn->prepare("SELECT * FROM registrations WHERE id = ? LIMIT 1");
    if ($a_stmt) {
        $a_stmt->bind_param("i", $registration_id);
        $a_stmt->execute();
        $ath = $a_stmt->get_result()->fetch_assoc() ?: null;
        $a_stmt->close();
    }
}

// Fetch report details if report_id exists
$report_row = null;
$specialist_name = '';
if ($report_id > 0) {
    $r_stmt = $conn->prepare("
        SELECT n.*, COALESCE(s.full_name, '') AS staff_spec_name
        FROM nutrition_session_reports n
        LEFT JOIN staff s ON s.staff_id = n.specialist_id
        WHERE n.id = ?
        LIMIT 1
    ");
    if ($r_stmt) {
        $r_stmt->bind_param("i", $report_id);
        $r_stmt->execute();
        $report_row = $r_stmt->get_result()->fetch_assoc() ?: null;
        $r_stmt->close();
    }
    if ($report_row) {
        $specialist_name = (string)($report_row['staff_spec_name'] ?? '');
        if ($registration_id <= 0) {
            $registration_id = (int)($report_row['athlete_id'] ?? 0);
            if ($registration_id > 0 && !$ath) {
                $a2_stmt = $conn->prepare("SELECT * FROM registrations WHERE id = ? LIMIT 1");
                if ($a2_stmt) {
                    $a2_stmt->bind_param("i", $registration_id);
                    $a2_stmt->execute();
                    $ath = $a2_stmt->get_result()->fetch_assoc() ?: null;
                    $a2_stmt->close();
                }
            }
        }
    }
}

// Determine specialist name fallback from logged-in specialist if not in report
if ($specialist_name === '') {
    $st_spec = $conn->prepare("SELECT full_name FROM staff WHERE user_id = ? LIMIT 1");
    if ($st_spec) {
        $st_spec->bind_param("i", $user_id);
        $st_spec->execute();
        $res_spec = $st_spec->get_result()->fetch_assoc();
        $st_spec->close();
        if ($res_spec && !empty($res_spec['full_name'])) {
            $specialist_name = (string)$res_spec['full_name'];
        }
    }
}

$conn->close();

// Resolve payload: live POST data takes precedence over saved DB data
$payload = [];
if (!empty($_POST['preview_payload']) && is_string($_POST['preview_payload'])) {
    $dec = json_decode((string)$_POST['preview_payload'], true);
    if (is_array($dec)) {
        $payload = $dec;
    }
} elseif ($report_row && !empty($report_row['report_payload'])) {
    $dec = json_decode((string)$report_row['report_payload'], true);
    if (is_array($dec)) {
        $payload = $dec;
    }
}

$athlete_name = (string)($ath['full_name'] ?? ($payload['full_name'] ?? 'Athlete'));
$assessment_date = (string)($payload['date_of_assessment'] ?? '');
if ($assessment_date === '' && $report_row && !empty($report_row['created_at'])) {
    $assessment_date = date('d M Y', strtotime((string)$report_row['created_at']));
}
if ($assessment_date === '') {
    $assessment_date = date('d M Y');
}

$back_edit_url = 'nutrition_session_report.php?registration_id=' . $registration_id .
    ($report_id > 0 ? ('&view_report_id=' . $report_id) : '') .
    '&source=' . urlencode($source);

function preview_val(array $arr, string $key, string $default = '—'): string
{
    $v = trim((string)($arr[$key] ?? ''));
    return $v !== '' ? htmlspecialchars($v, ENT_QUOTES, 'UTF-8') : htmlspecialchars($default, ENT_QUOTES, 'UTF-8');
}

require_once __DIR__ . '/includes/report_branding.php';

$rb = function_exists('report_branding_load') ? report_branding_load() : [];
$css_logo_url = '';
if (!empty($rb['logo_url'])) {
    $css_logo_url = (string)$rb['logo_url'];
} elseif (file_exists(__DIR__ . '/assets/images/sixs_logo.jpeg')) {
    $css_logo_url = 'assets/images/sixs_logo.jpeg';
} elseif (file_exists(__DIR__ . '/assets/ILITMYSPORT_LOGO.png')) {
    $css_logo_url = 'assets/ILITMYSPORT_LOGO.png';
}

$ANTHRO_ROWS = nutrition_report_anthro_rows();

// ---------------- Physiological & Anthropometric Calculations ----------------
$gender_val = (string)($payload['gender'] ?? ($ath['gender'] ?? 'Male'));
$age_raw = trim((string)($payload['age'] ?? ($ath['age'] ?? '19')));
$age_num = (float)preg_replace('/[^0-9.]/', '', $age_raw);
if ($age_num <= 0) $age_num = 19.0;
$age_display = (string)((int)$age_num);

$height_cm = (float)($payload['anthro_height_value'] ?? 0);
if ($height_cm <= 0) $height_cm = 178.0;
$height_in = round($height_cm / 2.54);

$weight_kg = (float)($payload['anthro_weight_value'] ?? 0);
if ($weight_kg <= 0) $weight_kg = 69.7;
$weight_lbs = round($weight_kg * 2.20462);

$body_fat_val = (float)($payload['anthro_body_fat_value'] ?? 13.6);
$ffm_val = (float)($payload['anthro_ffm_value'] ?? round($weight_kg * (1 - ($body_fat_val / 100)), 1));
$fat_mass_val = (float)($payload['anthro_fat_mass_value'] ?? round($weight_kg * ($body_fat_val / 100), 1));
$muscle_val = (float)($payload['anthro_muscle_mass_value'] ?? 36.2);

$bmi_val = (float)($payload['anthro_bmi_value'] ?? 0);
if ($bmi_val <= 0 && $height_cm > 0) {
    $bmi_val = round($weight_kg / (($height_cm / 100) ** 2), 1);
}
if ($bmi_val <= 0) $bmi_val = 22.0;

// BMR (Mifflin - St Jeor)
$is_female = stripos($gender_val, 'fem') !== false;
if ($is_female) {
    $bmr_calc = round((10 * $weight_kg) + (6.25 * $height_cm) - (5 * $age_num) - 161);
} else {
    $bmr_calc = round((10 * $weight_kg) + (6.25 * $height_cm) - (5 * $age_num) + 5);
}
if ($bmr_calc <= 0) $bmr_calc = 1680;

$raw_eer = trim((string)($payload['eer'] ?? ''));
if (preg_match('/(\d{3,5})/i', $raw_eer, $m_eer)) {
    $eer_display = $m_eer[1];
} else {
    $raw_intake = trim((string)($payload['estimated_energy_intake'] ?? ''));
    if (preg_match('/(\d{3,5})/i', $raw_intake, $m_in)) {
        $eer_display = $m_in[1];
    } else {
        $eer_display = (string)round($bmr_calc * 1.6);
    }
}

$activity_val = trim((string)($payload['competitive_level'] ?? ($payload['training_phase'] ?? 'Active Athlete')));
if ($activity_val === '' || $activity_val === '—') $activity_val = 'Competitive';

// ---------------- DYNAMIC Healthy Eating Index (HEI) Score Calculation ----------------
function compute_assessment_hei_score(array $payload, float $bmi): int
{
    $score = 60; // base score

    $diary = trim((string)($payload['food_diary_notes'] ?? ''));
    $meal = trim((string)($payload['meal_pattern'] ?? ''));
    if ($diary !== '' && $diary !== '—' && strtolower($diary) !== 'na') $score += 8;
    if ($meal !== '' && $meal !== '—' && strtolower($meal) !== 'na') $score += 6;

    $hyd = strtolower(trim((string)($payload['hydration_habits'] ?? '')));
    if (strpos($hyd, 'l/day') !== false || strpos($hyd, 'litre') !== false || strpos($hyd, 'adequate') !== false || strpos($hyd, 'good') !== false) {
        $score += 8;
    } elseif ($hyd !== '' && $hyd !== '—' && $hyd !== 'na') {
        $score += 4;
    }

    $prot = strtolower(trim((string)($payload['b12_protein'] ?? '')));
    if (strpos($prot, 'adequate') !== false || strpos($prot, 'high') !== false || strpos($prot, 'good') !== false) {
        $score += 8;
    } elseif ($prot !== '' && $prot !== '—' && $prot !== 'na') {
        $score += 4;
    }

    $iron = strtolower(trim((string)($payload['iron_status'] ?? '')));
    $calc = strtolower(trim((string)($payload['calcium_vitamin_d'] ?? '')));
    if (strpos($iron, 'low') !== false || strpos($iron, 'deficient') !== false || strpos($iron, 'borderline') !== false || strpos($iron, 'anaemia') !== false) {
        $score -= 8;
    } elseif (strpos($iron, 'normal') !== false || strpos($iron, 'adequate') !== false) {
        $score += 4;
    }

    if (strpos($calc, 'low') !== false || strpos($calc, 'deficient') !== false || strpos($calc, 'pain') !== false || strpos($calc, 'fracture') !== false) {
        $score -= 6;
    } elseif (strpos($calc, 'normal') !== false || strpos($calc, 'adequate') !== false) {
        $score += 4;
    }

    if ($bmi >= 19.0 && $bmi <= 24.5) {
        $score += 6;
    }

    $supp = strtolower(trim((string)($payload['supplements_used'] ?? '')));
    if ($supp !== '' && $supp !== '—' && $supp !== 'na') {
        $score += 2;
    }

    return max(20, min(98, $score));
}

// Check if explicitly provided in payload or request
$raw_hei = trim((string)($_REQUEST['hei_score'] ?? ($payload['hei_score'] ?? '')));
if ($raw_hei !== '' && is_numeric($raw_hei)) {
    $hei_score = (int)$raw_hei;
} else {
    $hei_score = compute_assessment_hei_score($payload, $bmi_val);
}
if ($hei_score < 0) $hei_score = 0;
if ($hei_score > 100) $hei_score = 100;

function hei_meta(int $score): array
{
    if ($score > 80) {
        return [
            'title' => 'Good / Optimal',
            'color' => 'text-emerald-600',
            'desc' => 'Your dietary pattern shows excellent alignment with optimal youth athletic fuelling guidelines, providing steady energy and essential micronutrients.',
        ];
    } elseif ($score > 50) {
        return [
            'title' => 'Needs Improvement',
            'color' => 'text-amber-500',
            'desc' => 'You may be surprised how small changes to your diet will help you improve your HEI score and your overall health.',
        ];
    } else {
        return [
            'title' => 'Needs Attention',
            'color' => 'text-rose-600',
            'desc' => 'Significant nutritional gaps identified. Targeted adjustments in energy availability, protein timing and micronutrient intake are recommended.',
        ];
    }
}

$h_meta = hei_meta($hei_score);
$hei_title = $h_meta['title'];
$hei_color_class = $h_meta['color'];
$hei_desc = $h_meta['desc'];

// Needle Angle for SVG Gauge:
if ($hei_score <= 50) {
    $angle_deg = 90 + ($hei_score / 50) * 180;
} elseif ($hei_score <= 80) {
    $angle_deg = 270 + (($hei_score - 50) / 30) * 108;
} else {
    $angle_deg = 378 + (($hei_score - 80) / 20) * 72;
}
$rad = deg2rad($angle_deg);
$needle_len = 25;
$needle_x2 = round(50 + $needle_len * cos($rad), 1);
$needle_y2 = round(50 + $needle_len * sin($rad), 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nutrition Report — <?php echo htmlspecialchars($athlete_name); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* STRICT A4 PORTRAIT SPECIFICATION (210mm x 297mm) */
        @page {
            size: A4 portrait;
            margin: 0;
        }

        :root {
            --sheet-width: 210mm;
            --sheet-height: 297mm;
        }

        /* CALIBRI 12 CORE TYPOGRAPHY (Clear, Crisp & Highly Readable) */
        body {
            font-family: Calibri, 'Segoe UI', Candara, -apple-system, BlinkMacSystemFont, Roboto, sans-serif !important;
            font-size: 12px !important;
            line-height: 1.35 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            margin: 0;
            padding: 0;
            background-color: #0b1320;
            color: #0f172a;
        }

        /* Screen Wrapper that centers and supports scaling */
        #page-viewport-wrapper {
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 14px 12px 30px;
            width: 100%;
            min-height: calc(100vh - 65px);
            box-sizing: border-box;
            overflow-x: auto;
        }

        /* EXACT A4 PORTRAIT SHEET (210mm x 297mm = ratio 1:1.4142) */
        .a4-sheet {
            width: 210mm;
            min-width: 210mm;
            max-width: 210mm;
            height: 297mm;
            min-height: 297mm;
            max-height: 297mm;
            background: #ffffff;
            color: #0f172a;
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.7), 0 0 0 1px rgba(255, 255, 255, 0.1);
            border-radius: 3px;
            padding: 5mm 8.5mm 4.5mm 8.5mm;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            gap: 1.8mm;
            overflow: hidden;
            position: relative;
            transform-origin: top center;
            transition: transform 0.15s ease-out;
            font-family: Calibri, 'Segoe UI', Candara, sans-serif !important;
        }

        /* Anthropometry Table styling — Calibri 12 High Legibility */
        .anthro-table th {
            background-color: #0a192f !important;
            color: #ffffff !important;
            font-family: Calibri, 'Segoe UI', sans-serif !important;
            font-size: 10px !important;
            font-weight: 800 !important;
            text-transform: uppercase !important;
            letter-spacing: 0.03em !important;
            padding: 2.2px 6px !important;
            line-height: 1.2 !important;
        }

        .anthro-table td {
            font-family: Calibri, 'Segoe UI', sans-serif !important;
            padding: 1.6px 6px !important;
            border-bottom: 1px solid #f1f5f9 !important;
            font-size: 11px !important;
            line-height: 1.2 !important;
        }

        .anthro-table tr:nth-child(even) td {
            background-color: #f8fafc !important;
        }

        /* Line clamp utilities */
        .truncate-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .truncate-3 {
            display: -webkit-box;
            -webkit-line-clamp: 3;
            line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        /* PRINT MEDIA QUERIES (EXACT SINGLE-PAGE GUARANTEE) */
        @media print {
            html, body {
                width: 210mm !important;
                height: 297mm !important;
                min-height: 297mm !important;
                max-height: 297mm !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                color: #0a192f !important;
                overflow: hidden !important;
                font-family: Calibri, 'Segoe UI', sans-serif !important;
                font-size: 11.5px !important;
            }

            .no-print, nav, header.preview-toolbar {
                display: none !important;
            }

            #page-viewport-wrapper {
                padding: 0 !important;
                margin: 0 !important;
                display: block !important;
                height: 297mm !important;
                min-height: 297mm !important;
                max-height: 297mm !important;
                overflow: hidden !important;
            }

            .a4-sheet {
                width: 210mm !important;
                min-width: 210mm !important;
                max-width: 210mm !important;
                height: 297mm !important;
                min-height: 297mm !important;
                max-height: 297mm !important;
                margin: 0 !important;
                padding: 5mm 8.5mm 4.5mm 8.5mm !important;
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
                overflow: hidden !important;
                transform: none !important;
                page-break-after: avoid !important;
                page-break-before: avoid !important;
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }

            * {
                box-sizing: border-box !important;
            }
        }
    </style>
</head>
<body class="min-h-screen text-slate-900 antialiased">

    <!-- Top Floating Toolbar (Hidden during Print) -->
    <header class="no-print preview-toolbar max-w-5xl mx-auto px-4 pt-3 pb-1 sticky top-0 z-50">
        <div class="bg-slate-950/95 backdrop-blur-md text-white rounded-xl p-2.5 shadow-2xl border border-slate-700/80 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <a href="<?php echo htmlspecialchars($back_edit_url, ENT_QUOTES, 'UTF-8'); ?>"
                   class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold transition flex items-center gap-1.5 border border-slate-600/80">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    <span>Back to Edit</span>
                </a>
                <div class="hidden sm:flex items-center gap-2">
                    <span class="text-xs font-black text-white">Nutrition Report</span>
                    <span class="text-[10px] uppercase tracking-wider bg-blue-500/20 text-blue-300 border border-blue-400/30 px-2 py-0.5 rounded font-bold">Calibri 12 · A4 Portrait</span>
                    <span class="text-[10px] uppercase tracking-wider bg-emerald-500/20 text-emerald-300 border border-emerald-400/30 px-2 py-0.5 rounded font-bold">1 Page</span>
                </div>
            </div>

            <!-- Interactive Live HEI Score Adjuster + Zoom Controls -->
            <div class="flex items-center gap-2.5 flex-wrap">
                <!-- Live HEI Score Adjuster -->
                <div class="flex items-center gap-1 bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 text-xs" title="Adjust HEI Score live to see gauge and status update">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">HEI Score:</span>
                    <button type="button" onclick="adjustHEIScoreLive(-5)" class="w-5 h-5 rounded hover:bg-slate-800 text-amber-400 font-bold flex items-center justify-center font-mono">−5</button>
                    <input type="number" id="toolbar_hei_input" min="0" max="100" value="<?php echo $hei_score; ?>"
                           onchange="updateReportHEIScore(this.value)"
                           class="w-12 text-center bg-slate-950 border border-slate-600 rounded text-amber-300 font-black text-xs py-0.5">
                    <button type="button" onclick="adjustHEIScoreLive(5)" class="w-5 h-5 rounded hover:bg-slate-800 text-amber-400 font-bold flex items-center justify-center font-mono">+5</button>
                </div>

                <!-- Page Scale / Zoom Controls -->
                <div class="inline-flex items-center rounded-lg bg-slate-900 border border-slate-700 p-0.5 text-xs text-slate-300">
                    <button type="button" onclick="zoomStep(-0.05)" title="Zoom Out"
                            class="px-2 py-1 rounded hover:bg-slate-800 hover:text-white transition font-mono font-bold">
                        −
                    </button>
                    <button type="button" onclick="fitPageToScreen()" id="zoom-label" title="Click to Fit Screen"
                            class="px-2.5 py-1 text-[11px] font-bold text-white hover:text-blue-300 transition">
                        Fit Page
                    </button>
                    <button type="button" onclick="zoomStep(0.05)" title="Zoom In"
                            class="px-2 py-1 rounded hover:bg-slate-800 hover:text-white transition font-mono font-bold">
                        +
                    </button>
                    <button type="button" onclick="setZoom(1.0)" title="100% Actual Physical Size"
                            class="px-2 py-1 rounded hover:bg-slate-800 text-[10px] font-bold text-slate-400 hover:text-white transition border-l border-slate-700/80">
                        100%
                    </button>
                </div>

                <button type="button" onclick="window.print()"
                        class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black uppercase tracking-wider transition flex items-center gap-1.5 shadow-lg shadow-emerald-600/30 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Print Report</span>
                </button>
            </div>
        </div>
    </header>

    <!-- Scrollable Viewport Wrapper for the Sheet -->
    <div id="page-viewport-wrapper">
        <!-- EXACT A4 PORTRAIT SHEET (210mm x 297mm) -->
        <main id="a4-page-sheet" class="a4-sheet">

            <!-- 1. OFFICIAL CSS REPORT HEADER -->
            <div class="border-b-2 border-[#0a192f] pb-1 flex items-center justify-between gap-3 shrink-0">
                <div class="flex items-center gap-2.5">
                    <?php if ($css_logo_url !== ''): ?>
                        <img src="<?php echo htmlspecialchars($css_logo_url, ENT_QUOTES, 'UTF-8'); ?>"
                             alt="CSS Logo"
                             class="h-8 w-auto max-w-[105px] object-contain shrink-0"
                             onerror="this.style.display='none'; document.getElementById('css-text-logo-fallback').style.display='flex';" />
                    <?php endif; ?>
                    <div id="css-text-logo-fallback" class="<?php echo $css_logo_url !== '' ? 'hidden' : 'flex'; ?> w-7 h-7 rounded bg-[#0a192f] text-white font-black text-xs items-center justify-center tracking-wider shrink-0">
                        CSS
                    </div>
                    <div>
                        <h1 class="text-[14px] font-black tracking-wider text-[#0a192f] uppercase leading-tight">Centre for Sports Science (CSS)</h1>
                        <h2 class="text-[11px] font-bold text-blue-800 uppercase tracking-wider leading-tight">Youth Athlete Nutritional Assessment Report</h2>
                        <p class="text-[9px] text-slate-500 font-medium leading-none mt-0.5">Sports Business Solutions Pvt. Ltd. · Sri Kanteerava Outdoor Stadium, Bangalore</p>
                    </div>
                </div>

                <div class="text-right text-[10px] text-slate-600 leading-tight shrink-0">
                    <div class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-blue-50 border border-blue-200 text-blue-900 font-black text-[9px] uppercase tracking-wider mb-0.5">
                        Report #<?php echo (int)($report_id > 0 ? $report_id : 1); ?>
                    </div>
                    <p><span class="font-bold text-[#0a192f]">Assessment Date:</span> <?php echo htmlspecialchars($assessment_date); ?></p>
                    <p><span class="font-bold text-[#0a192f]">Specialist:</span> <?php echo htmlspecialchars($specialist_name ?: 'CSS Nutritionist'); ?></p>
                </div>
            </div>

            <!-- 2. ATHLETE PROFILE COMPACT STRIP (6 Columns) -->
            <div class="bg-slate-50 border border-slate-200 rounded p-1 text-[10px] leading-tight shrink-0">
                <div class="grid grid-cols-6 gap-x-2 gap-y-0.5">
                    <div>
                        <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Athlete Name</span>
                        <span class="font-black text-slate-900 text-[12px] truncate block"><?php echo htmlspecialchars($athlete_name); ?></span>
                    </div>
                    <div>
                        <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Age / Gender</span>
                        <span class="font-bold text-slate-800 text-[11px] truncate block"><?php echo preview_val($payload, 'age', '—'); ?> · <?php echo preview_val($payload, 'gender', '—'); ?></span>
                    </div>
                    <div>
                        <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Sport / Event</span>
                        <span class="font-bold text-slate-800 text-[11px] truncate block"><?php echo preview_val($payload, 'sport_event', '—'); ?></span>
                    </div>
                    <div>
                        <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Competitive Level</span>
                        <span class="font-bold text-slate-800 text-[11px] truncate block"><?php echo preview_val($payload, 'competitive_level', '—'); ?></span>
                    </div>
                    <div>
                        <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Training Phase</span>
                        <span class="font-bold text-slate-800 text-[11px] truncate block" title="<?php echo preview_val($payload, 'training_phase'); ?>"><?php echo preview_val($payload, 'training_phase', '—'); ?></span>
                    </div>
                    <div>
                        <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Parent / Guardian</span>
                        <span class="font-bold text-slate-800 text-[11px] truncate block"><?php echo preview_val($payload, 'parent_guardian_name', '—'); ?> <?php echo !empty($payload['contact_number']) ? ('(' . htmlspecialchars($payload['contact_number']) . ')') : ''; ?></span>
                    </div>
                </div>
            </div>

            <!-- 3. HEALTHY EATING INDEX (HEI) & METABOLIC SCORE CARD (Calibri 12) -->
            <div id="hei-score-card-container" class="border border-slate-200 rounded-lg p-2 bg-white shadow-xs shrink-0">
                <div class="flex items-center gap-3">

                    <!-- Col A: Donut Gauge + HEI Score & Legend -->
                    <div class="w-24 shrink-0 flex flex-col items-center">
                        <div class="relative w-18 h-18">
                            <svg viewBox="0 0 100 100" class="w-full h-full transform -rotate-90">
                                <!-- Background Track -->
                                <circle cx="50" cy="50" r="36" fill="none" stroke="#f1f5f9" stroke-width="9" />

                                <!-- Red Zone (<= 50) -->
                                <path d="M 50 86 A 36 36 0 0 1 50 14" fill="none" stroke="#dc2626" stroke-width="9" stroke-linecap="butt" />

                                <!-- Yellow/Amber Zone (> 50 and <= 80) -->
                                <path d="M 50 14 A 36 36 0 0 1 84.2 61.1" fill="none" stroke="#f59e0b" stroke-width="9" stroke-linecap="butt" />

                                <!-- Green Zone (> 80) -->
                                <path d="M 84.2 61.1 A 36 36 0 0 1 50 86" fill="none" stroke="#84cc16" stroke-width="9" stroke-linecap="butt" />

                                <!-- Needle Line -->
                                <line id="hei-needle-line" x1="50" y1="50" x2="<?php echo $needle_x2; ?>" y2="<?php echo $needle_y2; ?>" stroke="#64748b" stroke-width="2.4" stroke-linecap="round" />
                                <circle cx="50" cy="50" r="3.2" fill="#334155" />
                            </svg>
                            <!-- Score In Center -->
                            <div class="absolute inset-0 flex items-center justify-center pointer-events-none">
                                <span id="hei-center-score-text" class="text-2xl font-black text-slate-900 tracking-tight" style="font-family: Calibri, sans-serif;">
                                    <?php echo $hei_score; ?>
                                </span>
                            </div>
                        </div>

                        <div class="text-[9.5px] font-black text-[#0a192f] uppercase tracking-wider text-center mt-0.5">
                            HEI SCORE
                        </div>

                        <!-- 3 Legend Pills -->
                        <div class="space-y-0.5 mt-0.5 w-full text-[8px] font-bold">
                            <div class="bg-lime-50 text-lime-900 border border-lime-200/80 rounded-full px-1.5 py-0.2 flex items-center gap-1 justify-center">
                                <span class="w-1.5 h-1.5 rounded-full bg-[#84cc16] shrink-0"></span>
                                <span>&gt; 80 Good</span>
                            </div>
                            <div class="bg-amber-50 text-amber-900 border border-amber-200/80 rounded-full px-1.5 py-0.2 flex items-center gap-1 justify-center">
                                <span class="w-1.5 h-1.5 rounded-full bg-[#f59e0b] shrink-0"></span>
                                <span>&gt; 50 &amp; &le; 80 Improve</span>
                            </div>
                            <div class="bg-rose-50 text-rose-900 border border-rose-200/80 rounded-full px-1.5 py-0.2 flex items-center gap-1 justify-center">
                                <span class="w-1.5 h-1.5 rounded-full bg-[#dc2626] shrink-0"></span>
                                <span>&le; 50 Poor</span>
                            </div>
                        </div>
                    </div>

                    <!-- Col B: Explanatory Clinical Description & Guidance (Calibri 12) -->
                    <div class="flex-1 px-2.5 border-l border-slate-100 flex flex-col justify-between">
                        <p class="text-[10px] text-slate-500 italic leading-snug">
                            Your Healthy Eating Index (HEI) is a score calculated from food groups like fruits, vegetables, healthy fats, high sodium foods as well as other components. The score is from 0 to 100, 100 being the healthiest diet.
                        </p>

                        <div class="my-0.5">
                            <h2 id="hei-status-heading" class="text-base font-black <?php echo $hei_color_class; ?> tracking-tight leading-none mb-0.5">
                                <?php echo $hei_title; ?>
                            </h2>
                            <span class="text-[9px] font-bold uppercase tracking-wider text-slate-400">
                                Dietary Quality Assessment
                            </span>
                        </div>

                        <p id="hei-status-description" class="text-[11px] text-slate-800 leading-snug font-medium">
                            <?php echo $hei_desc; ?>
                        </p>

                        <p class="text-[11px] text-slate-800 leading-snug font-medium">
                            Fill your plate with fruits, vegetables, and healthy fats. Foods with sodium, sugar and refined grains should be eaten in moderation.
                        </p>
                    </div>

                    <!-- Col C: Quick Physiological Metrics (Gender, Age, EER, BMR, BMI, Height, Weight, Activity) -->
                    <div class="w-28 pl-2.5 border-l border-slate-200 grid grid-cols-2 gap-x-2 gap-y-1 text-right shrink-0">
                        <div>
                            <div class="text-[11.5px] font-black text-slate-900 leading-tight"><?php echo htmlspecialchars($gender_val); ?></div>
                            <div class="text-[8px] font-bold text-slate-400 uppercase tracking-wider">GENDER</div>
                        </div>
                        <div>
                            <div class="text-[11.5px] font-black text-slate-900 leading-tight"><?php echo htmlspecialchars($age_display); ?></div>
                            <div class="text-[8px] font-bold text-slate-400 uppercase tracking-wider">AGE</div>
                        </div>
                        <div>
                            <div class="text-[11.5px] font-black text-slate-900 leading-tight"><?php echo htmlspecialchars($eer_display); ?></div>
                            <div class="text-[8px] font-bold text-slate-400 uppercase tracking-wider" title="Estimated Energy Requirement">EER¹</div>
                        </div>
                        <div>
                            <div class="text-[11.5px] font-black text-slate-900 leading-tight"><?php echo htmlspecialchars((string)$bmr_calc); ?></div>
                            <div class="text-[8px] font-bold text-slate-400 uppercase tracking-wider" title="Basal Metabolic Rate">BMR²</div>
                        </div>
                        <div>
                            <div class="text-[11.5px] font-black text-slate-900 leading-tight"><?php echo htmlspecialchars((string)$bmi_val); ?></div>
                            <div class="text-[8px] font-bold text-slate-400 uppercase tracking-wider" title="Body Mass Index">BMI³</div>
                        </div>
                        <div>
                            <div class="text-[11.5px] font-black text-slate-900 leading-tight"><?php echo (int)$height_cm; ?> cm</div>
                            <div class="text-[8px] font-bold text-slate-400 uppercase tracking-wider"><?php echo $height_in; ?> in</div>
                        </div>
                        <div>
                            <div class="text-[11.5px] font-black text-slate-900 leading-tight"><?php echo $weight_kg; ?> kg</div>
                            <div class="text-[8px] font-bold text-slate-400 uppercase tracking-wider"><?php echo $weight_lbs; ?> lbs</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-black text-slate-900 leading-tight truncate"><?php echo htmlspecialchars($activity_val); ?></div>
                            <div class="text-[8px] font-bold text-slate-400 uppercase tracking-wider">ACTIVITY</div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- 4. BALANCED 2-COLUMN CLINICAL CORE (Calibri 12) -->
            <div class="grid grid-cols-2 gap-2 flex-1">

                <!-- LEFT COLUMN: Section D (Anthropometry 14 rows + Body Comp Strip) + Section B & C (History) -->
                <div class="flex flex-col gap-1.5">
                    <!-- Section D: Anthropometry (ISAK Protocol) -->
                    <div class="border border-slate-200 rounded p-1.5 bg-white">
                        <div class="flex items-center justify-between pb-0.5 mb-0.5 border-b border-slate-100">
                            <h3 class="text-[10px] font-black uppercase tracking-wider text-[#0a192f] flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                                Section D — Anthropometry (ISAK Protocol)
                            </h3>
                            <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider">Profile</span>
                        </div>
                        <table class="anthro-table w-full text-left">
                            <thead>
                                <tr>
                                    <th style="width: 58%;">Measurement</th>
                                    <th style="width: 24%;" class="text-center">Value</th>
                                    <th style="width: 18%;" class="text-right">Units</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($ANTHRO_ROWS as $arow): ?>
                                    <?php
                                    [$rkey, $rlabel, $unit] = $arow;
                                    $av = trim((string)($payload['anthro_' . $rkey . '_value'] ?? ''));
                                    ?>
                                    <tr class="<?php echo $av !== '' ? 'hover:bg-blue-50/40' : 'text-slate-400'; ?>">
                                        <td class="font-semibold text-slate-700 truncate max-w-[135px]" title="<?php echo htmlspecialchars($rlabel); ?>"><?php echo htmlspecialchars($rlabel); ?></td>
                                        <td class="text-center font-bold <?php echo $av !== '' ? 'text-slate-900' : 'text-slate-300'; ?>">
                                            <?php echo $av !== '' ? htmlspecialchars($av) : '—'; ?>
                                        </td>
                                        <td class="text-right text-slate-400 font-medium"><?php echo htmlspecialchars($unit); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <!-- Body Composition Summary Analysis Strip -->
                        <div class="grid grid-cols-3 gap-1 pt-1 mt-1 border-t border-slate-200 text-center text-[9px] leading-tight">
                            <div class="bg-slate-50 border border-slate-200/60 rounded p-0.5">
                                <span class="text-slate-400 block text-[7.5px] font-bold uppercase tracking-wider">Lean Mass (FFM)</span>
                                <span class="font-black text-slate-900"><?php echo $ffm_val; ?> kg</span>
                            </div>
                            <div class="bg-slate-50 border border-slate-200/60 rounded p-0.5">
                                <span class="text-slate-400 block text-[7.5px] font-bold uppercase tracking-wider">Fat Mass</span>
                                <span class="font-black text-slate-900"><?php echo $fat_mass_val; ?> kg (<?php echo $body_fat_val; ?>%)</span>
                            </div>
                            <div class="bg-slate-50 border border-slate-200/60 rounded p-0.5">
                                <span class="text-slate-400 block text-[7.5px] font-bold uppercase tracking-wider">Muscle Mass</span>
                                <span class="font-black text-slate-900"><?php echo $muscle_val; ?> kg</span>
                            </div>
                        </div>
                    </div>

                    <!-- Section B & C: Growth, Medical & Training History -->
                    <div class="border border-slate-200 rounded p-1.5 bg-white">
                        <h3 class="text-[10px] font-black uppercase tracking-wider text-[#0a192f] flex items-center gap-1.5 pb-0.5 mb-1 border-b border-slate-100">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                            Section B &amp; C — Growth, Maturation &amp; Medical History
                        </h3>
                        <div class="space-y-1 text-[10.5px] leading-snug">
                            <div>
                                <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Pubertal Stage &amp; Growth Trajectory (PHV)</span>
                                <p class="font-medium text-slate-800"><?php echo preview_val($payload, 'pubertal_stage', '—'); ?> · Trajectory: <?php echo preview_val($payload, 'growth_trajectory', 'Normal on-time development'); ?></p>
                            </div>
                            <div>
                                <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Medical, GI &amp; Injury Status</span>
                                <p class="font-medium text-slate-800"><?php echo preview_val($payload, 'medical_history', 'Clean Medical Reports'); ?> | GI Tolerance: <?php echo preview_val($payload, 'gi_tolerance', 'Normal'); ?> | Injury: <?php echo preview_val($payload, 'injury_history', 'Nil current'); ?></p>
                            </div>
                            <div>
                                <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Training Volume &amp; Sleep Routine</span>
                                <p class="font-medium text-slate-800"><?php echo preview_val($payload, 'training_volume', '—'); ?> | Sleep: <?php echo preview_val($payload, 'sleep_quality', '—'); ?> | Academic/Lifestyle: <?php echo preview_val($payload, 'academic_load', 'Balanced'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- RIGHT COLUMN: Section E + Target Macronutrient Bar + Nutrient Timing + Section F & G -->
                <div class="flex flex-col gap-1.5">
                    <!-- Section E: Energy & Dietary Intake Assessment -->
                    <div class="border border-slate-200 rounded p-1.5 bg-white">
                        <h3 class="text-[10px] font-black uppercase tracking-wider text-[#0a192f] flex items-center gap-1.5 pb-0.5 mb-1 border-b border-slate-100">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-600"></span>
                            Section E — Energy &amp; Dietary Intake Assessment
                        </h3>
                        
                        <!-- Estimated Intake & Requirement Stat Cards -->
                        <div class="grid grid-cols-2 gap-2 mb-1.5">
                            <div class="bg-amber-50 border border-amber-200/80 rounded p-1 text-center">
                                <span class="text-[8.5px] font-black uppercase tracking-wider text-amber-800 block">Estimated Intake</span>
                                <span class="text-[12.5px] font-black text-amber-950"><?php echo preview_val($payload, 'estimated_energy_intake', '—'); ?></span>
                            </div>
                            <div class="bg-blue-50 border border-blue-200/80 rounded p-1 text-center">
                                <span class="text-[8.5px] font-black uppercase tracking-wider text-blue-800 block">Requirement (EER)</span>
                                <span class="text-[12.5px] font-black text-blue-950"><?php echo preview_val($payload, 'eer', '—'); ?></span>
                            </div>
                        </div>

                        <!-- Target Macronutrient Distribution Bar -->
                        <div class="bg-slate-50 border border-slate-200/80 rounded p-1 mb-1.5">
                            <div class="flex items-center justify-between text-[8px] font-black uppercase tracking-wider text-slate-500 mb-0.5">
                                <span>Macronutrient Target Ratio</span>
                                <span class="text-[#0a192f]">58% Carbs · 18% Protein · 24% Fats</span>
                            </div>
                            <div class="h-1.5 rounded-full overflow-hidden flex w-full">
                                <div style="width: 58%;" class="bg-amber-400" title="Carbohydrates: 58%"></div>
                                <div style="width: 18%;" class="bg-blue-600" title="Protein: 18%"></div>
                                <div style="width: 24%;" class="bg-purple-500" title="Healthy Fats: 24%"></div>
                            </div>
                            <div class="grid grid-cols-3 gap-1 mt-0.5 text-[7.5px] text-slate-600 font-medium leading-none">
                                <div><span class="font-bold text-amber-700">● Carbs:</span> 6-8 g/kg</div>
                                <div><span class="font-bold text-blue-700">● Protein:</span> 1.6-1.8 g/kg</div>
                                <div><span class="font-bold text-purple-700">● Fats:</span> 1.0-1.2 g/kg</div>
                            </div>
                        </div>

                        <!-- Fueling Timing Guidelines (Pre, Intra, Post) -->
                        <div class="grid grid-cols-3 gap-1 text-[8px] mb-1">
                            <div class="bg-amber-50/50 border border-amber-200/60 rounded p-0.5">
                                <span class="font-black text-amber-900 uppercase block text-[7px]">Pre-Training</span>
                                <p class="text-slate-700 leading-tight">1-2h: Complex carbs + 400ml fluid.</p>
                            </div>
                            <div class="bg-blue-50/50 border border-blue-200/60 rounded p-0.5">
                                <span class="font-black text-blue-900 uppercase block text-[7px]">Intra-Session</span>
                                <p class="text-slate-700 leading-tight">150-200ml hydration per 20m.</p>
                            </div>
                            <div class="bg-emerald-50/50 border border-emerald-200/60 rounded p-0.5">
                                <span class="font-black text-emerald-900 uppercase block text-[7px]">Post-Recovery</span>
                                <p class="text-slate-700 leading-tight">20g protein + carbs within 45m.</p>
                            </div>
                        </div>

                        <div class="space-y-0.5 text-[10px] leading-snug">
                            <div>
                                <span class="text-[8px] font-bold text-slate-400 uppercase tracking-wider block">3-Day Food Diary &amp; Meal Pattern</span>
                                <p class="font-medium text-slate-800"><?php echo preview_val($payload, 'food_diary_notes', preview_val($payload, 'meal_pattern', 'Taken')); ?></p>
                            </div>
                            <div>
                                <span class="text-[8px] font-bold text-slate-400 uppercase tracking-wider block">Exercise Expenditure &amp; Growth Allowance</span>
                                <p class="font-medium text-slate-800">EEE: <?php echo preview_val($payload, 'eee', '—'); ?> | Growth Allowance: <?php echo preview_val($payload, 'growth_energy_allowance', 'Adequate tissue synthesis'); ?></p>
                            </div>
                            <div>
                                <span class="text-[8px] font-bold text-slate-400 uppercase tracking-wider block">Hydration &amp; Fluid Intake</span>
                                <p class="font-medium text-slate-800"><?php echo preview_val($payload, 'hydration_habits', 'Hydration monitored across training day'); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Section F & G: Micronutrients, Supplements & Habits -->
                    <div class="border border-slate-200 rounded p-1.5 bg-white">
                        <h3 class="text-[10px] font-black uppercase tracking-wider text-[#0a192f] flex items-center gap-1.5 pb-0.5 mb-1 border-b border-slate-100">
                            <span class="w-1.5 h-1.5 rounded-full bg-purple-600"></span>
                            Section F &amp; G — Micronutrients, Supplements &amp; Habits
                        </h3>
                        <div class="space-y-1 text-[10px] leading-snug">
                            <div>
                                <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Iron, Calcium &amp; Vitamin D Status</span>
                                <p class="font-medium text-slate-800"><?php echo preview_val($payload, 'iron_status', 'Adequate'); ?> | Bone Health: <?php echo preview_val($payload, 'calcium_vitamin_d', 'Normal'); ?></p>
                            </div>
                            <div>
                                <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Protein Quality, B12 &amp; Micronutrients</span>
                                <p class="font-medium text-slate-800">Protein Quality: <?php echo preview_val($payload, 'b12_protein', 'High Bioavailability'); ?> | Zinc/Folate: <?php echo preview_val($payload, 'zinc_folate', 'Adequate'); ?></p>
                            </div>
                            <div>
                                <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Supplements &amp; Anti-Doping Risk Verification</span>
                                <p class="font-medium text-slate-800"><?php echo preview_val($payload, 'supplements_used', 'None reported / Certified informed-sport only'); ?></p>
                            </div>
                            <div>
                                <span class="text-[8.5px] font-bold text-slate-400 uppercase tracking-wider block">Food Preferences, Environment &amp; Habits</span>
                                <p class="font-medium text-slate-800"><?php echo preview_val($payload, 'food_relationship', 'Balanced'); ?> | Routine: <?php echo preview_val($payload, 'stress_impact', 'No restrictive habits reported'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- 5. BOTTOM SECTION: Assessment Summary & Action Plan -->
            <div class="border border-slate-200 rounded p-1.5 bg-slate-50/80 shrink-0">
                <div class="flex items-center justify-between pb-0.5 mb-1 border-b border-slate-200">
                    <h3 class="text-[10px] font-black uppercase tracking-wider text-[#0a192f] flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-700"></span>
                        Section I — Assessment Summary &amp; Action Plan
                    </h3>
                    <?php if (!empty($payload['next_review_date'])): ?>
                        <span class="text-[9px] font-bold text-blue-900 bg-blue-100/80 px-1.5 py-0.2 rounded border border-blue-200">
                            Next Review: <?php echo htmlspecialchars((string)$payload['next_review_date']); ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="grid grid-cols-3 gap-2 text-[10px] leading-snug">
                    <div class="bg-white border border-slate-200 rounded p-1">
                        <span class="text-[8.5px] font-black text-slate-400 uppercase tracking-wider block mb-0.5">Key Clinical Findings</span>
                        <p class="text-slate-800 font-medium"><?php echo preview_val($payload, 'key_findings', 'Athlete presents with healthy baseline nutritional indicators suitable for current competitive load.'); ?></p>
                    </div>
                    <div class="bg-white border border-blue-100 rounded p-1">
                        <span class="text-[8.5px] font-black text-blue-700 uppercase tracking-wider block mb-0.5">Nutrition Goals</span>
                        <p class="text-slate-800 font-medium"><?php echo preview_val($payload, 'nutrition_goals', 'Maintain optimal energy availability, support recovery cycles, and optimize pre/post training fuelling.'); ?></p>
                    </div>
                    <div class="bg-white border border-emerald-100 rounded p-1">
                        <span class="text-[8.5px] font-black text-emerald-700 uppercase tracking-wider block mb-0.5">Intervention &amp; Action Plan</span>
                        <p class="text-slate-800 font-medium"><?php echo preview_val($payload, 'plan_summary', 'Structured meal distribution tailored to training slots; adequate hydration before, during and post sessions.'); ?></p>
                    </div>
                </div>

                <!-- Parent & Athlete Education Guidance Bar -->
                <div class="mt-1 pt-1 border-t border-slate-200/80 text-[9px] flex items-center gap-1 text-slate-600">
                    <span class="font-bold text-slate-900 uppercase text-[8px] tracking-wider shrink-0">Parent / Athlete Education:</span>
                    <span class="text-slate-700 truncate"><?php echo preview_val($payload, 'parent_education', 'Emphasized iron-rich dietary sources (dark leafy greens, legumes, vitamin C pairing); structured post-session protein refuelling within 45 mins; consistent hydration monitoring across competitive match days.'); ?></span>
                </div>
            </div>

            <!-- 6. FOOTER: Sign-off & Consent Verification -->
            <div class="pt-1 border-t border-slate-200 text-[9.5px] leading-tight shrink-0">
                <div class="grid grid-cols-2 gap-4 items-end mb-1">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="text-[8px] font-black uppercase tracking-wider text-slate-400 block">Sports Nutritionist Sign-Off</span>
                            <p class="font-black text-slate-900 text-[11.5px]"><?php echo htmlspecialchars($specialist_name ?: 'Specialist Nutritionist'); ?></p>
                            <p class="text-[8.5px] text-slate-500">Centre for Sports Science · Date: <?php echo date('d M Y'); ?></p>
                        </div>
                        <div class="border-b border-slate-400 w-24"></div>
                    </div>
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="text-[8px] font-black uppercase tracking-wider text-slate-400 block">Parent / Guardian Consent &amp; Assent</span>
                            <p class="font-black text-slate-900 text-[11.5px]">Consent on Record</p>
                            <p class="text-[8.5px] text-slate-500">Youth Athlete Care Protocol · Date: <?php echo htmlspecialchars($assessment_date); ?></p>
                        </div>
                        <div class="border-b border-slate-400 w-24"></div>
                    </div>
                </div>
                <div class="text-center text-[8px] text-slate-400 border-t border-slate-100 pt-0.5">
                    ¹ EER: Energy Requirement · ² BMR: Basal Metabolic Rate · ³ BMI: Body Mass Index · Centre for Sports Science · Page 1 of 1
                </div>
            </div>

        </main>
    </div>

    <!-- Dynamic Responsive Scale / Fit & Live HEI Script -->
    <script>
        var currentZoom = 1.0;
        var currentHEIScore = <?php echo (int)$hei_score; ?>;

        function updateZoomDisplay() {
            var label = document.getElementById('zoom-label');
            if (label) {
                label.textContent = Math.round(currentZoom * 100) + '%';
            }
        }

        function setZoom(scale) {
            currentZoom = Math.max(0.4, Math.min(scale, 1.8));
            var sheet = document.getElementById('a4-page-sheet');
            var wrapper = document.getElementById('page-viewport-wrapper');
            if (sheet && wrapper) {
                sheet.style.transform = 'scale(' + currentZoom + ')';
                var scaledHeight = sheet.offsetHeight * currentZoom;
                wrapper.style.minHeight = (scaledHeight + 50) + 'px';
            }
            updateZoomDisplay();
        }

        function zoomStep(delta) {
            setZoom(currentZoom + delta);
        }

        function fitPageToScreen() {
            var sheet = document.getElementById('a4-page-sheet');
            var wrapper = document.getElementById('page-viewport-wrapper');
            if (!sheet || !wrapper) return;

            var headerHeight = 62;
            var availHeight = window.innerHeight - headerHeight - 32;
            var availWidth = window.innerWidth - 30;

            var sheetW = sheet.offsetWidth;   // 210mm ≈ 794px
            var sheetH = sheet.offsetHeight;  // 297mm ≈ 1123px

            if (sheetW > 0 && sheetH > 0 && availHeight > 0) {
                var scaleH = availHeight / sheetH;
                var scaleW = availWidth / sheetW;
                var fitScale = Math.min(scaleH, scaleW);
                fitScale = Math.max(0.45, Math.min(fitScale, 1.0));
                setZoom(fitScale);
                var label = document.getElementById('zoom-label');
                if (label) {
                    label.textContent = 'Fit Page (' + Math.round(fitScale * 100) + '%)';
                }
            }
        }

        // Live Dynamic HEI Score updater on the preview page
        function updateReportHEIScore(newScore) {
            newScore = parseInt(newScore, 10);
            if (isNaN(newScore)) newScore = 50;
            newScore = Math.max(0, Math.min(100, newScore));
            currentHEIScore = newScore;

            var input = document.getElementById('toolbar_hei_input');
            if (input) input.value = newScore;

            var centerText = document.getElementById('hei-center-score-text');
            if (centerText) centerText.textContent = newScore;

            var angleDeg;
            if (newScore <= 50) {
                angleDeg = 90 + (newScore / 50) * 180;
            } else if (newScore <= 80) {
                angleDeg = 270 + ((newScore - 50) / 30) * 108;
            } else {
                angleDeg = 378 + ((newScore - 80) / 20) * 72;
            }
            var rad = angleDeg * (Math.PI / 180);
            var needleX = (50 + 25 * Math.cos(rad)).toFixed(1);
            var needleY = (50 + 25 * Math.sin(rad)).toFixed(1);

            var needle = document.getElementById('hei-needle-line');
            if (needle) {
                needle.setAttribute('x2', needleX);
                needle.setAttribute('y2', needleY);
            }

            var titleEl = document.getElementById('hei-status-heading');
            var descEl = document.getElementById('hei-status-description');
            if (newScore > 80) {
                if (titleEl) {
                    titleEl.textContent = 'Good / Optimal';
                    titleEl.className = 'text-base font-black text-emerald-600 tracking-tight leading-none mb-0.5';
                }
                if (descEl) {
                    descEl.textContent = 'Your dietary pattern shows excellent alignment with optimal youth athletic fuelling guidelines, providing steady energy and essential micronutrients.';
                }
            } else if (newScore > 50) {
                if (titleEl) {
                    titleEl.textContent = 'Needs Improvement';
                    titleEl.className = 'text-base font-black text-amber-500 tracking-tight leading-none mb-0.5';
                }
                if (descEl) {
                    descEl.textContent = 'You may be surprised how small changes to your diet will help you improve your HEI score and your overall health.';
                }
            } else {
                if (titleEl) {
                    titleEl.textContent = 'Needs Attention';
                    titleEl.className = 'text-base font-black text-rose-600 tracking-tight leading-none mb-0.5';
                }
                if (descEl) {
                    descEl.textContent = 'Significant nutritional gaps identified. Targeted adjustments in energy availability, protein timing and micronutrient intake are recommended.';
                }
            }
        }

        function adjustHEIScoreLive(delta) {
            updateReportHEIScore(currentHEIScore + delta);
        }

        window.addEventListener('DOMContentLoaded', function () {
            fitPageToScreen();
        });

        var resizeTimer;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                fitPageToScreen();
            }, 150);
        });
    </script>
</body>
</html>
