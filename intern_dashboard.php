<?php
require_once __DIR__ . '/includes/session_init.php';

if (!rbac_session_is_intern()) {
    header("Location: login.html");
    exit;
}

// First time today: redirect to My Attendance; after they visit that page they can access the full dashboard
$today = date('Y-m-d');
if (($_SESSION['intern_attendance_visited_date'] ?? '') !== $today) {
    header("Location: intern_attendance.php");
    exit;
}

$reg_id = (int) ($_SESSION['registration_id'] ?? 0);
$registration = null;

if ($reg_id) {
    $servername = "localhost";
    $username = "ilitmysport_admin";
    $password = "CSSsixs@123";
    $dbname = "ilitmysport_sportdb";

    $conn = new mysqli($servername, $username, $password, $dbname);
    if (!$conn->connect_error) {
        $cr_idcard = $conn->query("SHOW COLUMNS FROM registrations LIKE 'id_card_path'");
        if ($cr_idcard && $cr_idcard->num_rows === 0) {
            $conn->query("ALTER TABLE registrations ADD COLUMN id_card_path VARCHAR(500) NULL DEFAULT NULL");
        }
        $stmt = $conn->prepare("SELECT * FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
        if ($stmt) {
            $stmt->bind_param("i", $reg_id);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                if ($res) {
                    $registration = $res->fetch_assoc();
                }
            }
            $stmt->close();
        }
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Intern Dashboard - I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    
    @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative font-sans">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php 
    $intern_nav_active = 'dashboard';
    require_once __DIR__ . '/includes/intern_header.php'; 
    ?>

        <div class="max-w-5xl mx-auto space-y-8">
            <div class="flex items-center gap-4 mb-6">
                <div class="w-14 h-14 rounded-2xl bg-white/80 shadow-sm border border-white/50 flex items-center justify-center text-[#005af5] text-3xl transform -rotate-3">🎓</div>
                <div>
                    <h1 class="text-2xl md:text-3xl font-black text-[#0a192f] tracking-tight">Intern Dashboard</h1>
                    <p class="text-slate-500 text-sm font-medium">Your personal learning & workspace</p>
                </div>
            </div>

            <?php if ($registration):
                $r = $registration;
                $batch_display = (isset($r['batch_number']) && $r['batch_number'] !== null && $r['batch_number'] !== '') ? 'Batch ' . (int)$r['batch_number'] : '—';
            ?>
                <div class="space-y-6">
                    <?php
                    $reg_date = isset($r['reg_date']) ? $r['reg_date'] : null;
                    $valid_till = $reg_date ? date('M j, Y', strtotime($reg_date . ' +30 days')) : '—';
                    ?>
                    <div id="internProfileCard" class="intern-profile-card-capture bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6 flex flex-col md:flex-row items-center gap-6">
                        <div class="w-20 h-20 rounded-full bg-[#005af5]/20 border-2 border-[#005af5]/50 flex items-center justify-center text-2xl font-bold text-[#005af5] overflow-hidden flex-shrink-0 relative">
                            <?php
                            $id_photo = trim($r['photo_path'] ?? '');
                            $id_photo_url = $id_photo ? htmlspecialchars($id_photo, ENT_QUOTES, 'UTF-8') : '';
                            $id_initial = strtoupper(substr($r['full_name'] ?? '?', 0, 1));
                            if ($id_photo_url): ?>
                            <img src="<?php echo $id_photo_url; ?>" alt="" class="w-full h-full object-cover intern-card-photo" onerror="this.style.display='none'; var f=document.getElementById('internDashPhotoFallback'); if(f) f.style.display='flex';">
                            <span id="internDashPhotoFallback" class="absolute inset-0 rounded-full bg-[#005af5]/20 flex items-center justify-center text-2xl font-bold text-[#005af5]" style="display:none;"><?php echo $id_initial; ?></span>
                            <?php else: ?>
                            <span><?php echo $id_initial; ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="flex-1 text-center md:text-left">
                            <p class="text-slate-500 font-bold text-sm uppercase tracking-wide mb-1">Sports Science Engine</p>
                            <h2 class="text-xl font-bold text-[#0a192f]"><?php echo htmlspecialchars($r['full_name'] ?? '—'); ?></h2>
                            <p class="text-[#005af5] font-medium mt-1"><?php echo htmlspecialchars($batch_display); ?></p>
                            <p class="text-slate-500 text-sm mt-1"><?php echo htmlspecialchars($r['batch_code'] ?? '—'); ?> · Registered <?php echo $reg_date ? date('M j, Y', strtotime($reg_date)) : '—'; ?></p>
                            <p class="text-slate-500 text-xs mt-1">Valid till <?php echo $valid_till; ?> (30 days from registration)</p>
                            <div id="profileCardButtons" class="flex flex-wrap gap-2 mt-3">
                                <a href="intern_edit_profile.php" class="inline-block px-4 py-2 bg-gray-600 hover:bg-gray-500 text-white text-sm font-medium rounded-lg transition">Edit profile</a>
                                <button type="button" id="downloadProfileCardBtn" class="inline-block px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition">Download card</button>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
                            <h3 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Personal Details</h3>
                            <dl class="space-y-3 text-sm">
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Date of Birth</dt><dd class="text-[#0a192f]"><?php echo !empty($r['dob']) ? date('M j, Y', strtotime($r['dob'])) : '&#8212;'; ?></dd></div>
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Gender</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['gender'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Phone</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['phone'] ?? '&#8212;'); ?></dd></div>
                                <div id="personalDetailsMore" class="hidden space-y-3">
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Email</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['email'] ?? '—'); ?></dd></div>
                                    <div class="border-b border-white/50 pb-2">
                                        <dt class="text-slate-500 mb-1">Address</dt>
                                        <dd class="text-[#0a192f]"><?php echo nl2br(htmlspecialchars($r['address'] ?? '—')); ?></dd>
                                        <?php if (!empty($r['state']) || !empty($r['postal_code'])): ?>
                                        <dd class="text-slate-500 text-xs mt-1"><?php echo htmlspecialchars(trim(($r['state'] ?? '') . ' ' . ($r['postal_code'] ?? ''))); ?></dd>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($r['aadhaar_number'])): $aad = preg_replace('/\D/', '', $r['aadhaar_number']); ?>
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Aadhaar</dt><dd class="text-[#0a192f]">XXXX XXXX <?php echo htmlspecialchars(substr($aad, -4)); ?></dd></div>
                                    <?php endif; ?>
                                </div>
                            </dl>
                            <button type="button" id="personalDetailsToggle" class="mt-2 text-[#005af5] hover:text-yellow-300 text-sm font-medium transition">Show more</button>
                        </div>

                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
                            <h3 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Academic &amp; Internship</h3>
                            <dl class="space-y-3 text-sm">
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">College</dt><dd class="text-[#0a192f] text-right"><?php echo htmlspecialchars($r['college'] ?? '&#8212;'); ?></dd></div>
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Course</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['course_type'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Degree Year</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['degree_year'] ?? '—'); ?></dd></div>
                                <div id="academicDetailsMore" class="hidden space-y-3">
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Batch</dt><dd class="text-[#005af5] font-medium"><?php echo htmlspecialchars($batch_display); ?></dd></div>
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Batch code</dt><dd class="text-[#0a192f] font-mono text-xs"><?php echo htmlspecialchars($r['batch_code'] ?? '&#8212;'); ?></dd></div>
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Mode of Payment</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['payment_mode'] ?? '—'); ?></dd></div>
                                    <?php if (!empty($r['utr_no']) && ($r['payment_mode'] ?? '') === 'Online payment'): ?>
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">UTR No.</dt><dd class="text-[#0a192f] font-mono"><?php echo htmlspecialchars($r['utr_no']); ?></dd></div>
                                    <?php endif; ?>
                                    <div class="pt-2 border-t border-white/50">
                                        <dt class="text-slate-500 mb-2">Internship Coordinator</dt>
                                        <dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['coord_name'] ?? '—'); ?></dd>
                                        <?php if (!empty($r['coord_phone']) || !empty($r['coord_email'])): ?>
                                        <dd class="text-slate-500 text-xs mt-1"><?php echo htmlspecialchars($r['coord_phone'] ?? ''); ?> <?php echo !empty($r['coord_phone']) && !empty($r['coord_email']) ? '&middot;' : ''; ?> <?php echo htmlspecialchars($r['coord_email'] ?? ''); ?></dd>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </dl>
                            <button type="button" id="academicDetailsToggle" class="mt-2 text-[#005af5] hover:text-yellow-300 text-sm font-medium transition">Show more</button>
                        </div>
                    </div>

                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
                        <h3 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Documents</h3>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between items-center"><dt class="text-slate-500">Photo</dt><dd class="text-[#0a192f] flex items-center gap-2"><?php
                            if (!empty($r['photo_path'])) {
                                $id_pv = htmlspecialchars($r['photo_path'], ENT_QUOTES);
                                $id_pv_initial = htmlspecialchars(strtoupper(substr($r['full_name'] ?? '?', 0, 1)));
                                echo "<a href='" . $id_pv . "' target='_blank' class='flex items-center gap-2'><span class='relative w-12 h-12 rounded-full bg-slate-50 border border-slate-300 overflow-hidden flex-shrink-0'><img src='" . $id_pv . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; var s=this.nextElementSibling; if(s) s.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-slate-50 flex items-center justify-center text-lg font-bold text-slate-500' style='display:none'>" . $id_pv_initial . "</span></span><span>" . htmlspecialchars(basename($r['photo_path'])) . "</span></a>";
                            } else {
                                echo '—';
                            }
                            ?></dd></div>
                            <?php
                            $id_card_path = trim($r['id_card_path'] ?? '');
                            if (!empty($id_card_path)):
                            ?>
                            <div class="flex justify-between items-center border-t border-white/50 pt-2"><dt class="text-slate-500">ID Card</dt><dd class="text-[#0a192f] flex items-center gap-2">
                                <a href="<?php echo htmlspecialchars($id_card_path); ?>" download class="inline-flex items-center gap-1 px-3 py-1.5 bg-[#005af5]/30 hover:bg-[#005af5]/50 text-[#005af5] rounded-lg text-sm font-medium transition">Download ID card</a>
                            </dd></div>
                            <?php endif; ?>
                            <div class="flex justify-between border-t border-white/50 pt-2"><dt class="text-slate-500">NOC</dt><dd class="text-[#0a192f]"><?php echo !empty($r['noc_path']) ? basename($r['noc_path']) : (!empty($r['noc_brought']) ? 'Brought along' : '—'); ?></dd></div>
                        </dl>
                        <div class="mt-4 pt-4 border-t border-white/50">
                            <a href="intern_upload_documents.php" class="inline-flex items-center gap-2 px-4 py-2.5 bg-[#005af5] hover:bg-blue-700 text-gray-900 font-medium rounded-lg transition text-sm">📄 Upload Documents</a>
                        </div>
                    </div>
                </div>
        <?php else: ?>
        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8 text-center text-slate-500">
            <p>Your registration details could not be loaded. Please contact the Front Desk.</p>
        </div>
        <?php endif; ?>
            </div>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var btn = document.getElementById('downloadProfileCardBtn');
    var card = document.getElementById('internProfileCard');
    var buttonsWrap = document.getElementById('profileCardButtons');
    if (!btn || !card || !buttonsWrap) return;

    function stripEffectsOnClone(doc, hidePhotos) {
        var root = doc.getElementById('internProfileCard');
        if (!root) return;
        root.querySelectorAll('*').forEach(function (el) {
            if (el.style) {
                el.style.backdropFilter = 'none';
                el.style.webkitBackdropFilter = 'none';
            }
        });
        if (root.style) {
            root.style.backgroundColor = 'rgba(255,255,255,0.98)';
            root.style.backdropFilter = 'none';
            root.style.webkitBackdropFilter = 'none';
        }
        if (hidePhotos) {
            root.querySelectorAll('img').forEach(function (img) {
                img.style.display = 'none';
                img.removeAttribute('src');
            });
        }
    }

    function captureCard(hidePhotos) {
        return window.html2canvas(card, {
            scale: 2,
            useCORS: !hidePhotos,
            allowTaint: hidePhotos,
            logging: false,
            backgroundColor: '#f8fafc',
            scrollX: 0,
            scrollY: 0,
            onclone: function (doc) {
                stripEffectsOnClone(doc, hidePhotos);
            }
        });
    }

    /**
     * Resolves when a file save/share path ran; rejects if the canvas cannot be exported
     * (e.g. tainted) so callers can retry capture without photos.
     * Does not touch the button state — runCapture restores UI only on success or final failure.
     */
    function triggerDownload(canvas) {
        return new Promise(function (resolve, reject) {
            function saveBlob(blob) {
                var url = URL.createObjectURL(blob);
                var link = document.createElement('a');
                link.download = 'intern-profile-card.png';
                link.href = url;
                link.style.display = 'none';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                setTimeout(function () {
                    URL.revokeObjectURL(url);
                    resolve();
                }, 400);
            }
            function tryShareThenBlob(blob) {
                try {
                    if (navigator.share && typeof File !== 'undefined' && navigator.canShare) {
                        var file = new File([blob], 'intern-profile-card.png', { type: 'image/png' });
                        if (navigator.canShare({ files: [file] })) {
                            navigator.share({
                                files: [file],
                                title: 'Intern profile card',
                                text: 'Save or share your intern profile card'
                            }).then(function () {
                                resolve();
                            }).catch(function () {
                                saveBlob(blob);
                            });
                            return;
                        }
                    }
                } catch (e) {
                    console.warn('Share API unavailable:', e);
                }
                saveBlob(blob);
            }
            try {
                var dataUrl = canvas.toDataURL('image/png');
                var a = document.createElement('a');
                a.download = 'intern-profile-card.png';
                a.href = dataUrl;
                a.style.display = 'none';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                resolve();
                return;
            } catch (e) {
                console.warn('toDataURL failed (often tainted canvas):', e);
            }
            if (!canvas.toBlob) {
                reject(new Error('Canvas cannot be exported'));
                return;
            }
            canvas.toBlob(function (blob) {
                if (!blob) {
                    reject(new Error('Empty image blob'));
                    return;
                }
                tryShareThenBlob(blob);
            }, 'image/png', 1);
        });
    }

    btn.addEventListener('click', function () {
        if (typeof window.html2canvas !== 'function') {
            alert('Card download needs the image library. Check your connection, disable ad-blockers for this site, then refresh.');
            return;
        }
        btn.disabled = true;
        btn.textContent = 'Generating…';
        var origDisplay = buttonsWrap.style.display;
        buttonsWrap.style.display = 'none';

        function finishRestore() {
            buttonsWrap.style.display = origDisplay || '';
            btn.disabled = false;
            btn.textContent = 'Download card';
        }

        function runCapture(hidePhotos) {
            return captureCard(hidePhotos).then(function (canvas) {
                if (!canvas || canvas.width < 2) {
                    throw new Error('Empty canvas');
                }
                return triggerDownload(canvas);
            }).then(function () {
                finishRestore();
            });
        }

        runCapture(false)
            .catch(function (err1) {
                console.warn('html2canvas or export with photo failed, retrying without image:', err1);
                return runCapture(true);
            })
            .catch(function (err2) {
                console.error(err2);
                finishRestore();
                alert('Could not generate the card image. If this keeps happening, try another browser or contact support.');
            });
    });
});

// Show more / Show less for Personal Details and Academic & Internship
(function() {
    var personalMore = document.getElementById('personalDetailsMore');
    var personalBtn = document.getElementById('personalDetailsToggle');
    var academicMore = document.getElementById('academicDetailsMore');
    var academicBtn = document.getElementById('academicDetailsToggle');
    if (personalMore && personalBtn) {
        personalBtn.addEventListener('click', function() {
            var isHidden = personalMore.classList.contains('hidden');
            personalMore.classList.toggle('hidden', !isHidden);
            personalBtn.textContent = isHidden ? 'Show less' : 'Show more';
        });
    }
    if (academicMore && academicBtn) {
        academicBtn.addEventListener('click', function() {
            var isHidden = academicMore.classList.contains('hidden');
            academicMore.classList.toggle('hidden', !isHidden);
            academicBtn.textContent = isHidden ? 'Show less' : 'Show more';
        });
    }
})();
</script>
</body>
</html>




