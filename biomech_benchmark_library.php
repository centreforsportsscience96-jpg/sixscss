<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';

$has_it_access = function_exists('rbac_session_has_it_console_access') && rbac_session_has_it_console_access();
if (!isset($_SESSION['is_logged_in']) || (!rbac_user_is_specialist_equivalent() && !$has_it_access)) {
    header("Location: login.html");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);

$user_id = (int)($_SESSION['user_id'] ?? 0);
$spec = biomech_resolve_specialist($conn, $user_id);
$dept = strtolower(trim((string)($spec['dept_name'] ?? '')));
if (!$has_it_access && (!$spec || strpos($dept, 'biomech') === false)) {
    $conn->close();
    http_response_code(403);
    echo "Access denied.";
    exit;
}
$benchmark_back_href = $has_it_access ? 'it_main_dashboard.php' : 'specialist_dashboard.php#specialist';

$categories = [
    'Anthropometry' => ['color' => 'bg-violet-100 text-violet-700 border-violet-200'],
    'Posture' => ['color' => 'bg-blue-100 text-blue-700 border-blue-200'],
    'Strength' => ['color' => 'bg-rose-100 text-rose-700 border-rose-200'],
    'Power' => ['color' => 'bg-orange-100 text-orange-700 border-orange-200'],
    'Speed' => ['color' => 'bg-amber-100 text-amber-700 border-amber-200'],
    'Agility' => ['color' => 'bg-pink-100 text-pink-700 border-pink-200'],
    'Endurance' => ['color' => 'bg-indigo-100 text-indigo-700 border-indigo-200'],
    'Biomechanical Analysis' => ['color' => 'bg-cyan-100 text-cyan-700 border-cyan-200'],
    'Cognitive / Psychology' => ['color' => 'bg-fuchsia-100 text-fuchsia-700 border-fuchsia-200'],
];

$msg = '';
$err = '';

function biomech_benchmark_float_or_null(string $key): ?float
{
    return (isset($_POST[$key]) && $_POST[$key] !== '') ? (float)$_POST[$key] : null;
}

function biomech_benchmark_fmt_num($value): string
{
    if ($value === null || $value === '') {
        return '';
    }
    return rtrim(rtrim(number_format((float)$value, 3, '.', ''), '0'), '.');
}

function biomech_benchmark_range(array $bm, string $grade): string
{
    $label_key = $grade . '_label';
    if (isset($bm[$label_key]) && trim((string)$bm[$label_key]) !== '') {
        return trim((string)$bm[$label_key]);
    }

    $min = $bm[$grade . '_min'] ?? null;
    $max = $bm[$grade . '_max'] ?? null;
    $dir = (string)($bm['direction'] ?? 'higher_better');

    if ($dir === 'higher_better') {
        if ($min !== null && $min !== '') {
            return '>= ' . biomech_benchmark_fmt_num($min);
        }
    } elseif ($dir === 'lower_better') {
        if ($max !== null && $max !== '') {
            return '<= ' . biomech_benchmark_fmt_num($max);
        }
    } elseif ($min !== null && $min !== '' && $max !== null && $max !== '') {
        return biomech_benchmark_fmt_num($min) . ' - ' . biomech_benchmark_fmt_num($max);
    }

    return '-';
}

function biomech_benchmark_age_label(array $row): string
{
    if ($row['min_age'] !== null && $row['min_age'] !== '' && $row['max_age'] !== null && $row['max_age'] !== '') {
        return ((int)$row['min_age'] === (int)$row['max_age']) ? 'Age ' . (int)$row['min_age'] : 'Age ' . (int)$row['min_age'] . '-' . (int)$row['max_age'];
    }
    if ($row['min_age'] !== null && $row['min_age'] !== '') {
        return 'Age ' . (int)$row['min_age'] . '+';
    }
    if ($row['max_age'] !== null && $row['max_age'] !== '') {
        return 'Up to ' . (int)$row['max_age'];
    }
    return 'All ages';
}

function biomech_benchmark_parse_bounds(string $label, string $direction): array
{
    $dash_chars = [chr(226) . chr(128) . chr(147), chr(226) . chr(128) . chr(148)];
    $lte_char = chr(226) . chr(137) . chr(164);
    $clean = trim(str_replace($dash_chars, '-', $label));
    if ($clean === '') {
        return [null, null];
    }
    if (preg_match('/^([+-]?\d+(?:\.\d+)?)\s*-\s*([+-]?\d+(?:\.\d+)?)$/', $clean, $match)) {
        $a = floatval($match[1]);
        $b = floatval($match[2]);
        return [min($a, $b), max($a, $b)];
    }
    preg_match_all('/-?\d+(?:\.\d+)?/', $clean, $matches);
    $nums = array_map('floatval', $matches[0] ?? []);
    if (count($nums) >= 2) {
        return [min($nums[0], $nums[1]), max($nums[0], $nums[1])];
    }
    if (count($nums) === 1) {
        if (strpos($clean, '<') !== false || strpos($clean, $lte_char) !== false || $direction === 'lower_better') {
            return [null, $nums[0]];
        }
        return [$nums[0], null];
    }
    return [null, null];
}

