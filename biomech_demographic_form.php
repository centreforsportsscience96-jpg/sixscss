<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
require_once __DIR__ . '/includes/biomech_module.php';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);

$is_logged_in_specialist = isset($_SESSION['is_logged_in']) && rbac_user_is_specialist_equivalent();
$user_id = (int)($_SESSION['user_id'] ?? 0);
$request_id = (int)($_GET['request_id'] ?? $_POST['request_id'] ?? 0);
$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));

$mode = 'invalid';
$readonly = false;
$notice = '';
$error = '';
$request_row = null;
$ath = null;
$saved_values = [];

function demographic_form_fields(): array
{
    return [
        'Demographics' => [
            ['name', 'Name', 'text'],
            ['age', 'Age', 'number'],
            ['dob', 'Date of Birth (DOB)', 'date'],
            ['gender', 'Gender', 'select', ['Male', 'Female', 'Other', 'Prefer not to say']],
            ['sport', 'Sport', 'text'],
            ['event', 'Event', 'text'],
            ['dominant_hand', 'Dominant Hand', 'select', ['Right', 'Left', 'Ambidextrous']],
            ['dominant_leg', 'Dominant Leg', 'select', ['Right', 'Left', 'Both']],
            ['date_of_assessment', 'Date of Assessment', 'date'],
        ],
        'Anthropometry' => [
            ['height', 'Height (cm)', 'number'],
            ['weight', 'Weight (kg)', 'number'],
            ['bmi', 'BMI (kg/m²)', 'number'],
            ['body_fat_percentage', 'Body Fat %', 'number'],
            ['body_water_percentage', 'Body Water %', 'number'],
            ['bone_mass', 'Bone Mass (kg)', 'number'],
        ],
        'Sport History' => [
            ['events', 'Events', 'text'],
            ['duration_playing_sport_years', 'Duration of Playing Sport (in years)', 'number'],
            ['personal_best_time', 'Personal Best Time (mm:ss format)', 'text'],
            ['weight_at_personal_best', 'Weight at Personal Best', 'number'],
            ['personal_goals', 'Personal Goals', 'textarea'],
        ],
        'Training History' => [
            ['training_season', 'Training Season', 'select', ['Off-season', 'Pre-season', 'In-season']],
            ['training_frequency_days_per_week', 'Training Frequency (Number of days per week)', 'number'],
            ['training_volume_hours_per_day', 'Training Volume (Hours per day)', 'number'],
            ['training_intensity_rpe', 'Training Intensity (RPE scale)', 'number'],
            ['training_type', 'Training Type', 'text'],
        ],
        'Injury History' => [
            ['injury_details', 'Injury Details', 'textarea'],
            ['injury_type', 'Injury Type', 'text'],
            ['affected_area', 'Affected Area', 'text'],
            ['date_of_injury', 'Date of Injury', 'date'],
            ['recovery_status', 'Recovery Status', 'select', ['Recovered', 'In rehabilitation', 'Ongoing', 'Recurring']],
            ['rehabilitation_details', 'Rehabilitation Details', 'textarea'],
        ],
    ];
}

function demographic_age_from_dob(string $dob): string
{
    if ($dob === '') return '';
    try {
        return (string)(new DateTime($dob))->diff(new DateTime('today'))->y;
    } catch (\Throwable $e) {
        return '';
    }
}

function demographic_save_values(mysqli $conn, array $request_row, array $posted, array $fields): int
{
    $case_id = (int)$request_row['case_id'];
    $athlete_id = (int)$request_row['registration_id'];
    $specialist_id = (int)$request_row['specialist_id'];
    $saved_count = 0;
    $up = $conn->prepare("INSERT INTO biomech_demographic_data (case_id, athlete_id, specialist_id, subcategory, parameter_key, parameter_name, input_type, value, structured_payload) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE athlete_id=VALUES(athlete_id), specialist_id=VALUES(specialist_id), subcategory=VALUES(subcategory), parameter_name=VALUES(parameter_name), input_type=VALUES(input_type), value=VALUES(value), structured_payload=VALUES(structured_payload), updated_at=NOW()");
    if (!$up) {
        return 0;
    }
    foreach ($fields as $subcategory => $items) {
        foreach ($items as $field) {
            [$key, $label, $type] = $field;
            $value = trim((string)($posted[$key] ?? ''));
            $payload = json_encode([
                'case_id' => $case_id,
                'athlete_id' => $athlete_id,
                'specialist_id' => $specialist_id,
                'subcategory' => $subcategory,
                'parameter_key' => $key,
                'parameter_name' => $label,
                'input_type' => $type,
                'value' => $value,
            ], JSON_UNESCAPED_UNICODE);
            $up->bind_param("iiissssss", $case_id, $athlete_id, $specialist_id, $subcategory, $key, $label, $type, $value, $payload);
            if ($up->execute()) {
                $saved_count++;
            }
        }
    }
    $up->close();
    return $saved_count;
}

