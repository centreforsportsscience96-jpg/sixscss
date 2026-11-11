<?php
require_once __DIR__ . '/db.php';
/**
 * Global IT Support Header
 * Usage:
 * $it_header_title = 'My Title';
 * $it_header_subtitle = 'My subtitle';
 * include __DIR__ . '/includes/it_header.php';
 */
$header_title = $it_header_title ?? 'System Analytics & Overview';
$header_subtitle = $it_header_subtitle ?? 'IT Support Console';

$current_user_name = trim($_SESSION['login_username'] ?? $_SESSION['username'] ?? 'User');
$current_user_photo = '';
if (!empty($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    global $conn;
    $local_conn = null;
    $active_conn = null;
    
    try {
        if (isset($conn) && $conn instanceof mysqli) {
            try {
                if (@$conn->ping()) {
                    $active_conn = $conn;
                }
            } catch (\Throwable $e) {}
        }
        
        if (!$active_conn) {
            $local_conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
            if ($local_conn && !$local_conn->connect_error) {
                $active_conn = $local_conn;
            }
        }
        
        if ($active_conn) {
            $prof = @$active_conn->query("SHOW TABLES LIKE 'user_profiles'");
            if ($prof && $prof->num_rows > 0) {
                $st = @$active_conn->prepare("SELECT full_name, photo_path FROM user_profiles WHERE user_id = ? LIMIT 1");
                if ($st) {
                    $st->bind_param("i", $uid);
                    $st->execute();
                    $r = $st->get_result();
                    if ($r && $row = $r->fetch_assoc()) {
                        if (!empty(trim($row['full_name'] ?? '')))
                            $current_user_name = trim($row['full_name']);
                        if (!empty(trim($row['photo_path'] ?? '')))
                            $current_user_photo = trim($row['photo_path']);
                    }
                    $st->close();
                }
            }
            if ($current_user_name === '' || strpos($current_user_name, '@') !== false || $current_user_name === 'User') {
                $st = @$active_conn->prepare("SELECT full_name, username FROM users WHERE id = ? LIMIT 1");
                if ($st) {
                    $st->bind_param("i", $uid);
                    $st->execute();
                    $r = $st->get_result();
                    if ($r && $row = $r->fetch_assoc()) {
                        $nm = trim($row['full_name'] ?? '');
                        if ($nm === '') $nm = trim($row['username'] ?? '');
                        if ($nm !== '') $current_user_name = $nm;
                    }
                    $st->close();
                }
            }
        }
    } catch (\Throwable $e) {
        // Fallback silently
    } finally {
        if ($local_conn) {
            @$local_conn->close();
        }
    }
}
?>
<header class="bg-white/90 backdrop-blur-md border-b border-slate-200 z-30 px-6 md:px-8 py-4 md:py-6 sticky top-0">
    <div class="max-w-7xl mx-auto flex flex-wrap justify-between items-center gap-4 w-full">
        <div class="flex items-center gap-4">
            <button id="mobile-menu-btn" class="md:hidden text-slate-500 hover:text-blue-600 focus:outline-none flex-shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
            </button>
            <div>
                <h1 class="text-xl md:text-2xl font-black text-slate-900 tracking-tight"><?php echo htmlspecialchars($header_title); ?></h1>
                <?php if (!empty($header_subtitle)): ?>
                <p class="text-xs md:text-sm font-medium text-slate-500 mt-1"><?php echo htmlspecialchars($header_subtitle); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <div class="flex items-center gap-3 md:gap-4 ml-auto">
            <?php if (!empty($it_header_extra)): ?>
                <div class="flex flex-wrap gap-2 items-center border-r border-slate-200 pr-4 mr-1">
                    <?php echo $it_header_extra; ?>
                </div>
            <?php endif; ?>
            
            <!-- Display Logged in User -->
            <div class="flex items-center gap-3">
                <div class="hidden sm:block text-right">
                    <p class="text-sm font-bold text-slate-800"><?php echo htmlspecialchars($current_user_name); ?></p>
                    <p class="text-[10px] uppercase font-bold text-slate-500 tracking-widest"><?php
                        $hdr_role = function_exists('rbac_session_effective_role') ? rbac_session_effective_role() : (string)($_SESSION['role'] ?? 'IT Support');
                        echo htmlspecialchars($hdr_role !== '' ? $hdr_role : 'IT Support');

                    ?></p>
                </div>
                
                <?php if ($current_user_photo !== ''): ?>
                    <div class="w-10 h-10 rounded-full bg-white border-2 border-white shadow-sm overflow-hidden flex-shrink-0">
                        <img src="<?php echo htmlspecialchars($current_user_photo, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                    </div>
                <?php else: ?>
                    <div class="w-10 h-10 rounded-full bg-blue-600 border-2 border-white shadow-sm flex items-center justify-center text-sm font-black text-white flex-shrink-0">
                        <?php echo htmlspecialchars(strtoupper(substr($current_user_name, 0, 1))); ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Notification Bell -->
            <div class="relative ml-2 text-left">
                <button type="button" id="notificationBell" class="p-2.5 bg-slate-100 rounded-xl text-slate-500 hover:text-[#005af5] hover:bg-blue-50 transition relative" aria-label="Notifications">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 8a6 6 0 10-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                        <path d="M13.73 21a2 2 0 01-3.46 0"/>
                    </svg>
                    <span id="notificationBadge" class="absolute -top-1 -right-1 min-w-[20px] h-[20px] px-1 flex items-center justify-center text-[10px] font-bold text-white bg-red-500 rounded-full hidden">0</span>
                </button>

                <!-- Notification Dropdown UI -->
                <div id="notificationPanel" class="hidden absolute right-0 top-full mt-2 w-[320px] sm:w-[360px] max-h-[420px] bg-white/95 backdrop-blur-2xl border border-slate-200 rounded-xl shadow-xl z-50 flex flex-col overflow-hidden text-left">
                    <div class="p-4 border-b border-slate-200 flex items-center justify-between">
                        <p class="text-sm font-bold text-[#0a192f]">Notifications</p>
                        <button type="button" id="notificationPanelClose" class="p-1 text-slate-500 hover:text-[#0a192f]">✕</button>
                    </div>
                    <div id="notificationList" class="flex-1 overflow-y-auto p-2 space-y-2 min-h-[120px]">
                        <p id="notificationLoading" class="text-slate-500 text-sm py-4 text-center">Loading…</p>
                        <p id="notificationEmpty" class="text-slate-500 text-sm py-4 text-center hidden">No notifications</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>
<script>
    // Notifications UI Header Global Script
    (function() {
        var bell = document.getElementById('notificationBell');
        var badge = document.getElementById('notificationBadge');
        var panel = document.getElementById('notificationPanel');
        var listEl = document.getElementById('notificationList');
        var loadingEl = document.getElementById('notificationLoading');
        var emptyEl = document.getElementById('notificationEmpty');
        var closeBtn = document.getElementById('notificationPanelClose');
        if (!bell || !badge || !panel || !listEl || !loadingEl || !emptyEl) return;

        var cachedMessages = [];
        var fetchTimeout = null;

        function markRead(messageId, source, onDone) {
            var form = new FormData();
            form.append('message_id', messageId);
            form.append('source', source || 'system');
            var xhr = new XMLHttpRequest();
            xhr.open('POST', 'api_mark_message_read.php');
            xhr.onload = function() { if (onDone) onDone(); };
            xhr.onerror = function() { if (onDone) onDone(); };
            xhr.send(form);
        }

        function renderList() {
            if (loadingEl) loadingEl.classList.add('hidden');
            listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });

            if (!cachedMessages || cachedMessages.length === 0) {
                emptyEl.classList.remove('hidden');
                return;
            }
            emptyEl.classList.add('hidden');

            cachedMessages.forEach(function(msg) {
                var isUnread = !msg.read_at;
                var src = msg.source || 'system';
                var div = document.createElement('div');
                div.className = 'notif-item p-3 rounded-lg border text-left ' + (isUnread ? 'bg-blue-50 border-blue-200' : 'bg-white border-slate-200');
                div.setAttribute('data-id', msg.id);
                div.setAttribute('data-source', src);

                var bodyShort = (msg.body || '').replace(/</g, '&lt;').substring(0, 120) + (msg.body && msg.body.length > 120 ? '…' : '');
                var bodyFull = (msg.body || '').replace(/</g, '&lt;').replace(/\n/g, '<br>');
                var readBtnHtml = isUnread
                    ? '<button type="button" class="notif-read-btn mt-2 px-3 py-1 rounded-lg bg-[#005af5] text-white text-xs font-bold hover:bg-blue-700">Read</button>'
                    : '';

                div.innerHTML =
                    '<p class="font-medium text-[#0a192f] text-sm leading-tight mb-1">' + (msg.subject || 'No subject').replace(/</g, '&lt;') + '</p>' +
                    '<p class="notif-body-short text-slate-500 text-xs">' + bodyShort + '</p>' +
                    '<p class="notif-body-full text-slate-500 text-xs hidden whitespace-pre-wrap mt-1">' + bodyFull + '</p>' +
                    '<p class="text-slate-400 text-[10px] mt-2">' + (msg.sender_name || '').replace(/</g, '&lt;') + ' · ' + (msg.created_at || '').replace(/</g, '&lt;') + '</p>' +
                    readBtnHtml;

                div.style.cursor = 'pointer';
                div.addEventListener('click', function(ev) {
                    if (ev.target && ev.target.classList && ev.target.classList.contains('notif-read-btn')) return;
                    var shortP = div.querySelector('.notif-body-short');
                    var fullP = div.querySelector('.notif-body-full');
                    if (shortP && fullP) {
                        if (fullP.classList.contains('hidden')) {
                            shortP.classList.add('hidden');
                            fullP.classList.remove('hidden');
                        } else {
                            shortP.classList.remove('hidden');
                            fullP.classList.add('hidden');
                        }
                    }
                });

                var readBtn = div.querySelector('.notif-read-btn');
                if (readBtn) {
                    readBtn.addEventListener('click', function(ev) {
                        ev.stopPropagation();
                        markRead(msg.id, src, function() {
                            fetchNotifications();
                        });
                    });
                }

                listEl.appendChild(div);
            });
        }

        function fetchNotifications() {
            clearTimeout(fetchTimeout); // prevent double fetches
            if (loadingEl && cachedMessages.length === 0) loadingEl.classList.remove('hidden');
            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'api_get_notifications.php');
            xhr.onload = function() {
                if (xhr.status !== 200) return;
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (!data.ok) return;
                    cachedMessages = data.messages || [];
                    var unread = data.unread_count || 0;
                    if (unread > 0) {
                        badge.textContent = unread > 99 ? '99+' : String(unread);
                        badge.classList.remove('hidden');
                    } else {
                        badge.classList.add('hidden');
                    }
                    if(!panel.classList.contains('hidden')) {
                        renderList(); // Only re-render if panel is open visually
                    }

                    // Trigger native browser desktop notifications for new unread messages
                    if ('Notification' in window) {
                        var seenIds = {};
                        try {
                            seenIds = JSON.parse(localStorage.getItem('seen_desktop_notifs') || '{}');
                        } catch (e) {}
                        var updated = false;
                        cachedMessages.forEach(function(msg) {
                            if (!msg.read_at) {
                                var key = String(msg.id);
                                if (!seenIds[key]) {
                                    seenIds[key] = true;
                                    updated = true;
                                    if (Notification.permission === 'granted') {
                                        new Notification(msg.subject || 'New Notification', { body: msg.body || '' });
                                    }
                                }
                            }
                        });
                        if (updated) {
                            localStorage.setItem('seen_desktop_notifs', JSON.stringify(seenIds));
                        }
                    }
                } catch (e) {}
                fetchTimeout = setTimeout(fetchNotifications, 30000);
            };
            xhr.send();
        }

        function markAllNotificationsRead(done) {
            var x = new XMLHttpRequest();
            x.open('POST', 'api_mark_all_notifications_read.php');
            x.onload = function() { if (done) done(); };
            x.onerror = function() { if (done) done(); };
            x.send();
        }
        bell.addEventListener('click', function(e) {
            e.stopPropagation();
            if (panel.classList.contains('hidden')) {
                markAllNotificationsRead(function() {
                    panel.classList.remove('hidden');
                    fetchNotifications();
                });
            } else {
                panel.classList.add('hidden');
            }
        });
        if (closeBtn) closeBtn.addEventListener('click', function() { panel.classList.add('hidden'); });

        document.addEventListener('click', function(e) {
            if (!panel || panel.classList.contains('hidden')) return;
            if (!panel.contains(e.target) && !bell.contains(e.target)) panel.classList.add('hidden');
        });

        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission().catch(function() {});
        }

        // initial fetch without popup open
        fetchNotifications();
    })();
</script>
