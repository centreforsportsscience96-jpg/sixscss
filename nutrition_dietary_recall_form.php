<?php
require_once __DIR__ . '/includes/session_init.php';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
$conn->query("CREATE TABLE IF NOT EXISTS nutrition_dietary_recalls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    specialist_id INT NULL,
    token VARCHAR(80) NOT NULL,
    status ENUM('Sent','Submitted','Invalidated') NOT NULL DEFAULT 'Sent',
    recall_date DATE NULL,
    client_name VARCHAR(255) NULL,
    height_cm VARCHAR(50) NULL,
    weight_kg VARCHAR(50) NULL,
    sport_reason VARCHAR(255) NULL,
    age_gender VARCHAR(100) NULL,
    meal_time_early_morning VARCHAR(20) NULL,
    meal_early_morning TEXT NULL,
    meal_time_breakfast VARCHAR(20) NULL,
    meal_breakfast TEXT NULL,
    meal_time_mid_morning_snack VARCHAR(20) NULL,
    meal_mid_morning_snack TEXT NULL,
    meal_time_lunch VARCHAR(20) NULL,
    meal_lunch TEXT NULL,
    meal_time_evening_snack VARCHAR(20) NULL,
    meal_evening_snack TEXT NULL,
    meal_time_dinner VARCHAR(20) NULL,
    meal_dinner TEXT NULL,
    meal_time_total_fluid_intake VARCHAR(20) NULL,
    meal_total_fluid_intake TEXT NULL,
    meal_time_training_sessions VARCHAR(20) NULL,
    meal_training_sessions TEXT NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submitted_at DATETIME NULL,
    invalidated_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_nutrition_recall_token (token),
    INDEX idx_nutrition_recall_registration (registration_id),
    INDEX idx_nutrition_recall_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$token = trim((string)($_GET['token'] ?? ''));
$recall = null;
$reg = null;
if ($token !== '') {
    $st = $conn->prepare("SELECT * FROM nutrition_dietary_recalls WHERE token = ? LIMIT 1");
    $st->bind_param("s", $token);
    $st->execute();
    $recall = $st->get_result()->fetch_assoc() ?: null;
    $st->close();
    if ($recall) {
        $recall_registration_id = (int)$recall['registration_id'];
        $rq = $conn->prepare("SELECT full_name, sport_type, visit_purpose FROM registrations WHERE id = ? LIMIT 1");
        $rq->bind_param("i", $recall_registration_id);
        $rq->execute();
        $reg = $rq->get_result()->fetch_assoc() ?: null;
        $rq->close();
    }
}
$conn->close();

$meals = [
    'early_morning' => 'Early Morning',
    'breakfast' => 'Breakfast',
    'mid_morning_snack' => 'Mid-Morning Snack',
    'lunch' => 'Lunch',
    'evening_snack' => 'Evening Snack',
    'dinner' => 'Dinner',
    'total_fluid_intake' => 'Total fluid intake throughout the day',
    'training_sessions' => 'Training Sessions',
];

function drv(?string $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>24-Hour Dietary Recall Form</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .field-label { display:block; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:#64748b; margin-bottom:4px; }
        .field-input { width:100%; padding:.6rem .8rem; border:1px solid #e2e8f0; border-radius:.6rem; font-size:.9rem; background:#fff; }
        .field-input:focus { outline:none; border-color:#3b82f6; box-shadow:0 0 0 2px rgba(59,130,246,.15); }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen antialiased">
    <div class="max-w-2xl mx-auto p-4 md:p-8">
        <div class="bg-white/90 border border-white/50 rounded-3xl shadow-xl p-6 md:p-8">
            <div class="text-center mb-6">
                <h1 class="text-lg font-black uppercase tracking-widest">24-Hour Dietary Recall Form</h1>
                <p class="text-xs text-slate-500 mt-1">Centre of Sports Science (CSS), Sree Kanteerava Stadium, Bengaluru</p>
            </div>

            <?php if (!$recall): ?>
                <div class="p-8 text-center">
                    <div class="text-4xl mb-3">🔒</div>
                    <p class="text-sm font-bold text-slate-600">This link is invalid.</p>
                    <p class="text-xs text-slate-400 mt-1">Please ask your nutritionist for a new link.</p>
                </div>
            <?php elseif ($recall['status'] === 'Invalidated'): ?>
                <div class="p-8 text-center">
                    <div class="text-4xl mb-3">🔒</div>
                    <p class="text-sm font-bold text-slate-600">This form link is no longer active.</p>
                </div>
            <?php elseif ($recall['status'] === 'Submitted'): ?>
                <div class="p-8 text-center">
                    <div class="text-4xl mb-3">✅</div>
                    <p class="text-sm font-bold text-slate-600">You have already filled this form.</p>
                    <p class="text-xs text-slate-400 mt-1">Submitted on <?php echo drv((string)$recall['submitted_at']); ?></p>
                </div>
            <?php else: ?>
                <form id="recallForm" class="space-y-6">
                    <input type="hidden" name="token" value="<?php echo drv($token); ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="field-label">Name</label>
                            <input type="text" name="client_name" required class="field-input" value="<?php echo drv((string)($reg['full_name'] ?? '')); ?>">
                        </div>
                        <div>
                            <label class="field-label">Date</label>
                            <input type="date" name="recall_date" required class="field-input" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div>
                            <label class="field-label">Height</label>
                            <input type="text" name="height_cm" placeholder="e.g. 165 cm" class="field-input">
                        </div>
                        <div>
                            <label class="field-label">Weight</label>
                            <input type="text" name="weight_kg" placeholder="e.g. 58 kg" class="field-input">
                        </div>
                        <div>
                            <label class="field-label">Sport / Reason for Referral</label>
                            <input type="text" name="sport_reason" class="field-input" value="<?php echo drv((string)($reg['sport_type'] ?? $reg['visit_purpose'] ?? '')); ?>">
                        </div>
                        <div>
                            <label class="field-label">Age / Gender</label>
                            <input type="text" name="age_gender" placeholder="e.g. 16 / Female" class="field-input">
                        </div>
                    </div>

                    <div>
                        <p class="text-xs font-black text-slate-500 uppercase tracking-widest mb-3">Food / Diet Intake — last 24 hours</p>
                        <div class="space-y-4">
                            <?php foreach ($meals as $key => $label): ?>
                                <?php
                                $placeholder = "Items, quantity, preparation method (e.g. fried, boiled, grilled)";
                                if ($key === 'total_fluid_intake') {
                                    $placeholder = "e.g. Water (2.5L), ORS, Juice, Milk, Tea/Coffee — volume and timing throughout the day";
                                } elseif ($key === 'training_sessions') {
                                    $placeholder = "e.g. Morning: 2 hrs football practice (7:00 AM), Evening: 1.5 hrs gym session (5:00 PM)";
                                }
                                ?>
                                <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl">
                                    <div class="flex items-center justify-between mb-2 gap-3">
                                        <span class="text-sm font-black text-[#0a192f]"><?php echo drv($label); ?></span>
                                        <input type="time" name="meal_time_<?php echo $key; ?>" class="field-input max-w-[140px]">
                                    </div>
                                    <textarea name="meal_<?php echo $key; ?>" rows="2" class="field-input" placeholder="<?php echo drv($placeholder); ?>"></textarea>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="text-[11px] text-slate-400 italic mt-3">Please record all foods, beverages and supplements consumed in the last 24 hours, including portion sizes, brand names (supplements) and preparation methods.</p>
                    </div>

                    <div id="recallMsg" class="hidden text-sm font-bold rounded-xl px-4 py-3"></div>
                    <button type="submit" id="btnSubmitRecall" class="w-full py-3 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-sm font-black uppercase tracking-widest">Submit</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($recall && $recall['status'] === 'Sent'): ?>
    <script>
        document.getElementById('recallForm').addEventListener('submit', function (e) {
            e.preventDefault();
            var form = e.target;
            var btn = document.getElementById('btnSubmitRecall');
            var msg = document.getElementById('recallMsg');
            btn.disabled = true;
            btn.textContent = 'Submitting…';
            fetch('ajax_nutrition_recall.php?action=submit', { method: 'POST', body: new FormData(form) })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    msg.classList.remove('hidden');
                    if (d.ok) {
                        msg.className = 'text-sm font-bold rounded-xl px-4 py-3 bg-emerald-50 text-emerald-700 border border-emerald-200';
                        msg.textContent = d.message || 'Submitted successfully.';
                        form.querySelectorAll('input, textarea, button').forEach(function (el) { el.disabled = true; });
                        btn.textContent = 'Submitted ✓';
                        btn.classList.remove('bg-[#005af5]', 'hover:bg-blue-700');
                        btn.classList.add('bg-emerald-600');
                    } else {
                        msg.className = 'text-sm font-bold rounded-xl px-4 py-3 bg-red-50 text-red-700 border border-red-200';
                        msg.textContent = d.message || 'Could not submit.';
                        btn.disabled = false;
                        btn.textContent = 'Submit';
                    }
                })
                .catch(function () {
                    msg.classList.remove('hidden');
                    msg.className = 'text-sm font-bold rounded-xl px-4 py-3 bg-red-50 text-red-700 border border-red-200';
                    msg.textContent = 'Network error. Please try again.';
                    btn.disabled = false;
                    btn.textContent = 'Submit';
                });
        });
    </script>
    <?php endif; ?>
</body>
</html>