function biomech_benchmark_seed_rows(): array
{
    return [
        ['Anthropometry','Height','cm','higher_better','Indian Academy of Paediatrics',[['10','>= 144','139-143','133-138','< 133'],['11','>= 149','144-148','138-143','< 138'],['12','>= 154','149-153','143-148','< 143'],['13','>= 159','154-158','147-153','< 147'],['14','>= 163','157-162','150-156','< 150'],['15','>= 165','159-164','152-158','< 152']]],
        ['Anthropometry','Weight','kg','higher_better','Indian Academy of Paediatrics',[['10','>= 38','33-37','28-32','< 28'],['11','>= 43','38-42','32-37','< 32'],['12','>= 50','44-49','36-43','< 36'],['13','>= 56','50-55','41-49','< 41'],['14','>= 62','55-61','45-54','< 45'],['15','>= 67','59-66','50-58','< 50']]],
        ['Anthropometry','BMI','kg/m2','within_range','Indian Academy of Paediatrics',[['All','18.5 - 22.9','23.0 - 24.9','17.0 - 18.4','< 17.0 or >= 25.0']]],
        ['Anthropometry','Body Fat %','%','within_range','Indian Pediatrics',[['All','15 - 20','20.1 - 24','24.1 - 28','< 15 or > 28']]],
        ['Anthropometry','Body Water %','%','higher_better','Journal of Nutrition',[['All','>= 62','58 - 61.9','54 - 57.9','< 54']]],
        ['Anthropometry','Bone Mass','kg','higher_better','Indian Pediatrics',[['All','>= 2.1','1.8 - 2.0','1.5 - 1.7','< 1.5']]],
        ['Posture','AV Head Position','deg','lower_better','Kinetisense Database',[['All','0 - 3','3 - 5','5 - 7','> 7']]],
        ['Posture','AV Shoulder Asymmetry','deg','lower_better','Kinetisense Database',[['All','0 - 2','2 - 4','4 - 6','> 6']]],
        ['Posture','AV Knee Alignment','deg','within_range','Kinetisense Database',[['All','5','6 - 10','11 - 15','> 15']]],
        ['Power','Broad Jump','m','higher_better','Khelo India Protocol',[['All','>= 1.83','1.52 - 1.82','1.22 - 1.51','< 1.22']]],
        ['Power','Seated Med Ball Throw','m','higher_better','The Sport Journal',[['All','>= 5.2','4.3 - 5.19','3.4 - 4.29','< 3.4']]],
        ['Biomechanical Analysis','Vertical Jump Height','cm','higher_better','KINVENT Database',[['All','>= 30','25 - 29','20 - 24','< 20']]],
        ['Biomechanical Analysis','Reactive Strength Index (RSI)','score','higher_better','KINVENT Database',[['All','>= 2.2','1.8 - 2.19','1.4 - 1.79','< 1.4']]],
        ['Biomechanical Analysis','Ground Contact Time','ms','lower_better','KINVENT Database',[['All','<= 250','251 - 300','301 - 400','> 400']]],
        ['Strength','Push Ups','count','higher_better','Khelo India Protocol',[['All','>= 25','20 - 24','15 - 19','< 15']]],
        ['Strength','Plank','min','higher_better','Khelo India Protocol',[['All','>= 2:00','1:00 - 1:59','0:45 - 0:59','< 0:30']]],
        ['Strength','Hand Grip','kg','higher_better','Journal of Physical Education and Sport',[['All','>= 35','25 - 34','18 - 24','< 18']]],
        ['Speed','30m Sprint','s','lower_better','Frontiers in Physiology',[['All','<= 4.6','4.7 - 5.0','5.1 - 5.4','>= 5.5']]],
        ['Agility','T-Test Agility','s','lower_better','Frontiers in Physiology',[['All','<= 11.2','11.3 - 12.0','12.1 - 13.0','>= 13.1']]],
        ['Endurance','VO2 Max','ml/kg/min','higher_better','Journal of Science and Medicine in Sport',[['All','>= 50','45 - 49.9','40 - 44.9','< 40']]],
        ['Cognitive / Psychology','Reaction Time (Senaptec)','score','higher_better','Senaptec',[['All','>= 81','61 - 80','41 - 60','<= 40']]],
        ['Cognitive / Psychology','Neural Activity','%','higher_better','Psychology Unit',[['All','>= 81','61 - 80','41 - 60','<= 40']]],
    ];
}

function biomech_benchmark_seed_if_empty(mysqli $conn): void
{
    $result = $conn->query("SELECT COUNT(*) AS cnt FROM biomech_benchmarks");
    $row = $result ? $result->fetch_assoc() : null;
    if ((int)($row['cnt'] ?? 0) > 0) {
        return;
    }

    $stmt = $conn->prepare("INSERT INTO biomech_benchmarks (test_name, category, min_age, max_age, gender, direction, excellent_min, excellent_max, excellent_label, good_min, good_max, good_label, average_min, average_max, average_label, poor_label, unit, reference_source) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    if (!$stmt) {
        return;
    }

    foreach (biomech_benchmark_seed_rows() as $benchmark) {
        [$category, $name, $unit, $direction, $reference, $ranges] = $benchmark;
        foreach ($ranges as $range) {
            [$age, $excellent, $good, $average, $poor] = $range;
            $min_age = is_numeric($age) ? (int)$age : null;
            $max_age = is_numeric($age) ? (int)$age : null;
            [$exc_min, $exc_max] = biomech_benchmark_parse_bounds($excellent, $direction);
            [$good_min, $good_max] = biomech_benchmark_parse_bounds($good, $direction);
            [$avg_min, $avg_max] = biomech_benchmark_parse_bounds($average, $direction);
            $gender = 'All';
            $stmt->bind_param('ssiissddsddsddssss', $name, $category, $min_age, $max_age, $gender, $direction, $exc_min, $exc_max, $excellent, $good_min, $good_max, $good, $avg_min, $avg_max, $average, $poor, $unit, $reference);
            $stmt->execute();
        }
    }
    $stmt->close();
}

biomech_benchmark_seed_if_empty($conn);

