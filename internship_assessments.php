<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/internship_assessment_config.php';

if (!isset($_SESSION['is_logged_in'])) { header("Location: login.html"); exit; }
$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $c = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$c->connect_error) {
        $p = $c->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) $has_coordinator_permission = true;
        $c->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission) { header("Location: login.html"); exit; }

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) die("Database connection failed.");
$msg = '';
$err = '';

function normalize_question_list($input) {
    $out = [];
    if (!is_array($input)) return $out;
    foreach ($input as $q) {
        if (!is_array($q)) continue;
        $text = trim((string)($q['question'] ?? ''));
        if ($text === '') continue;
        $ans = strtoupper(trim((string)($q['answer'] ?? 'A')));
        if (!in_array($ans, ['A','B','C','D'], true)) $ans = 'A';
        $out[] = [
            'section' => trim((string)($q['section'] ?? 'General')),
            'question' => $text,
            'A' => trim((string)($q['A'] ?? '')),
            'B' => trim((string)($q['B'] ?? '')),
            'C' => trim((string)($q['C'] ?? '')),
            'D' => trim((string)($q['D'] ?? '')),
            'answer' => $ans,
            'marks' => max(1, (int)($q['marks'] ?? 1)),
        ];
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = trim((string)($_POST['assessment_type'] ?? ''));
    if ($type === 'pre_evaluation') {
        $raw = $_POST['pre_questions'] ?? [];
        $questions = normalize_question_list($raw);
        if (count($questions) !== 20) {
            $err = 'Pre-evaluation must have exactly 20 multiple-choice questions (intern form uses Q1–Q20). Current count: ' . count($questions) . '.';
        } else {
            $s21 = trim((string)($_POST['subjective_prompt_21'] ?? ''));
            $s22 = trim((string)($_POST['subjective_prompt_22'] ?? ''));
            $payload = internship_assessment_pre_eval_build_from_flat($questions, $s21, $s22);
            $ok = internship_assessment_save($conn, $type, $payload, $user_id);
            if ($ok) $msg = 'Pre-evaluation saved successfully.';
            else $err = 'Could not save pre-evaluation.';
        }
    } elseif ($type === 'weekly_assessments') {
        $week = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['weekly_week'] ?? ''));
        if (!in_array($week, ['weekly_1', 'weekly_2', 'weekly_3', 'weekly_4'], true)) {
            $err = 'Invalid weekly assessment.';
        } else {
            $full = internship_assessment_get($conn, 'weekly_assessments');
            $full[$week] = internship_assessment_weekly_week_from_request($week, $_POST);
            $ok = internship_assessment_save($conn, 'weekly_assessments', $full, $user_id);
            if ($ok) {
                $msg = 'Weekly rubric saved: ' . htmlspecialchars($full[$week]['display_title'] ?? $week) . '.';
            } else {
                $err = 'Could not save weekly rubric.';
            }
        }
    } elseif (!in_array($type, ['final_assessment'], true)) {
        $err = 'Invalid assessment type.';
    } else {
        $raw = $_POST['questions'] ?? [];
        $questions = normalize_question_list($raw);
        if (empty($questions)) {
            $err = 'Add at least one question.';
        } else {
            $ok = internship_assessment_save($conn, $type, ['questions' => $questions], $user_id);
            if ($ok) $msg = 'Assessment saved successfully.';
            else $err = 'Could not save assessment.';
        }
    }
}

$final_cfg = internship_assessment_get($conn, 'final_assessment');
$weekly_cfg = internship_assessment_get($conn, 'weekly_assessments');
$pre_cfg = internship_assessment_get($conn, 'pre_evaluation');
$conn->close();

$pre_flat = internship_assessment_pre_eval_cfg_to_flat($pre_cfg);
if (count($pre_flat) !== 20) {
    $pre_flat = internship_assessment_pre_eval_cfg_to_flat(internship_assessment_default_pre_eval());
}
$sub = $pre_cfg['subjective'] ?? [];
$pre_subj21 = (string)($sub[21] ?? $sub['21'] ?? 'What are your current strengths in physiotherapy assessment and rehab?');
$pre_subj22 = (string)($sub[22] ?? $sub['22'] ?? 'What do you think you can improve on?');