if ($token !== '') {
    $rq = $conn->prepare("SELECT brar.*, r.full_name, r.email, r.dob, r.gender, r.sport_type FROM biomech_runner_assessments brar INNER JOIN registrations r ON r.id = brar.registration_id WHERE brar.token = ? AND brar.form_type = 'demographic' AND brar.status <> 'Invalidated' LIMIT 1");
    if ($rq) {
        $rq->bind_param('s', $token);
        $rq->execute();
        $request_row = $rq->get_result()->fetch_assoc() ?: null;
        $rq->close();
    }
    if ($request_row) {
        $mode = 'public';
        $ath = $request_row;
        if ((string)($request_row['status'] ?? '') === 'Submitted') {
            $readonly = true;
            $notice = 'Your demographic form has already been submitted.';
        }
    }
}

if ($mode === 'invalid' && $request_id > 0 && $is_logged_in_specialist) {
    $spec = biomech_resolve_specialist($conn, $user_id);
    if ($spec) {
        $staff_id = (int)($spec['staff_id'] ?? 0);
        $rq = $conn->prepare("SELECT brar.*, r.full_name, r.email, r.dob, r.gender, r.sport_type FROM biomech_runner_assessments brar INNER JOIN registrations r ON r.id = brar.registration_id WHERE brar.id = ? AND brar.specialist_id = ? AND brar.form_type = 'demographic' LIMIT 1");
        if ($rq) {
            $rq->bind_param('ii', $request_id, $staff_id);
            $rq->execute();
            $request_row = $rq->get_result()->fetch_assoc() ?: null;
            $rq->close();
        }
        if ($request_row) {
            $mode = 'specialist_view';
            $readonly = true;
            $ath = $request_row;
        }
    }
}

if ($mode === 'invalid') {
    $conn->close();
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$fields = demographic_form_fields();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_demographic_form']) && !$readonly && $request_row) {
    $posted = isset($_POST['demographic']) && is_array($_POST['demographic']) ? $_POST['demographic'] : [];
    $payload_json = json_encode($posted, JSON_UNESCAPED_UNICODE);
    $rid = (int)$request_row['id'];
    $save = $conn->prepare("UPDATE biomech_runner_assessments SET form_payload = ?, status = 'Submitted', submitted_at = NOW() WHERE id = ? AND token = ? AND form_type = 'demographic' AND status = 'Sent' LIMIT 1");
    if ($save) {
        $save->bind_param('sis', $payload_json, $rid, $token);
        $save->execute();
        $saved_rows = $save->affected_rows;
        $save->close();
    }
    if (($saved_rows ?? 0) > 0) {
        $saved_count = demographic_save_values($conn, $request_row, $posted, $fields);
        if ($saved_count > 0) {
            $notice = 'Thank you. Your demographic form has been submitted successfully.';
            $readonly = true;
            $request_row['status'] = 'Submitted';
            $request_row['submitted_at'] = date('Y-m-d H:i:s');
        } else {
            $error = 'Could not save the demographic form. Please try again.';
        }
    } else {
        $error = 'This form link is no longer active. Please use the latest link shared by your biomechanics specialist.';
    }
}

$sv = $conn->prepare("SELECT parameter_key, value FROM biomech_demographic_data WHERE case_id = ? AND athlete_id = ? AND specialist_id = ?");
if ($sv && $request_row) {
    $case_id = (int)$request_row['case_id'];
    $athlete_id = (int)$request_row['registration_id'];
    $specialist_id = (int)$request_row['specialist_id'];
    $sv->bind_param('iii', $case_id, $athlete_id, $specialist_id);
    $sv->execute();
    $rs = $sv->get_result();
    while ($rs && ($row = $rs->fetch_assoc())) {
        $saved_values[(string)$row['parameter_key']] = (string)($row['value'] ?? '');
    }
    $sv->close();
}

$defaults = [
    'name' => (string)($ath['full_name'] ?? ''),
    'dob' => (string)($ath['dob'] ?? ''),
    'age' => demographic_age_from_dob((string)($ath['dob'] ?? '')),
    'gender' => (string)($ath['gender'] ?? ''),
    'sport' => (string)($ath['sport_type'] ?? ''),
    'date_of_assessment' => date('Y-m-d'),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Demographic Form | Biomechanics</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Outfit', sans-serif; }
    .glass-panel { background: rgba(255,255,255,.92); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,.55); }
  </style>
