<?php
require_once __DIR__ . '/includes/session_init.php';

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);

$qjson = '[]';
$sq = $conn->query("SELECT setting_value FROM coach_form_settings WHERE setting_key = 'questions_json'");
if ($sq && $r = $sq->fetch_assoc()) {
    $qjson = (string)$r['setting_value'];
}
if ($qjson === '[]' || $qjson === '' || $qjson === 'null') {
    // Fallback default
    $qjson = '[{"id":"firstName","type":"short","title":"First Name","required":true},{"id":"lastName","type":"short","title":"Last Name","required":true},{"id":"email","type":"email","title":"Primary Email Address","required":true}]';
}
$fields = json_decode($qjson, true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coach Registration - Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-[#f0f4f8] min-h-screen py-12 px-4">
    <div class="max-w-2xl mx-auto">
        <div class="bg-white rounded-3xl shadow-xl overflow-hidden border border-slate-100">
            <div class="bg-[#005af5] p-10 text-white relative overflow-hidden">
                <div class="absolute top-0 right-0 p-4 opacity-10">
                    <svg class="w-32 h-32" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2L1 21h22L12 2zm0 3.45L19.15 19H4.85L12 5.45zM11 16h2v2h-2v-2zm0-7h2v5h-2V9z"/></svg>
                </div>
                <h1 class="text-3xl font-black tracking-tight mb-2">Coach Registration</h1>
                <p class="text-blue-100 text-sm font-medium">Join the Sports Science Engine professional network.</p>
            </div>

            <form action="api_submit_coach_registration.php" method="POST" class="p-8 md:p-12 space-y-8">
                <?php foreach ($fields as $f): ?>
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">
                            <?php echo htmlspecialchars($f['title']); ?>
                            <?php if (!empty($f['required'])): ?><span class="text-red-500 ml-1">*</span><?php endif; ?>
                        </label>

                        <?php if ($f['type'] === 'short' || $f['type'] === 'email' || $f['type'] === 'tel'): ?>
                            <input type="<?php echo $f['type'] === 'short' ? 'text' : $f['type']; ?>" 
                                   name="field_<?php echo htmlspecialchars($f['id']); ?>" 
                                   <?php echo !empty($f['required']) ? 'required' : ''; ?>
                                   placeholder="Your answer"
                                   class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all">
                        
                        <?php elseif ($f['type'] === 'date'): ?>
                            <input type="date" 
                                   name="field_<?php echo htmlspecialchars($f['id']); ?>" 
                                   <?php echo !empty($f['required']) ? 'required' : ''; ?>
                                   class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all">

                        <?php elseif ($f['type'] === 'paragraph'): ?>
                            <textarea name="field_<?php echo htmlspecialchars($f['id']); ?>" 
                                      rows="4"
                                      <?php echo !empty($f['required']) ? 'required' : ''; ?>
                                      placeholder="Your answer"
                                      class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all resize-y"></textarea>

                        <?php elseif ($f['type'] === 'multiple_choice'): ?>
                            <div class="space-y-3 pt-1">
                                <?php foreach (($f['options'] ?? []) as $opt): ?>
                                    <label class="flex items-center gap-3 p-3 rounded-xl border border-slate-100 hover:bg-slate-50 cursor-pointer transition-all">
                                        <input type="radio" name="field_<?php echo htmlspecialchars($f['id']); ?>" value="<?php echo htmlspecialchars($opt); ?>" <?php echo !empty($f['required']) ? 'required' : ''; ?> class="w-4 h-4 text-blue-600">
                                        <span class="text-sm text-slate-600 font-medium"><?php echo htmlspecialchars($opt); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                        <?php elseif ($f['type'] === 'checkboxes'): ?>
                            <div class="space-y-3 pt-1">
                                <?php foreach (($f['options'] ?? []) as $opt): ?>
                                    <label class="flex items-center gap-3 p-3 rounded-xl border border-slate-100 hover:bg-slate-50 cursor-pointer transition-all">
                                        <input type="checkbox" name="field_<?php echo htmlspecialchars($f['id']); ?>[]" value="<?php echo htmlspecialchars($opt); ?>" class="w-4 h-4 text-blue-600 rounded">
                                        <span class="text-sm text-slate-600 font-medium"><?php echo htmlspecialchars($opt); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                        <?php elseif ($f['type'] === 'checkbox'): ?>
                            <label class="flex items-center gap-3 p-4 bg-blue-50 rounded-2xl cursor-pointer hover:bg-blue-100/50 transition-all">
                                <input type="checkbox" name="field_<?php echo htmlspecialchars($f['id']); ?>" value="1" <?php echo !empty($f['required']) ? 'required' : ''; ?> class="w-5 h-5 text-blue-600 rounded">
                                <span class="text-xs text-blue-800 font-bold leading-relaxed"><?php echo htmlspecialchars($f['title']); ?></span>
                            </label>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <div class="pt-6">
                    <button type="submit" class="w-full py-4 bg-[#005af5] hover:bg-blue-700 text-white rounded-2xl font-black uppercase tracking-widest shadow-xl shadow-blue-200 transition-all active:scale-[0.98]">
                        Submit Registration
                    </button>
                    <p class="text-center text-[10px] text-slate-400 font-bold mt-4 uppercase tracking-widest">Powered by Sports Science Engine</p>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
<?php $conn->close(); ?>