$weekly_keys = ['weekly_1', 'weekly_2', 'weekly_3', 'weekly_4'];
$dashboard_url = ($role === 'Admin') ? 'admin_dashboard.php' : 'specialist_dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assessment Manager | Internship Coordinator</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-white border-r border-slate-200 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 transition duration-300 flex flex-col min-h-0">
        <div class="p-6 border-b border-slate-100">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2 text-slate-800">
                <span class="text-amber-500 text-2xl">⚡</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2 font-medium">Internship Coordinator</p>
        </div>
        <nav class="p-4 space-y-2 flex-1 overflow-y-auto w-full">
            <a href="internship_coordinator.php" class="block px-4 py-3 rounded-lg text-sm transition text-slate-600 hover:text-blue-600 hover:bg-blue-50">🎓 Internship Coordinator</a>
            <a href="internship_coordinator.php?view=mentor" class="block px-4 py-3 rounded-lg text-sm transition text-slate-600 hover:text-blue-600 hover:bg-blue-50">👥 Mentor Management</a>
            <a href="batch_link.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">🔗 Batch Link</a>
            <a href="internship_assessments.php" class="block px-4 py-3 rounded-lg text-sm transition bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm">📝 Assessments</a>
            <a href="manage_holidays.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">📅 Manage Holidays</a>
            <a href="manage_colleges.php" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">🏫 College</a>
            <a href="<?php echo htmlspecialchars($dashboard_url); ?>" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">← Back to Dashboard</a>
        </nav>
        <div class="p-4 border-t border-slate-100">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-50 text-red-600 hover:bg-red-600 hover:text-white border border-red-200 rounded-lg transition font-medium text-sm">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col h-screen overflow-hidden">
        <header class="bg-white/50 backdrop-blur-md z-10 relative p-6 flex justify-between items-center border-b border-slate-200 shadow-sm">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800">Assessments</h1>
                    <p class="text-slate-500 text-sm mt-1">Manage assessment templates and rubrics.</p>
                </div>
            </div>
        </header>
        <div class="flex-1 overflow-auto p-6 bg-slate-50/50">
            <div class="max-w-6xl mx-auto">
            <p class="text-slate-500 text-sm mb-6">Edit pre-evaluation, final MCQs, and weekly rating rubrics. Weekly criteria use a 1–5 scale on specialist forms (not multiple choice). Field keys are fixed for database compatibility—edit titles and criterion wording only.</p>
            <?php if ($msg): ?><div class="mb-4 p-3 rounded-lg bg-green-50 border border-green-200 text-green-700"><?php echo $msg; ?></div><?php endif; ?>
            <?php if ($err): ?><div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

            <div class="flex gap-2 mb-4 flex-wrap">
                <button type="button" class="ass-tab px-4 py-2 bg-white border rounded-lg text-sm font-medium border-blue-500 ring-1 ring-blue-200" data-tab="pre">Pre-Evaluation</button>
                <button type="button" class="ass-tab px-4 py-2 bg-white border rounded-lg text-sm font-medium" data-tab="final">Final Assessment</button>
                <button type="button" class="ass-tab px-4 py-2 bg-white border rounded-lg text-sm font-medium" data-tab="weekly">Weekly Assessments</button>
            </div>

            <section id="tabPre" class="bg-white border rounded-xl p-4 mb-4">
                <form method="post" id="formPre">
                    <input type="hidden" name="assessment_type" value="pre_evaluation">
                    <p class="text-sm text-slate-500 mb-3">Same layout as Final Assessment: section, question, four options, correct answer, marks. Intern-facing page expects <strong>exactly 20</strong> MCQs (Q1–Q20) plus two subjective prompts below.</p>
                    <div id="preQuestions"></div>
                    <button type="button" id="addPreQ" class="mt-3 px-3 py-2 bg-slate-100 rounded-lg text-sm">+ Add Question</button>
                    <div class="mt-6 pt-4 border-t border-slate-200 space-y-3">
                        <p class="text-sm font-medium text-slate-700">Subjective prompts (Q21 &amp; Q22 — text answers, required on intern form)</p>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Question 21 prompt</label>
                            <textarea name="subjective_prompt_21" rows="2" class="w-full px-3 py-2 border rounded text-sm"><?php echo htmlspecialchars($pre_subj21); ?></textarea>
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Question 22 prompt</label>
                            <textarea name="subjective_prompt_22" rows="2" class="w-full px-3 py-2 border rounded text-sm"><?php echo htmlspecialchars($pre_subj22); ?></textarea>
                        </div>
                    </div>
                    <button type="submit" class="mt-4 px-4 py-2 bg-blue-600 text-white rounded-lg text-sm">Save Pre-Evaluation</button>
                </form>
            </section>

            <section id="tabFinal" class="hidden bg-white border rounded-xl p-4 mb-4">
                <form method="post" id="formFinal">
                    <input type="hidden" name="assessment_type" value="final_assessment">
                    <div id="finalQuestions"></div>
                    <button type="button" id="addFinalQ" class="mt-3 px-3 py-2 bg-slate-100 rounded-lg text-sm">+ Add Question</button>
                    <button type="submit" class="mt-3 ml-2 px-4 py-2 bg-blue-600 text-white rounded-lg text-sm">Save Final Assessment</button>
                </form>
            </section>

            <section id="tabWeekly" class="hidden bg-white border rounded-xl p-4 mb-4">
                <p class="text-sm text-slate-500 mb-3">Choose a track, then edit group headings and rating criterion labels. Specialists rate each item from <strong>1–5</strong>. Internal field names stay fixed so submissions save correctly.</p>
                <div class="flex flex-wrap gap-2 mb-4" id="weeklySubTabs">
                    <?php foreach ($weekly_keys as $idx => $wk):
                        $lab = htmlspecialchars($weekly_cfg[$wk]['display_title'] ?? $wk);
                    ?>
                    <button type="button" class="weekly-subtab px-3 py-2 rounded-lg border text-sm <?php echo $idx === 0 ? 'bg-blue-50 border-blue-400 font-medium' : 'bg-slate-50 border-slate-200'; ?>" data-weekly="<?php echo htmlspecialchars($wk); ?>"><?php echo $lab; ?></button>
                    <?php endforeach; ?>
                </div>
                <?php foreach ($weekly_keys as $idx => $wk):
                    $wdata = $weekly_cfg[$wk] ?? internship_assessment_default_weekly_v2()[$wk];
                    $disp = htmlspecialchars($wdata['display_title'] ?? '');
                ?>
                <div class="weekly-pane <?php echo $idx === 0 ? '' : 'hidden'; ?>" data-weekly-pane="<?php echo htmlspecialchars($wk); ?>">
                    <form method="post" class="space-y-4">
                        <input type="hidden" name="assessment_type" value="weekly_assessments">
                        <input type="hidden" name="weekly_week" value="<?php echo htmlspecialchars($wk); ?>">
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Display title (tab / heading)</label>
                            <input type="text" name="weekly_display_title" value="<?php echo $disp; ?>" class="w-full max-w-xl px-3 py-2 border rounded text-sm">
                        </div>
                        <?php foreach (($wdata['groups'] ?? []) as $gi => $grp):
                            $gtitle = htmlspecialchars($grp['title'] ?? '');
                        ?>
                        <div class="border border-slate-200 rounded-lg p-4 bg-slate-50/80">
                            <label class="block text-xs font-semibold text-slate-600 mb-2">Group title</label>
                            <input type="text" name="weekly_groups[<?php echo (int)$gi; ?>][title]" value="<?php echo $gtitle; ?>" class="w-full px-3 py-2 border rounded text-sm mb-4">
                            <p class="text-xs text-slate-500 mb-2">Rating criteria (1–5 scale on specialist form)</p>
                            <div class="space-y-3">
                                <?php foreach (($grp['items'] ?? []) as $ii => $it):
                                    $field = htmlspecialchars($it['field'] ?? '');
                                    $lbl = htmlspecialchars($it['label'] ?? '');
                                ?>
                                <div class="flex flex-col sm:flex-row sm:items-start gap-2 p-2 bg-white rounded border border-slate-100">
                                    <div class="sm:w-48 flex-shrink-0">
                                        <span class="text-[10px] uppercase text-slate-400">Field key</span>
                                        <code class="block text-xs text-slate-600 break-all"><?php echo $field; ?></code>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <label class="block text-xs text-slate-500 mb-1">Criterion label</label>
                                        <input type="text" name="weekly_groups[<?php echo (int)$gi; ?>][items][<?php echo (int)$ii; ?>][label]" value="<?php echo $lbl; ?>" class="w-full px-3 py-2 border rounded text-sm">
                                    </div>
                                    <div class="text-xs text-slate-400 pt-6">Scale 1–5</div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm">Save <?php echo htmlspecialchars($wdata['display_title'] ?? $wk); ?> rubric</button>
                    </form>
                </div>
                <?php endforeach; ?>
            </section>
            </div>
        </div>
    </main>