</head>
<body class="bg-gradient-to-br from-slate-50 via-blue-50/30 to-slate-100 text-slate-800 min-h-screen">
<div class="max-w-5xl mx-auto p-4 md:p-8">
  <nav class="mb-6 flex items-center justify-between">
    <a href="<?php echo $mode === 'specialist_view' ? 'biomech_testing.php?registration_id=' . (int)$request_row['registration_id'] : '#'; ?>" class="text-sm font-bold text-slate-500 hover:text-blue-600">Back</a>
    <button type="button" onclick="window.print()" class="text-sm font-bold text-slate-500 hover:text-blue-600">Print</button>
  </nav>

  <?php if ($notice !== ''): ?>
    <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-3 text-sm font-bold text-emerald-800"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></div>
  <?php endif; ?>
  <?php if ($error !== ''): ?>
    <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3 text-sm font-bold text-rose-700"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
  <?php endif; ?>

  <section class="glass-panel rounded-3xl overflow-hidden shadow-xl shadow-blue-900/5">
    <div class="p-6 md:p-8 border-b border-slate-100 bg-gradient-to-r from-blue-50/70 to-transparent">
      <p class="text-[10px] font-black uppercase tracking-widest text-blue-500">Biomechanics Workspace</p>
      <h1 class="mt-1 text-3xl font-black text-[#0a192f]">Demographic Form</h1>
      <p class="mt-2 text-sm text-slate-500">Athlete: <?php echo htmlspecialchars((string)($ath['full_name'] ?? 'Athlete'), ENT_QUOTES, 'UTF-8'); ?></p>
    </div>

    <form method="post" class="p-6 md:p-8 space-y-5">
      <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
      <input type="hidden" name="request_id" value="<?php echo (int)$request_id; ?>">
      <input type="hidden" name="submit_demographic_form" value="1">

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <?php foreach ($fields as $subcategory => $items): ?>
          <details class="rounded-2xl border border-slate-100 bg-white overflow-hidden" open>
            <summary class="cursor-pointer select-none px-5 py-4 bg-slate-50 border-b border-slate-100">
              <span class="text-sm font-black text-[#0a192f]"><?php echo htmlspecialchars($subcategory, ENT_QUOTES, 'UTF-8'); ?></span>
            </summary>
            <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
              <?php foreach ($items as $field):
                  [$key, $label, $type] = $field;
                  $options = $field[3] ?? [];
                  $value = array_key_exists($key, $saved_values) ? $saved_values[$key] : (string)($defaults[$key] ?? '');
                  $common = 'w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none';
                  $disabled = $readonly ? 'disabled' : '';
                  $wrap = $type === 'textarea' ? 'sm:col-span-2 space-y-1.5' : 'space-y-1.5';
              ?>
                <div class="<?php echo $wrap; ?>">
                  <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></label>
                  <?php if ($type === 'select'): ?>
                    <select name="demographic[<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>]" class="<?php echo $common; ?>" <?php echo $disabled; ?>>
                      <option value="">Select</option>
                      <?php foreach ($options as $option): ?>
                        <option value="<?php echo htmlspecialchars((string)$option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ((string)$option === $value) ? 'selected' : ''; ?>><?php echo htmlspecialchars((string)$option, ENT_QUOTES, 'UTF-8'); ?></option>
                      <?php endforeach; ?>
                    </select>
                  <?php elseif ($type === 'textarea'): ?>
                    <textarea name="demographic[<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>]" rows="3" class="<?php echo $common; ?> resize-none" <?php echo $disabled; ?>><?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?></textarea>
                  <?php else:
                        $step_attr = $type === 'number' ? 'step="any"' : '';
                  ?>
                    <input type="<?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>" name="demographic[<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>]" value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $key === 'personal_best_time' ? 'placeholder="mm:ss"' : ''; ?> <?php echo $step_attr; ?> class="<?php echo $common; ?>" <?php echo $disabled; ?>>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </details>
        <?php endforeach; ?>
      </div>

      <?php if (!$readonly): ?>
        <div class="flex justify-end pt-4 border-t border-slate-100">
          <button type="submit" class="px-8 py-3 rounded-2xl bg-[#005af5] hover:bg-blue-700 text-white text-sm font-black shadow-sm">Submit Demographic Form</button>
        </div>
      <?php endif; ?>
    </form>
  </section>
</div>
</body>
</html>
<?php $conn->close(); ?>