$conn->query("UPDATE biomech_benchmarks SET category='Speed' WHERE category='Field Tests' AND test_name IN ('30m Sprint')");
$conn->query("UPDATE biomech_benchmarks SET category='Agility' WHERE category='Field Tests' AND test_name IN ('T-Test Agility')");
$conn->query("UPDATE biomech_benchmarks SET category='Endurance' WHERE category='Field Tests' AND test_name IN ('VO2 Max')");
$conn->query("UPDATE biomech_benchmarks SET category='Cognitive / Psychology' WHERE category IN ('Cognitive','Psychology')");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_benchmark'])) {
    $del_id = (int)($_POST['benchmark_id'] ?? 0);
    if ($del_id > 0) {
        $stmt = $conn->prepare("DELETE FROM biomech_benchmarks WHERE id=?");
        $stmt->bind_param('i', $del_id);
        $stmt->execute() ? $msg = 'Benchmark deleted.' : $err = 'Could not delete benchmark.';
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_benchmark_group'])) {
    $test_name = trim((string)($_POST['test_name'] ?? ''));
    $category = trim((string)($_POST['category'] ?? ''));
    $unit = trim((string)($_POST['unit'] ?? ''));
    $direction = trim((string)($_POST['direction'] ?? ''));
    $reference = trim((string)($_POST['reference_source'] ?? ''));
    if ($test_name !== '' && $category !== '') {
        $stmt = $conn->prepare("DELETE FROM biomech_benchmarks WHERE test_name=? AND category=? AND COALESCE(unit,'')=? AND direction=? AND COALESCE(reference_source,'')=?");
        $stmt->bind_param('sssss', $test_name, $category, $unit, $direction, $reference);
        $stmt->execute() ? $msg = 'Benchmark deleted.' : $err = 'Could not delete benchmark.';
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_active'])) {
    $tid = (int)($_POST['benchmark_id'] ?? 0);
    if ($tid > 0) {
        $stmt = $conn->prepare("UPDATE biomech_benchmarks SET is_active = 1 - is_active WHERE id=?");
        $stmt->bind_param('i', $tid);
        $stmt->execute() ? $msg = 'Benchmark status updated.' : $err = 'Could not update status.';
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_active_group'])) {
    $test_name = trim((string)($_POST['test_name'] ?? ''));
    $category = trim((string)($_POST['category'] ?? ''));
    $unit = trim((string)($_POST['unit'] ?? ''));
    $direction = trim((string)($_POST['direction'] ?? ''));
    $reference = trim((string)($_POST['reference_source'] ?? ''));
    $new_status = (int)($_POST['new_status'] ?? 1);
    if ($test_name !== '' && $category !== '') {
        $stmt = $conn->prepare("UPDATE biomech_benchmarks SET is_active=? WHERE test_name=? AND category=? AND COALESCE(unit,'')=? AND direction=? AND COALESCE(reference_source,'')=?");
        $stmt->bind_param('isssss', $new_status, $test_name, $category, $unit, $direction, $reference);
        $stmt->execute() ? $msg = 'Benchmark status updated.' : $err = 'Could not update status.';
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_benchmark_group'])) {
    $test_name = trim((string)($_POST['group_test_name'] ?? ''));
    $category = trim((string)($_POST['group_category'] ?? ''));
    $unit = trim((string)($_POST['group_unit'] ?? ''));
    $direction = trim((string)($_POST['group_direction'] ?? 'higher_better'));
    $reference = trim((string)($_POST['group_reference_source'] ?? ''));
    $gender = trim((string)($_POST['group_gender'] ?? 'All'));
    $original_test_name = trim((string)($_POST['original_test_name'] ?? ''));
    $original_category = trim((string)($_POST['original_category'] ?? ''));
    $original_unit = trim((string)($_POST['original_unit'] ?? ''));
    $original_direction = trim((string)($_POST['original_direction'] ?? ''));
    $original_reference = trim((string)($_POST['original_reference_source'] ?? ''));
    $range_ages = $_POST['range_age'] ?? [];
    $range_excellent = $_POST['range_excellent'] ?? [];
    $range_good = $_POST['range_good'] ?? [];
    $range_average = $_POST['range_average'] ?? [];
    $range_poor = $_POST['range_poor'] ?? [];

    if ($test_name === '' || $category === '') {
        $err = 'Test name and category are required.';
    } elseif (!isset($categories[$category])) {
        $err = 'Please choose a valid benchmark category.';
    } elseif (!in_array($gender, ['All', 'Male', 'Female'], true) || !in_array($direction, ['higher_better', 'lower_better', 'within_range'], true)) {
        $err = 'Please choose valid applicability options.';
    } else {
        if ($original_test_name !== '' && $original_category !== '') {
            $del = $conn->prepare("DELETE FROM biomech_benchmarks WHERE test_name=? AND category=? AND COALESCE(unit,'')=? AND direction=? AND COALESCE(reference_source,'')=?");
            $del->bind_param('sssss', $original_test_name, $original_category, $original_unit, $original_direction, $original_reference);
            $del->execute();
            $del->close();
        }

        $stmt = $conn->prepare("INSERT INTO biomech_benchmarks (test_name, category, sub_category, min_age, max_age, gender, direction, excellent_min, excellent_max, excellent_label, good_min, good_max, good_label, average_min, average_max, average_label, poor_label, interpretation_excellent, interpretation_good, interpretation_average, interpretation_poor, unit, reference_source) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        if (!$stmt) {
            $err = 'Could not prepare benchmark save.';
        } else {
            $saved_count = 0;
            $sub_category = '';
            $int_exc = $int_good = $int_avg = $int_poor = '';
            $row_count = max(1, count($range_ages));
            for ($i = 0; $i < $row_count; $i++) {
                $age_label = trim((string)($range_ages[$i] ?? 'All'));
                $excellent_label = trim((string)($range_excellent[$i] ?? ''));
                $good_label = trim((string)($range_good[$i] ?? ''));
                $average_label = trim((string)($range_average[$i] ?? ''));
                $poor_label = trim((string)($range_poor[$i] ?? ''));
                if ($excellent_label === '' && $good_label === '' && $average_label === '' && $poor_label === '') {
                    continue;
                }

                $age_clean = trim(str_replace(' ', '', $age_label));
                $min_age = null;
                $max_age = null;
                if (is_numeric($age_clean)) {
                    $min_age = (int)$age_clean;
                    $max_age = (int)$age_clean;
                } elseif (preg_match('/^(\d+)-(\d+)$/', $age_clean, $age_match)) {
                    $min_age = (int)$age_match[1];
                    $max_age = (int)$age_match[2];
                } elseif (preg_match('/^(\d+)\+$/', $age_clean, $age_match)) {
                    $min_age = (int)$age_match[1];
                } elseif (preg_match('/^(?:<=|upTo|upto)(\d+)$/i', $age_clean, $age_match)) {
                    $max_age = (int)$age_match[1];
                }
                [$exc_min, $exc_max] = biomech_benchmark_parse_bounds($excellent_label, $direction);
                [$good_min, $good_max] = biomech_benchmark_parse_bounds($good_label, $direction);
                [$avg_min, $avg_max] = biomech_benchmark_parse_bounds($average_label, $direction);
                $stmt->bind_param('sssiissddsddsddssssssss', $test_name, $category, $sub_category, $min_age, $max_age, $gender, $direction, $exc_min, $exc_max, $excellent_label, $good_min, $good_max, $good_label, $avg_min, $avg_max, $average_label, $poor_label, $int_exc, $int_good, $int_avg, $int_poor, $unit, $reference);
                if ($stmt->execute()) {
                    $saved_count++;
                }
            }
            $stmt->close();
            $saved_count > 0 ? $msg = 'Benchmark saved.' : $err = 'Add at least one threshold row.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_benchmark'])) {
    $bid = (int)($_POST['benchmark_id'] ?? 0);
    $test_name = trim((string)($_POST['test_name'] ?? ''));
    $category = trim((string)($_POST['category'] ?? ''));
    $sub_category = trim((string)($_POST['sub_category'] ?? ''));
    $min_age = ($_POST['min_age'] ?? '') !== '' ? (int)$_POST['min_age'] : null;
    $max_age = ($_POST['max_age'] ?? '') !== '' ? (int)$_POST['max_age'] : null;
    $gender = trim((string)($_POST['gender'] ?? 'All'));
    $direction = trim((string)($_POST['direction'] ?? 'higher_better'));
    $unit = trim((string)($_POST['unit'] ?? ''));
    $reference = trim((string)($_POST['reference_source'] ?? ''));
    $int_exc = trim((string)($_POST['interpretation_excellent'] ?? ''));
    $int_good = trim((string)($_POST['interpretation_good'] ?? ''));
    $int_avg = trim((string)($_POST['interpretation_average'] ?? ''));
    $int_poor = trim((string)($_POST['interpretation_poor'] ?? ''));
    $excellent_label = trim((string)($_POST['excellent_label'] ?? ''));
    $good_label = trim((string)($_POST['good_label'] ?? ''));
    $average_label = trim((string)($_POST['average_label'] ?? ''));
    $poor_label = trim((string)($_POST['poor_label'] ?? ''));
    [$exc_min, $exc_max] = $excellent_label !== '' ? biomech_benchmark_parse_bounds($excellent_label, $direction) : [biomech_benchmark_float_or_null('excellent_min'), biomech_benchmark_float_or_null('excellent_max')];
    [$good_min, $good_max] = $good_label !== '' ? biomech_benchmark_parse_bounds($good_label, $direction) : [biomech_benchmark_float_or_null('good_min'), biomech_benchmark_float_or_null('good_max')];
    [$avg_min, $avg_max] = $average_label !== '' ? biomech_benchmark_parse_bounds($average_label, $direction) : [biomech_benchmark_float_or_null('average_min'), biomech_benchmark_float_or_null('average_max')];

    if ($test_name === '' || $category === '') {
        $err = 'Test name and category are required.';
    } elseif (!isset($categories[$category])) {
        $err = 'Please choose a valid benchmark category.';
    } elseif (!in_array($gender, ['All', 'Male', 'Female'], true) || !in_array($direction, ['higher_better', 'lower_better', 'within_range'], true)) {
        $err = 'Please choose valid applicability options.';
    } else {
        if ($bid > 0) {
            $stmt = $conn->prepare("UPDATE biomech_benchmarks SET test_name=?, category=?, sub_category=?, min_age=?, max_age=?, gender=?, direction=?, excellent_min=?, excellent_max=?, excellent_label=?, good_min=?, good_max=?, good_label=?, average_min=?, average_max=?, average_label=?, poor_label=?, interpretation_excellent=?, interpretation_good=?, interpretation_average=?, interpretation_poor=?, unit=?, reference_source=? WHERE id=?");
            $stmt->bind_param('sssiissddsddsddssssssssi', $test_name, $category, $sub_category, $min_age, $max_age, $gender, $direction, $exc_min, $exc_max, $excellent_label, $good_min, $good_max, $good_label, $avg_min, $avg_max, $average_label, $poor_label, $int_exc, $int_good, $int_avg, $int_poor, $unit, $reference, $bid);
        } else {
            $stmt = $conn->prepare("INSERT INTO biomech_benchmarks (test_name, category, sub_category, min_age, max_age, gender, direction, excellent_min, excellent_max, excellent_label, good_min, good_max, good_label, average_min, average_max, average_label, poor_label, interpretation_excellent, interpretation_good, interpretation_average, interpretation_poor, unit, reference_source) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param('sssiissddsddsddssssssss', $test_name, $category, $sub_category, $min_age, $max_age, $gender, $direction, $exc_min, $exc_max, $excellent_label, $good_min, $good_max, $good_label, $avg_min, $avg_max, $average_label, $poor_label, $int_exc, $int_good, $int_avg, $int_poor, $unit, $reference);
        }
        $stmt->execute() ? $msg = ($bid > 0 ? 'Benchmark updated.' : 'Benchmark added.') : $err = $stmt->error;
        $stmt->close();
    }
}

$filter_cat = trim((string)($_GET['cat'] ?? ''));
$filter_q = trim((string)($_GET['q'] ?? ''));
$where = 'WHERE 1=1';
$params = [];
$types = '';
if ($filter_cat !== '') {
    $where .= ' AND category=?';
    $types .= 's';
    $params[] = $filter_cat;
}
if ($filter_q !== '') {
    $where .= ' AND test_name LIKE ?';
    $types .= 's';
    $params[] = '%' . $filter_q . '%';
}

$stmt = $conn->prepare("SELECT * FROM biomech_benchmarks $where ORDER BY category, test_name, COALESCE(min_age,0)");
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();
$benchmarks = [];
while ($row = $res->fetch_assoc()) {
    $benchmarks[] = $row;
}
$stmt->close();

$counts = [];
$count_res = $conn->query("SELECT category, COUNT(*) AS cnt FROM biomech_benchmarks GROUP BY category");
while ($count_res && $row = $count_res->fetch_assoc()) {
    $counts[(string)$row['category']] = (int)$row['cnt'];
}

$benchmark_cards = [];
foreach ($benchmarks as $bm) {
    $key = implode('|', [
        (string)$bm['category'],
        (string)$bm['test_name'],
        (string)$bm['unit'],
        (string)$bm['direction'],
        (string)$bm['reference_source'],
    ]);
    if (!isset($benchmark_cards[$key])) {
        $benchmark_cards[$key] = [
            'category' => (string)$bm['category'],
            'test_name' => (string)$bm['test_name'],
            'unit' => (string)$bm['unit'],
            'direction' => (string)$bm['direction'],
            'reference_source' => (string)$bm['reference_source'],
            'is_active' => (int)$bm['is_active'],
            'rows' => [],
        ];
    }
    $benchmark_cards[$key]['rows'][] = $bm;
    if ((int)$bm['is_active'] === 1) {
        $benchmark_cards[$key]['is_active'] = 1;
    }
}
$benchmark_cards = array_values($benchmark_cards);
$cards_by_category = [];
foreach (array_keys($categories) as $category_name) {
    $cards_by_category[$category_name] = [];
}
foreach ($benchmark_cards as $card) {
    if (!isset($cards_by_category[$card['category']])) {
        $cards_by_category[$card['category']] = [];
    }
    $cards_by_category[$card['category']][] = $card;
}

$age_values = [];
foreach ($benchmark_cards as $card) {
    foreach ($card['rows'] as $row) {
        $min = ($row['min_age'] !== null && $row['min_age'] !== '') ? (int)$row['min_age'] : null;
        $max = ($row['max_age'] !== null && $row['max_age'] !== '') ? (int)$row['max_age'] : null;
        if ($min !== null && $max !== null) {
            for ($age = $min; $age <= $max; $age++) {
                $age_values[$age] = true;
            }
        } elseif ($min !== null) {
            $age_values[$min] = true;
        } elseif ($max !== null) {
            $age_values[$max] = true;
        }
    }
}
$age_values = array_keys($age_values);
sort($age_values, SORT_NUMERIC);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Biomechanics Benchmark Library</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Outfit', sans-serif; }
    .glass-panel { background: rgba(255,255,255,.9); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,.55); }
    .field { width: 100%; border-radius: 1rem; border: 1px solid #e2e8f0; background: rgba(248,250,252,.85); padding: .75rem .9rem; font-size: .875rem; outline: none; transition: .15s ease; }
    .field:focus { border-color: #005af5; background: white; box-shadow: 0 0 0 4px rgba(0,90,245,.1); }
    .label { margin-left: .25rem; margin-bottom: .35rem; display: block; font-size: .65rem; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; color: #94a3b8; }
  </style>
</head>
<body class="bg-gradient-to-br from-slate-50 via-blue-50/30 to-slate-100 text-slate-800 min-h-screen">
<div class="max-w-7xl mx-auto p-4 md:p-8">
  <header class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">
    <div>
      <h1 class="text-3xl font-black text-[#0a192f] tracking-tight">Benchmark Library</h1>
      <p class="text-slate-500 font-medium mt-1 flex items-center gap-2">
        <span class="w-2 h-2 rounded-full bg-blue-500"></span>
        Biomechanics grading thresholds and interpretation rules
      </p>
      <div class="flex flex-wrap items-center gap-3 mt-4">
        <button type="button" id="libraryTab" onclick="setBenchmarkView('library')" class="px-3 py-1.5 rounded-full bg-blue-100 text-blue-700 text-sm font-black transition">
          Manage Definitions
        </button>
        <button type="button" id="simulatorTab" onclick="setBenchmarkView('simulator')" class="px-3 py-1.5 rounded-full text-slate-400 hover:text-slate-600 text-sm font-black transition">
          Test Simulator
        </button>
      </div>
    </div>
    <div class="flex flex-wrap items-center gap-3">
      <a href="<?php echo htmlspecialchars($benchmark_back_href, ENT_QUOTES, 'UTF-8'); ?>" class="px-5 py-2.5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-md transition text-slate-600 font-bold">Back to Dashboard</a>
      <button type="button" id="addBenchmarkBtn" onclick="openBenchmarkModal()" class="px-5 py-2.5 rounded-2xl bg-[#005af5] text-white shadow-sm hover:bg-blue-700 transition font-black">Add Benchmark</button>
    </div>
  </header>

  <?php if ($msg !== ''): ?>
    <div class="mb-5 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold"><?php echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'); ?></div>
  <?php endif; ?>
  <?php if ($err !== ''): ?>
    <div class="mb-5 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 font-bold"><?php echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></div>
  <?php endif; ?>

  <div id="libraryView">
  <section class="glass-panel rounded-3xl p-4 md:p-5 mb-6 shadow-sm">
    <form method="get" class="grid grid-cols-1 md:grid-cols-[1fr_220px_180px_auto] gap-3">
      <input class="field" type="text" name="q" value="<?php echo htmlspecialchars($filter_q, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Search test names">
      <select class="field" name="cat">
        <option value="">All categories</option>
        <?php foreach (array_keys($categories) as $category_name): ?>
          <option value="<?php echo htmlspecialchars($category_name, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filter_cat === $category_name ? 'selected' : ''; ?>>
            <?php echo htmlspecialchars($category_name, ENT_QUOTES, 'UTF-8'); ?> (<?php echo $counts[$category_name] ?? 0; ?>)
          </option>
        <?php endforeach; ?>
      </select>
      <select class="field" id="globalAgeFilter">
        <option value="">All ages</option>
        <?php foreach ($age_values as $age_value): ?>
          <option value="<?php echo (int)$age_value; ?>">Age <?php echo (int)$age_value; ?></option>
        <?php endforeach; ?>
      </select>
      <button class="px-5 py-2.5 rounded-2xl bg-slate-900 text-white font-black hover:bg-slate-700 transition" type="submit">Filter</button>
    </form>
  </section>

  <?php if (empty($benchmark_cards)): ?>
    <section class="glass-panel rounded-3xl p-12 text-center shadow-sm">
      <p class="text-slate-500 font-bold">No benchmarks found.</p>
    </section>
  <?php else: ?>
    <div class="space-y-8">
      <?php foreach ($cards_by_category as $category_heading => $category_cards):
          if (empty($category_cards)) {
              continue;
          }
          $section_class = $categories[$category_heading]['color'] ?? 'bg-slate-100 text-slate-700 border-slate-200';
      ?>
        <section class="benchmark-category-section" data-category-section="<?php echo htmlspecialchars($category_heading, ENT_QUOTES, 'UTF-8'); ?>">
          <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
              <div class="inline-flex px-3 py-1 rounded-lg border text-[10px] font-black uppercase tracking-widest <?php echo $section_class; ?>">
                <?php echo htmlspecialchars($category_heading, ENT_QUOTES, 'UTF-8'); ?>
              </div>
              <h2 class="mt-2 text-xl font-black text-[#0a192f]"><?php echo htmlspecialchars($category_heading, ENT_QUOTES, 'UTF-8'); ?> Tests</h2>
            </div>
            <p class="text-xs font-black uppercase tracking-widest text-slate-400"><?php echo count($category_cards); ?> test<?php echo count($category_cards) === 1 ? '' : 's'; ?></p>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
      <?php foreach ($category_cards as $card):
          $cat_class = $categories[$card['category']]['color'] ?? 'bg-slate-100 text-slate-700 border-slate-200';
          $rows = $card['rows'];
          $first_row = $rows[0];
          $payload = htmlspecialchars(json_encode($card, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
          $direction_label = $card['direction'] === 'higher_better' ? 'Higher is better' : ($card['direction'] === 'lower_better' ? 'Lower is better' : 'Range');
          $direction_icon = $card['direction'] === 'higher_better' ? 'HIGH' : ($card['direction'] === 'lower_better' ? 'LOW' : 'RANGE');
          $direction_color = $card['direction'] === 'higher_better' ? 'text-emerald-600' : ($card['direction'] === 'lower_better' ? 'text-blue-600' : 'text-purple-600');
          $is_age_specific = count($rows) > 1 || (($first_row['min_age'] ?? null) !== null && ($first_row['min_age'] ?? '') !== '');
      ?>
        <article class="benchmark-card glass-panel rounded-3xl border border-slate-200/70 shadow-sm overflow-hidden flex flex-col hover:border-blue-200 hover:shadow-md transition <?php echo $card['is_active'] ? '' : 'opacity-60'; ?>">
          <div class="p-5 flex-1">
            <div class="flex items-start justify-between gap-3 mb-4">
              <div class="flex flex-wrap gap-2">
                <span class="inline-flex px-2.5 py-1 rounded-lg border text-[10px] font-black uppercase tracking-widest <?php echo $cat_class; ?>">
                  <?php echo htmlspecialchars($card['category'], ENT_QUOTES, 'UTF-8'); ?>
                </span>
                <?php if ($is_age_specific): ?>
                  <span class="inline-flex px-2.5 py-1 rounded-lg bg-purple-50 text-purple-700 border border-purple-100 text-[10px] font-black uppercase tracking-widest">
                    Age-Specific
                  </span>
                <?php endif; ?>
              </div>
              <div class="flex items-center gap-1">
                <button type="button" data-card="<?php echo $payload; ?>" onclick="openBenchmarkModal(this)" class="px-2 h-8 rounded-lg text-slate-400 hover:text-blue-600 hover:bg-blue-50 transition text-xs font-black" title="Edit">Edit</button>
                <form method="post" onsubmit="return confirm('Delete this benchmark and all age brackets?')">
                  <input type="hidden" name="test_name" value="<?php echo htmlspecialchars($card['test_name'], ENT_QUOTES, 'UTF-8'); ?>">
                  <input type="hidden" name="category" value="<?php echo htmlspecialchars($card['category'], ENT_QUOTES, 'UTF-8'); ?>">
                  <input type="hidden" name="unit" value="<?php echo htmlspecialchars($card['unit'], ENT_QUOTES, 'UTF-8'); ?>">
                  <input type="hidden" name="direction" value="<?php echo htmlspecialchars($card['direction'], ENT_QUOTES, 'UTF-8'); ?>">
                  <input type="hidden" name="reference_source" value="<?php echo htmlspecialchars($card['reference_source'], ENT_QUOTES, 'UTF-8'); ?>">
                  <button type="submit" name="delete_benchmark_group" class="px-2 h-8 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition text-xs font-black" title="Delete">Del</button>
                </form>
              </div>
            </div>

            <h2 class="text-lg font-black text-[#0a192f] leading-tight"><?php echo htmlspecialchars($card['test_name'], ENT_QUOTES, 'UTF-8'); ?></h2>
            <div class="mt-2 mb-5 flex flex-wrap items-center gap-2 text-xs text-slate-400 font-bold">
              <span>Unit: <?php echo htmlspecialchars($card['unit'] !== '' ? $card['unit'] : 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
              <span class="text-slate-300">-</span>
              <span class="<?php echo $direction_color; ?>"><?php echo $direction_icon; ?> <?php echo htmlspecialchars($direction_label, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>

            <div class="space-y-2.5 benchmark-age-rows">
              <?php foreach ($rows as $row_index => $row):
                  $age_label = biomech_benchmark_age_label($row);
                  $row_initially_hidden = $row_index >= 3;
                  $row_min_age = ($row['min_age'] !== null && $row['min_age'] !== '') ? (int)$row['min_age'] : '';
                  $row_max_age = ($row['max_age'] !== null && $row['max_age'] !== '') ? (int)$row['max_age'] : '';
              ?>
                <div class="benchmark-age-row rounded-2xl bg-slate-50/90 border border-slate-100 p-3 <?php echo $row_initially_hidden ? 'hidden is-extra-age-row' : ''; ?>" data-min-age="<?php echo htmlspecialchars((string)$row_min_age, ENT_QUOTES, 'UTF-8'); ?>" data-max-age="<?php echo htmlspecialchars((string)$row_max_age, ENT_QUOTES, 'UTF-8'); ?>">
                  <div class="flex justify-between items-center text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">
                    <span><?php echo htmlspecialchars($age_label, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="age-match-indicator hidden text-blue-600">MATCH</span>
                  </div>
                  <div class="grid grid-cols-2 gap-x-4 gap-y-1.5 text-[11px]">
                    <div class="flex justify-between gap-2"><span class="text-slate-400">Excellent:</span><span class="font-black text-emerald-600"><?php echo htmlspecialchars(biomech_benchmark_range($row, 'excellent'), ENT_QUOTES, 'UTF-8'); ?></span></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-400">Good:</span><span class="font-black text-blue-600"><?php echo htmlspecialchars(biomech_benchmark_range($row, 'good'), ENT_QUOTES, 'UTF-8'); ?></span></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-400">Average:</span><span class="font-black text-amber-600"><?php echo htmlspecialchars(biomech_benchmark_range($row, 'average'), ENT_QUOTES, 'UTF-8'); ?></span></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-400">Poor:</span><span class="font-black text-rose-600"><?php echo htmlspecialchars((string)($row['poor_label'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></span></div>
                  </div>
                </div>
              <?php endforeach; ?>
              <?php if (count($rows) > 3): ?>
                <button type="button" class="benchmark-show-more w-full text-center py-2 rounded-xl text-[10px] font-black text-blue-600 uppercase tracking-widest hover:bg-blue-50 transition" data-expanded="0" onclick="toggleBenchmarkRows(this)">
                  Show More (<?php echo count($rows) - 3; ?>)
                </button>
              <?php endif; ?>
              <div class="benchmark-no-age hidden rounded-2xl border border-dashed border-slate-200 p-4 text-center text-xs font-bold text-slate-400">No age row matches this filter.</div>
            </div>
          </div>

          <div class="px-5 py-3 bg-slate-50/80 border-t border-slate-100 flex items-center justify-between gap-3">
            <p class="truncate text-[10px] font-black text-slate-400 uppercase tracking-widest">
              Ref: <?php echo htmlspecialchars($card['reference_source'] !== '' ? $card['reference_source'] : 'Not set', ENT_QUOTES, 'UTF-8'); ?>
            </p>
            <form method="post" class="flex-shrink-0">
              <input type="hidden" name="test_name" value="<?php echo htmlspecialchars($card['test_name'], ENT_QUOTES, 'UTF-8'); ?>">
              <input type="hidden" name="category" value="<?php echo htmlspecialchars($card['category'], ENT_QUOTES, 'UTF-8'); ?>">
              <input type="hidden" name="unit" value="<?php echo htmlspecialchars($card['unit'], ENT_QUOTES, 'UTF-8'); ?>">
              <input type="hidden" name="direction" value="<?php echo htmlspecialchars($card['direction'], ENT_QUOTES, 'UTF-8'); ?>">
              <input type="hidden" name="reference_source" value="<?php echo htmlspecialchars($card['reference_source'], ENT_QUOTES, 'UTF-8'); ?>">
              <input type="hidden" name="new_status" value="<?php echo $card['is_active'] ? 0 : 1; ?>">
              <button type="submit" name="toggle_active_group" class="inline-flex items-center gap-2 text-[10px] font-black uppercase tracking-widest <?php echo $card['is_active'] ? 'text-emerald-600' : 'text-slate-400'; ?>" title="Toggle active status">
                <span class="relative inline-flex h-5 w-9 rounded-full <?php echo $card['is_active'] ? 'bg-emerald-500' : 'bg-slate-300'; ?>">
                  <span class="absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition <?php echo $card['is_active'] ? 'right-0.5' : 'left-0.5'; ?>"></span>
                </span>
                <span><?php echo $card['is_active'] ? 'Active' : 'Inactive'; ?></span>
              </button>
            </form>
          </div>
        </article>
      <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  </div>

  <div id="simulatorView" class="hidden max-w-5xl mx-auto">
    <section class="rounded-3xl p-6 md:p-8 mb-8 bg-[#005af5] text-white shadow-xl shadow-blue-200">
      <h2 class="text-2xl font-black mb-2">Athlete Testing Simulator</h2>
      <p class="text-blue-100 font-medium mb-6">Enter sample athlete data to preview how the benchmark rules grade each result.</p>
      <div class="inline-flex flex-wrap items-center gap-4 bg-white/10 p-4 rounded-2xl border border-white/20">
        <label for="simAge" class="font-black text-xs uppercase tracking-widest">Athlete Age</label>
        <select id="simAge" class="bg-white text-slate-900 font-black px-4 py-2 rounded-xl outline-none">
          <?php foreach (['10','11','12','13','14','15'] as $sim_age): ?>
            <option value="<?php echo $sim_age; ?>"><?php echo $sim_age; ?> Years</option>
          <?php endforeach; ?>
        </select>
      </div>
    </section>
    <section id="simulatorRows" class="space-y-4"></section>
  </div>
</div>

<div id="benchmarkModal" class="fixed inset-0 hidden z-50 bg-slate-950/60 backdrop-blur-sm overflow-y-auto p-4">
  <div class="max-w-4xl mx-auto my-6 glass-panel rounded-3xl shadow-2xl p-5 md:p-7">
    <div class="flex items-start justify-between gap-4 mb-6">
      <div>
        <h2 id="modalTitle" class="text-2xl font-black text-[#0a192f]">Add Benchmark</h2>
        <p class="text-sm text-slate-500 font-medium mt-1">Set thresholds used during biomechanics interpretation.</p>
      </div>
      <button type="button" onclick="closeBenchmarkModal()" class="w-10 h-10 rounded-full bg-slate-100 text-slate-500 hover:bg-slate-200 font-black">X</button>
    </div>

    <form method="post" id="benchmarkForm" class="space-y-6">
      <input type="hidden" name="original_test_name" id="original_test_name" value="">
      <input type="hidden" name="original_category" id="original_category" value="">
      <input type="hidden" name="original_unit" id="original_unit" value="">
      <input type="hidden" name="original_direction" id="original_direction" value="">
      <input type="hidden" name="original_reference_source" id="original_reference_source" value="">

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div><label class="label">Measure Name</label><input class="field" required type="text" name="group_test_name" id="group_test_name" placeholder="e.g. Height"></div>
        <div><label class="label">Category</label><select class="field" required name="group_category" id="group_category"><option value="">Select category</option><?php foreach (array_keys($categories) as $category_name): ?><option value="<?php echo htmlspecialchars($category_name, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($category_name, ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div>
        <div><label class="label">Unit</label><input class="field" type="text" name="group_unit" id="group_unit" placeholder="e.g. cm"></div>
        <div><label class="label">Success Logic</label><select class="field" name="group_direction" id="group_direction"><option value="higher_better">Higher is Better</option><option value="lower_better">Lower is Better</option><option value="within_range">Range</option></select></div>
        <div><label class="label">Gender</label><select class="field" name="group_gender" id="group_gender"><option>All</option><option>Male</option><option>Female</option></select></div>
        <div><label class="label">Reference Source</label><input class="field" type="text" name="group_reference_source" id="group_reference_source" placeholder="e.g. KINVENT Database"></div>
      </div>

      <div>
        <div class="flex items-center justify-between gap-4 mb-3">
          <label class="label mb-0">Age Brackets</label>
          <button type="button" onclick="addRangeRow()" class="px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-xs font-black hover:bg-blue-100 transition">Add Age</button>
        </div>
        <div id="rangeRows" class="space-y-4"></div>
      </div>

      <div class="flex items-center justify-between gap-4 pt-2 border-t border-slate-100">
        <p class="text-xs text-slate-400 font-bold">Formatting tip: use >=, <=, 133-138, or poor rules like &lt; 17 or &gt;= 25.</p>
        <div class="flex justify-end gap-3">
          <button type="button" onclick="closeBenchmarkModal()" class="px-5 py-2.5 rounded-2xl bg-slate-100 text-slate-600 font-black">Cancel</button>
          <button type="submit" name="save_benchmark_group" value="1" class="px-6 py-2.5 rounded-2xl bg-[#005af5] text-white font-black hover:bg-blue-700 transition">Save Benchmark</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
const BENCHMARK_CARDS = <?php echo json_encode($benchmark_cards, JSON_UNESCAPED_SLASHES); ?>;

function escAttr(value) {
  return String(value ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
}

function setBenchmarkView(view) {
  const isLibrary = view === 'library';
  document.getElementById('libraryView').classList.toggle('hidden', !isLibrary);
  document.getElementById('simulatorView').classList.toggle('hidden', isLibrary);
  document.getElementById('addBenchmarkBtn').classList.toggle('hidden', !isLibrary);
  document.getElementById('libraryTab').className = 'px-3 py-1.5 rounded-full text-sm font-black transition ' + (isLibrary ? 'bg-blue-100 text-blue-700' : 'text-slate-400 hover:text-slate-600');
  document.getElementById('simulatorTab').className = 'px-3 py-1.5 rounded-full text-sm font-black transition ' + (!isLibrary ? 'bg-indigo-100 text-indigo-700' : 'text-slate-400 hover:text-slate-600');
  if (!isLibrary) renderSimulatorRows();
}

function directionLabel(direction) {
  if (direction === 'higher_better') return 'Higher is better';
  if (direction === 'lower_better') return 'Lower is better';
  return 'Range';
}

function rowAgeLabel(row) {
  if (row.min_age != null && row.min_age !== '' && row.max_age != null && row.max_age !== '') {
    return String(row.min_age) === String(row.max_age) ? String(row.min_age) : `${row.min_age}-${row.max_age}`;
  }
  if (row.min_age != null && row.min_age !== '') return `${row.min_age}+`;
  if (row.max_age != null && row.max_age !== '') return `<=${row.max_age}`;
  return 'All';
}

function parseRule(condition) {
  const raw = String(condition || '').trim();
  if (!raw || raw === '-') return null;
  const clean = raw
    .replace(/[\u2013\u2014]/g, '-')
    .replace(/\u2265/g, '>=')
    .replace(/\u2264/g, '<=')
    .replace(/\s+/g, ' ');
  const exactRange = clean.match(/^([+-]?\d+(?:\.\d+)?)\s*-\s*([+-]?\d+(?:\.\d+)?)$/);
  if (exactRange) {
    const a = Number(exactRange[1]);
    const b = Number(exactRange[2]);
    return { type: 'range', min: Math.min(a, b), max: Math.max(a, b) };
  }
  const nums = (clean.match(/-?\d+(?:\.\d+)?/g) || []).map(Number);
  if (/\bor\b/i.test(clean) && nums.length >= 2) return { type: 'outside', low: Math.min(nums[0], nums[1]), high: Math.max(nums[0], nums[1]) };
  if (/^>=/.test(clean) && nums.length) return { type: 'min', min: nums[0] };
  if (/^>/.test(clean) && nums.length) return { type: 'gt', min: nums[0] };
  if (/^<=/.test(clean) && nums.length) return { type: 'max', max: nums[0] };
  if (/^</.test(clean) && nums.length) return { type: 'lt', max: nums[0] };
  if (nums.length >= 2) return { type: 'range', min: Math.min(nums[0], nums[1]), max: Math.max(nums[0], nums[1]) };
  if (nums.length === 1) return { type: 'range', min: nums[0], max: nums[0] };
  return null;
}

function ruleMatches(value, rule) {
  if (!rule) return false;
  if (rule.type === 'min') return value >= rule.min;
  if (rule.type === 'gt') return value > rule.min;
  if (rule.type === 'max') return value <= rule.max;
  if (rule.type === 'lt') return value < rule.max;
  if (rule.type === 'range') return value >= rule.min && value <= rule.max;
  if (rule.type === 'outside') return value < rule.low || value >= rule.high;
  return false;
}

function pickSimRow(card, age) {
  const numericAge = parseInt(age, 10);
  const ageRow = card.rows.find(row => {
    const min = row.min_age === null || row.min_age === '' ? null : parseInt(row.min_age, 10);
    const max = row.max_age === null || row.max_age === '' ? null : parseInt(row.max_age, 10);
    if (min === null && max === null) return false;
    if (min !== null && numericAge < min) return false;
    if (max !== null && numericAge > max) return false;
    return true;
  });
  return ageRow || card.rows.find(row => (row.min_age === null || row.min_age === '') && (row.max_age === null || row.max_age === '')) || card.rows[0];
}

function getSimGrade(card, value, age) {
  const numeric = parseFloat(String(value || '').replace(/,/g, ''));
  if (!Number.isFinite(numeric)) return null;
  const row = pickSimRow(card, age);
  const checks = [
    ['Excellent', 'excellent', row.excellent_label],
    ['Good', 'good', row.good_label],
    ['Average', 'average', row.average_label],
    ['Poor', 'poor', row.poor_label]
  ];
  for (const [label, key, ruleText] of checks) {
    if (ruleMatches(numeric, parseRule(ruleText))) return { label, key, ruleText };
  }
  return null;
}

function gradeBadgeClass(key) {
  if (key === 'excellent') return 'bg-emerald-500 text-white';
  if (key === 'good') return 'bg-blue-500 text-white';
  if (key === 'average') return 'bg-amber-500 text-white';
  if (key === 'poor') return 'bg-rose-500 text-white';
  return 'border border-dashed border-slate-200 text-slate-300';
}

function rowMatchesAge(rowEl, age) {
  const minRaw = rowEl.dataset.minAge;
  const maxRaw = rowEl.dataset.maxAge;
  const min = minRaw === '' ? null : parseInt(minRaw, 10);
  const max = maxRaw === '' ? null : parseInt(maxRaw, 10);
  if (min === null && max === null) return true;
  if (min !== null && age < min) return false;
  if (max !== null && age > max) return false;
  return true;
}

function toggleBenchmarkRows(button) {
  const card = button.closest('.benchmark-card');
  const expanded = button.dataset.expanded === '1';
  card.querySelectorAll('.benchmark-age-row.is-extra-age-row').forEach(row => {
    row.classList.toggle('hidden', expanded);
  });
  button.dataset.expanded = expanded ? '0' : '1';
  const hiddenCount = card.querySelectorAll('.benchmark-age-row.is-extra-age-row').length;
  button.textContent = expanded ? `Show More (${hiddenCount})` : 'Show Less';
}

function applyGlobalAgeFilter() {
  const filter = document.getElementById('globalAgeFilter');
  if (!filter) return;
  const selectedAge = filter.value === '' ? null : parseInt(filter.value, 10);

  document.querySelectorAll('.benchmark-card').forEach(card => {
    let visibleRows = 0;
    const showMore = card.querySelector('.benchmark-show-more');
    const noAge = card.querySelector('.benchmark-no-age');
    const expanded = showMore && showMore.dataset.expanded === '1';

    card.querySelectorAll('.benchmark-age-row').forEach((row, index) => {
      const indicator = row.querySelector('.age-match-indicator');
      if (selectedAge === null) {
        const shouldHide = row.classList.contains('is-extra-age-row') && !expanded;
        row.classList.toggle('hidden', shouldHide);
        row.classList.remove('ring-2', 'ring-blue-200', 'bg-blue-50');
        if (indicator) indicator.classList.add('hidden');
        if (!shouldHide) visibleRows++;
        return;
      }

      const matches = rowMatchesAge(row, selectedAge);
      row.classList.toggle('hidden', !matches);
      row.classList.toggle('ring-2', matches);
      row.classList.toggle('ring-blue-200', matches);
      row.classList.toggle('bg-blue-50', matches);
      if (indicator) indicator.classList.toggle('hidden', !matches);
      if (matches) visibleRows++;
    });

    if (showMore) showMore.classList.toggle('hidden', selectedAge !== null);
    if (noAge) noAge.classList.toggle('hidden', visibleRows > 0);
  });
}

function renderSimulatorRows() {
  const wrap = document.getElementById('simulatorRows');
  const age = document.getElementById('simAge').value;
  wrap.innerHTML = BENCHMARK_CARDS.map((card, index) => {
    const row = pickSimRow(card, age);
    return `
      <div class="glass-panel rounded-3xl border border-slate-200 p-5 flex flex-col md:flex-row md:items-center gap-5 shadow-sm">
        <div class="md:w-1/3">
          <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">${escAttr(card.category)}</p>
          <h3 class="font-black text-[#0a192f]">${escAttr(card.test_name)}</h3>
          <p class="text-[10px] text-slate-400 font-bold mt-1">Unit: ${escAttr(card.unit || 'N/A')} - ${escAttr(directionLabel(card.direction))} - Age: ${escAttr(rowAgeLabel(row))}</p>
        </div>
        <div class="flex-1 flex flex-col sm:flex-row sm:items-center gap-3">
          <input type="text" data-sim-input="${index}" placeholder="Enter ${escAttr(card.unit || 'value')}" class="field font-black" oninput="updateSimGrade(${index}, this.value)">
          <div id="simGrade_${index}" class="min-w-[130px] px-4 py-2 rounded-xl text-[10px] font-black uppercase text-center border border-dashed border-slate-200 text-slate-300">Pending Input</div>
        </div>
      </div>
    `;
  }).join('');
}

function updateSimGrade(index, value) {
  const grade = getSimGrade(BENCHMARK_CARDS[index], value, document.getElementById('simAge').value);
  const badge = document.getElementById('simGrade_' + index);
  badge.className = 'min-w-[130px] px-4 py-2 rounded-xl text-[10px] font-black uppercase text-center ' + (grade ? gradeBadgeClass(grade.key) : 'border border-dashed border-slate-200 text-slate-300');
  badge.textContent = grade ? grade.label : 'Pending Input';
}

function addRangeRow(row = {}) {
  const wrap = document.getElementById('rangeRows');
  const div = document.createElement('div');
  div.className = 'rounded-2xl bg-slate-50 border border-slate-100 p-4 space-y-4';
  div.innerHTML = `
    <div class="flex items-center gap-3">
      <div class="w-28">
        <label class="label">Age</label>
        <input class="field bg-white" type="text" name="range_age[]" value="${escAttr(rowAgeLabel(row))}" placeholder="All">
      </div>
      <button type="button" onclick="removeRangeRow(this)" class="mt-6 px-3 py-2 rounded-xl text-slate-300 hover:text-rose-600 hover:bg-rose-50 text-xs font-black">Delete</button>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
      <div><label class="label text-emerald-500">Excellent</label><input class="field bg-white" type="text" name="range_excellent[]" value="${escAttr(row.excellent_label || '')}" placeholder=">= 144"></div>
      <div><label class="label text-blue-500">Good</label><input class="field bg-white" type="text" name="range_good[]" value="${escAttr(row.good_label || '')}" placeholder="139-143"></div>
      <div><label class="label text-amber-500">Average</label><input class="field bg-white" type="text" name="range_average[]" value="${escAttr(row.average_label || '')}" placeholder="133-138"></div>
      <div><label class="label text-rose-500">Poor</label><input class="field bg-white" type="text" name="range_poor[]" value="${escAttr(row.poor_label || '')}" placeholder="< 133"></div>
    </div>
  `;
  wrap.appendChild(div);
}

function removeRangeRow(button) {
  const wrap = document.getElementById('rangeRows');
  if (wrap.children.length > 1) button.closest('.rounded-2xl').remove();
}

function openBenchmarkModal(button) {
  const form = document.getElementById('benchmarkForm');
  form.reset();
  document.getElementById('rangeRows').innerHTML = '';
  document.getElementById('modalTitle').textContent = 'Add Benchmark';
  ['original_test_name','original_category','original_unit','original_direction','original_reference_source'].forEach(id => document.getElementById(id).value = '');

  if (button && button.dataset.card) {
    const card = JSON.parse(button.dataset.card);
    document.getElementById('modalTitle').textContent = 'Edit Benchmark';
    document.getElementById('group_test_name').value = card.test_name || '';
    document.getElementById('group_category').value = card.category || '';
    document.getElementById('group_unit').value = card.unit || '';
    document.getElementById('group_direction').value = card.direction || 'higher_better';
    document.getElementById('group_reference_source').value = card.reference_source || '';
    document.getElementById('group_gender').value = (card.rows && card.rows[0] && card.rows[0].gender) ? card.rows[0].gender : 'All';
    document.getElementById('original_test_name').value = card.test_name || '';
    document.getElementById('original_category').value = card.category || '';
    document.getElementById('original_unit').value = card.unit || '';
    document.getElementById('original_direction').value = card.direction || '';
    document.getElementById('original_reference_source').value = card.reference_source || '';
    (card.rows || []).forEach(row => addRangeRow(row));
  } else {
    document.getElementById('group_category').value = 'Anthropometry';
    document.getElementById('group_direction').value = 'higher_better';
    document.getElementById('group_gender').value = 'All';
    addRangeRow({ min_age: null, max_age: null });
  }

  document.getElementById('benchmarkModal').classList.remove('hidden');
  document.body.style.overflow = 'hidden';
}

function closeBenchmarkModal() {
  document.getElementById('benchmarkModal').classList.add('hidden');
  document.body.style.overflow = '';
}

document.getElementById('simAge').addEventListener('change', renderSimulatorRows);
const globalAgeFilter = document.getElementById('globalAgeFilter');
if (globalAgeFilter) globalAgeFilter.addEventListener('change', applyGlobalAgeFilter);
applyGlobalAgeFilter();
document.getElementById('benchmarkModal').addEventListener('click', function (event) {
  if (event.target === this) closeBenchmarkModal();
});
document.addEventListener('keydown', function (event) {
  if (event.key === 'Escape') closeBenchmarkModal();
});
</script>
</body>
</html>