<script>
(function(){
    var finalData = <?php echo json_encode($final_cfg['questions'] ?? [], JSON_UNESCAPED_UNICODE); ?>;
    var preData = <?php echo json_encode($pre_flat, JSON_UNESCAPED_UNICODE); ?>;

    function rowHtml(namePrefix, i, q){
        q = q || {section:'General', question:'', A:'', B:'', C:'', D:'', answer:'A', marks:1};
        function esc(v){ return (v||'').toString().replace(/</g,'&lt;').replace(/"/g,'&quot;'); }
        return '<div class="p-3 mb-3 border rounded-lg bg-slate-50">' +
            '<div class="flex justify-between items-center mb-2"><strong>Q' + (i+1) + '</strong><button type="button" class="removeQ text-red-600 text-sm">Remove</button></div>' +
            '<input class="w-full mb-2 px-3 py-2 border rounded" name="' + namePrefix + '['+i+'][section]" placeholder="Section" value="'+esc(q.section)+'">' +
            '<textarea class="w-full mb-2 px-3 py-2 border rounded" name="' + namePrefix + '['+i+'][question]" placeholder="Question">'+esc(q.question)+'</textarea>' +
            '<div class="grid md:grid-cols-2 gap-2">' +
            '<input class="px-3 py-2 border rounded" name="' + namePrefix + '['+i+'][A]" placeholder="Option A" value="'+esc(q.A)+'">' +
            '<input class="px-3 py-2 border rounded" name="' + namePrefix + '['+i+'][B]" placeholder="Option B" value="'+esc(q.B)+'">' +
            '<input class="px-3 py-2 border rounded" name="' + namePrefix + '['+i+'][C]" placeholder="Option C" value="'+esc(q.C)+'">' +
            '<input class="px-3 py-2 border rounded" name="' + namePrefix + '['+i+'][D]" placeholder="Option D" value="'+esc(q.D)+'">' +
            '</div>' +
            '<div class="mt-2 flex gap-2 items-center flex-wrap"><label class="text-sm">Correct:</label><select class="px-2 py-1 border rounded" name="' + namePrefix + '['+i+'][answer]">' +
            ['A','B','C','D'].map(function(o){ return '<option value="'+o+'"'+(String(q.answer).toUpperCase()===o?' selected':'')+'>'+o+'</option>'; }).join('') +
            '</select><label class="text-sm ml-2">Marks:</label><input type="number" min="1" class="w-20 px-2 py-1 border rounded" name="' + namePrefix + '['+i+'][marks]" value="'+(q.marks||1)+'"></div></div>';
    }
    function render(targetId, namePrefix, data){
        var w = document.getElementById(targetId); if (!w) return;
        w.innerHTML = '';
        data.forEach(function(q,i){ w.insertAdjacentHTML('beforeend', rowHtml(namePrefix, i, q)); });
        w.querySelectorAll('.removeQ').forEach(function(btn){
            btn.addEventListener('click', function(){
                var card = btn.closest('.p-3.mb-3');
                var ix = card ? Array.prototype.indexOf.call(w.children, card) : -1;
                if (ix >= 0) { data.splice(ix, 1); render(targetId, namePrefix, data); }
            });
        });
    }
    render('finalQuestions', 'questions', finalData);
    render('preQuestions', 'pre_questions', preData);
    document.getElementById('addFinalQ').addEventListener('click', function(){ finalData.push({section:'General', question:'', A:'', B:'', C:'', D:'', answer:'A', marks:1}); render('finalQuestions','questions',finalData); });
    document.getElementById('addPreQ').addEventListener('click', function(){ preData.push({section:'General', question:'', A:'', B:'', C:'', D:'', answer:'A', marks:1}); render('preQuestions','pre_questions',preData); });

    function setMainTab(t){
        document.getElementById('tabPre').classList.toggle('hidden', t !== 'pre');
        document.getElementById('tabFinal').classList.toggle('hidden', t !== 'final');
        document.getElementById('tabWeekly').classList.toggle('hidden', t !== 'weekly');
        document.querySelectorAll('.ass-tab').forEach(function(b){
            var on = b.getAttribute('data-tab') === t;
            b.classList.toggle('border-blue-500', on);
            b.classList.toggle('ring-1', on);
            b.classList.toggle('ring-blue-200', on);
            b.classList.toggle('font-medium', on);
        });
    }
    document.querySelectorAll('.ass-tab').forEach(function(b){
        b.addEventListener('click', function(){ setMainTab(b.getAttribute('data-tab')); });
    });

    document.querySelectorAll('.weekly-subtab').forEach(function(btn){
        btn.addEventListener('click', function(){
            var wk = btn.getAttribute('data-weekly');
            document.querySelectorAll('.weekly-subtab').forEach(function(x){
                var on = x.getAttribute('data-weekly') === wk;
                x.classList.toggle('bg-blue-50', on);
                x.classList.toggle('border-blue-400', on);
                x.classList.toggle('font-medium', on);
                x.classList.toggle('bg-slate-50', !on);
                x.classList.toggle('border-slate-200', !on);
            });
            document.querySelectorAll('.weekly-pane').forEach(function(p){
                p.classList.toggle('hidden', p.getAttribute('data-weekly-pane') !== wk);
            });
        });
    });

    var m = document.getElementById('mobile-menu-btn'), s = document.getElementById('mobile-sidebar'), b = document.getElementById('sidebar-backdrop');
    if (m && s && b) { m.addEventListener('click', function(){ var c = s.classList.contains('-translate-x-full'); s.classList.toggle('-translate-x-full', !c); b.classList.toggle('hidden', !c); }); b.addEventListener('click', function(){ s.classList.add('-translate-x-full'); b.classList.add('hidden'); });}
})();
</script>
</body>
</html>
