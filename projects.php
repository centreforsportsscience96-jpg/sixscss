<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

// Access Control
if (!isset($_SESSION['is_logged_in']) || (!rbac_has_centre_head_dashboard() && !rbac_user_is_specialist_equivalent() && !rbac_session_has_it_console_access())) {
    header('Location: login.html');
    exit;
}

// Database Connection
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}
$conn->set_charset("utf8mb4");

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$user_role = (string) ($_SESSION['role'] ?? '');
$is_centre_head = rbac_has_centre_head_dashboard();
$is_it_support = rbac_session_has_it_console_access();

// Check if user is HOD (This might be based on users.is_hod)
$is_hod = false;
$check_hod = $conn->prepare("SELECT is_hod FROM users WHERE id = ?");
$check_hod->bind_param("i", $user_id);
$check_hod->execute();
$has_hod = $check_hod->get_result()->fetch_assoc();
if ($has_hod && $has_hod['is_hod'])
    $is_hod = true;
$check_hod->close();

// Fetch active role and department
$user_dept_id = 0;
$dq = $conn->prepare("SELECT department_id FROM users WHERE id = ?");
$dq->bind_param("i", $user_id);
$dq->execute();
$dr = $dq->get_result()->fetch_assoc();
if ($dr)
    $user_dept_id = (int) $dr['department_id'];
$dq->close();

$page_title = 'Projects & Workflow';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> — Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: #f8fafc;
        }

        .workflow-step {
            position: relative;
            flex: 1;
            text-align: center;
            padding: 1rem 0.5rem;
        }

        .workflow-step::after {
            content: '';
            position: absolute;
            top: 50%;
            right: -50%;
            width: 100%;
            height: 2px;
            background: #e2e8f0;
            z-index: 1;
            transform: translateY(-50%);
        }

        .workflow-step:last-child::after {
            display: none;
        }

        .workflow-step-icon {
            position: relative;
            width: 2rem;
            height: 2rem;
            border-radius: 99px;
            background: #fff;
            border: 2px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 0.5rem;
            z-index: 2;
            font-weight: 800;
            font-size: 0.75rem;
            transition: all 0.3s;
        }

        .workflow-step.active .workflow-step-icon {
            background: #3b82f6;
            border-color: #3b82f6;
            color: #fff;
            box-shadow: 0 0 15px rgba(59, 130, 246, 0.4);
        }

        .workflow-step.completed .workflow-step-icon {
            background: #10b981;
            border-color: #10b981;
            color: #fff;
        }

        .workflow-step.completed::after {
            background: #10b981;
        }

        .workflow-step-label {
            font-size: 0.65rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #94a3b8;
        }

        .workflow-step.active .workflow-step-label {
            color: #3b82f6;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeIn 0.3s ease-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .glass-card {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-radius: 1.5rem;
        }

        .btn-premium {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            transition: all 0.2s;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        }

        .btn-premium:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.3);
        }
    </style>
</head>

<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php
    $nav_active = 'projects';
    if ($is_it_support) {
        $it_nav_active = 'projects';
        include __DIR__ . '/includes/it_sidebar.php';
    } elseif ($is_centre_head) {
        include __DIR__ . '/includes/centre_head_context_sidebar.php';
    } else {
        // Specialists and HODs use the same sidebar
        include __DIR__ . '/includes/specialist_sidebar.php';
    }
    ?>

    <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <header
            class="h-[100px] min-h-[100px] bg-white/90 backdrop-blur-2xl shadow-sm border-b border-white/50 z-10 relative px-6 flex justify-between items-center shrink-0">
            <div class="flex items-center gap-4">
                <div>
                    <h1 class="text-2xl font-black text-[#0a192f] tracking-tight leading-tight">Project Coordination</h1>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Multi-Stage Workflow Management</p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <div id="project-selector-container" class="hidden">
                    <select id="global-project-select"
                        class="bg-white border border-slate-200 rounded-xl px-4 py-2 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500 transition-all shadow-sm">
                        <option value="">-- Select Project --</option>
                    </select>
                </div>
                <div class="relative group">
                    <input type="text" id="bridge-search-input" placeholder="Start Testing (ID)..."
                        class="w-48 px-4 py-2 bg-slate-100 border border-transparent rounded-xl text-xs font-bold outline-none focus:bg-white focus:ring-2 focus:ring-blue-500 transition-all">
                    <button onclick="searchTestee()"
                        class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-blue-600">🔍</button>
                </div>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 space-y-8">
            <!-- Workflow Progress Bar -->
            <section id="workflow-nav" class="hidden glass-card p-6 shadow-sm border border-slate-200">
                <div class="max-w-4xl mx-auto">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-[10px] font-black uppercase text-slate-400 tracking-widest">Project Lifecycle
                            Phase</span>
                        <span id="lifecycle-badge"
                            class="px-2 py-0.5 rounded bg-blue-100 text-blue-600 text-[9px] font-black uppercase">Draft</span>
                    </div>
                    <div class="flex items-center justify-between relative">
                        <div class="absolute top-4 left-0 right-0 h-1 bg-slate-100 -z-0">
                            <div id="status-progress-fill" class="h-full bg-blue-500 transition-all duration-700"
                                style="width: 0%"></div>
                        </div>
                        <div class="workflow-step" data-status="Draft">
                            <div class="workflow-step-icon">1</div>
                            <div class="workflow-step-label">Initialization</div>
                        </div>
                        <div class="workflow-step" data-status="Pending HOD">
                            <div class="workflow-step-icon">2</div>
                            <div class="workflow-step-label">HOD Setup</div>
                        </div>
                        <div class="workflow-step" data-status="Awaiting Lead Refinement">
                            <div class="workflow-step-icon">3</div>
                            <div class="workflow-step-label">Lead Refinement</div>
                        </div>
                        <div class="workflow-step" data-status="Awaiting Centre Head Approval">
                            <div class="workflow-step-icon">4</div>
                            <div class="workflow-step-label">Centre Head</div>
                        </div>
                        <div class="workflow-step" data-status="Verified">
                            <div class="workflow-step-icon">5</div>
                            <div class="workflow-step-label">Verified</div>
                        </div>
                        <div class="workflow-step" data-status="Live">
                            <div class="workflow-step-icon">6</div>
                            <div class="workflow-step-label">Go-Live</div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Role-Based Tabs -->
            <div class="flex flex-wrap gap-2" id="nav-tabs">
                <?php if ($is_centre_head || $is_it_support): ?>
                    <button onclick="switchTab('manage')" id="tab-btn-manage"
                        class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">Manage
                        Projects</button>
                <?php endif; ?>

                <?php if ($is_centre_head || $is_it_support): ?>
                    <button onclick="switchTab('importer')" id="tab-btn-importer"
                        class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">CSV
                        Importer</button>
                <?php endif; ?>

                <button onclick="switchTab('coordination')" id="tab-btn-coordination"
                    class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">Coordination</button>

                <button onclick="switchTab('project-library')" id="tab-btn-project-library"
                    class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">Project
                    Library</button>

                <button onclick="switchTab('setup')" id="tab-btn-setup"
                    class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all <?php echo ($is_hod || $is_it_support || $is_centre_head || rbac_user_is_specialist_equivalent()) ? '' : 'hidden'; ?>">Parameter
                    Setup</button>

                <button onclick="switchTab('entry')" id="tab-btn-entry"
                    class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">Data
                    Entry</button>
                <button onclick="switchTab('explorer')" id="tab-btn-explorer"
                    class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">Data
                    Explorer</button>

                <?php if ($is_centre_head || rbac_user_is_specialist_equivalent()): ?>
                    <button onclick="switchTab('live-registry')" id="tab-btn-live-registry"
                        class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">Live Registry</button>
                <?php endif; ?>

                <?php if ($is_it_support): ?>
                    <button onclick="switchTab('it-view')" id="tab-btn-it-view"
                        class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">IT
                        View</button>
                <?php endif; ?>
            </div>

            <div id="tab-contents" class="mt-6">
                <!-- Tab: Manage Projects (Centre Head) -->
                <div id="content-manage" class="tab-content">
                    <div class="glass-card p-6 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-6">
                            <h2 class="text-xl font-bold flex items-center gap-2">🛡️ Project Registry</h2>
                            <div class="flex gap-2">
                                <button onclick="openCreateProjectModal()"
                                    class="px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white shadow-md hover:bg-blue-700 transition-all">+
                                    Create New Project</button>
                                <button onclick="switchTab('importer')"
                                    class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 border border-slate-200 hover:bg-slate-200 transition-all">CSV
                                    Loader</button>
                            </div>
                        </div>
                        <div class="overflow-x-auto rounded-xl border border-slate-100">
                            <table class="w-full text-left">
                                <thead
                                    class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                    <tr>
                                        <th class="px-6 py-4">Project</th>
                                        <th class="px-6 py-4">Category</th>
                                        <th class="px-6 py-4">Lead</th>
                                        <th class="px-6 py-4">Workflow Status</th>
                                        <th class="px-6 py-4">Coordination Status</th>
                                        <th class="px-6 py-4 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="registry-table-body" class="divide-y divide-slate-50 text-sm">
                                    <!-- Loaded via JS -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <?php if ($is_centre_head || $is_it_support): ?>
                    <!-- Tab: CSV Importer (Centre Head / IT only) -->
                    <div id="content-importer" class="tab-content">
                        <div class="max-w-2xl mx-auto glass-card p-8 shadow-md border border-slate-200">
                            <div class="mb-8">
                                <h2 class="text-2xl font-black text-slate-800 leading-tight">🚀 CSV Learning Engine</h2>
                                <p class="text-sm text-slate-500 mt-1">Upload a CSV. The system can create a new project or append to an existing project while learning new headers.</p>
                            </div>
                            <form id="importer-form" class="space-y-6">
                                <input type="hidden" name="action" value="upload_csv">

                                <div class="space-y-2">
                                    <label class="text-xs font-bold text-slate-500 uppercase tracking-wider">Project Type</label>
                                    <div class="grid grid-cols-2 gap-4">
                                        <button type="button" onclick="setImporterType('new')" id="btn-import-new"
                                            class="py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all">Create New Project</button>
                                        <button type="button" onclick="setImporterType('existing')" id="btn-import-exist"
                                            class="py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all">Use Existing Project</button>
                                    </div>
                                </div>

                                <div id="import-new-fields" class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-bold text-slate-700 mb-1">Create New Project Name</label>
                                        <input type="text" name="project_name" id="importer-project-name" placeholder="Enter new project name..."
                                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                    </div>
                                </div>

                                <div id="import-exist-fields" class="space-y-4 hidden">
                                    <div>
                                        <label class="block text-sm font-bold text-slate-700 mb-1">Select Existing Project</label>
                                        <select name="project_id" id="importer-project-select" onchange="loadImporterExistingFiles()"
                                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                            <option value="">-- Select Project --</option>
                                        </select>
                                    </div>
                                    <div id="importer-existing-files-container" class="hidden p-4 bg-slate-50 border border-slate-200 rounded-xl">
                                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Existing Files In Project</label>
                                        <ul id="importer-existing-files-list" class="space-y-1.5 text-xs text-slate-600 max-h-40 overflow-y-auto"></ul>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-1">Parameter Category (for new CSV headers)</label>
                                    <select name="parameter_category" id="importer-category-select" onchange="toggleNewCategoryInput()"
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                        <option value="Physical">Physical</option>
                                        <option value="Cognitive">Cognitive</option>
                                        <option value="Nutritional">Nutritional</option>
                                        <option value="__new__">+ Add New Category</option>
                                    </select>
                                </div>

                                <div id="new-category-container" class="hidden">
                                    <label class="block text-sm font-bold text-slate-700 mb-1">New Category Name</label>
                                    <input type="text" name="new_parameter_category" id="new-category-input" placeholder="Type new category..."
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                </div>

                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-1">File Name / Session Name (Optional)</label>
                                    <input type="text" name="file_custom_name" placeholder="e.g., Week 1 Post-Game, Pre-Season Testing..."
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                </div>

                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-1">Attach CSV</label>
                                    <input type="file" name="csv_file" accept=".csv" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500">
                                </div>

                                <button type="submit" id="upload-btn"
                                    class="w-full py-4 btn-premium text-white font-black rounded-xl uppercase tracking-widest text-sm">Start Ingestion</button>
                            </form>
                            <div id="upload-status" class="mt-4 text-sm font-medium hidden"></div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Tab: My Coordination (Project Leads / CH) -->
                <div id="content-coordination" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">🎮 Coordination Console</h2>
                                <p class="text-sm text-slate-500 mt-1">Manage project workflow and initiate stakeholder
                                    reviews.</p>
                            </div>
                            <div id="coord-status-badge"
                                class="px-4 py-2 rounded-full text-[10px] font-black uppercase tracking-widest bg-slate-100 text-slate-500">
                                No project selected</div>
                        </div>

                        <div id="coord-listing" class="">
                            <div class="overflow-x-auto rounded-2xl border border-slate-100">
                                <table class="w-full text-left">
                                    <thead
                                        class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                        <tr>
                                            <th class="px-6 py-4">Project</th>
                                            <th class="px-6 py-4">Workflow Phase</th>
                                            <th class="px-6 py-4">Stakeholders</th>
                                            <th class="px-6 py-4">Operational Status</th>
                                            <th class="px-6 py-4 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="coord-listing-body" class="divide-y divide-slate-50 text-sm">
                                        <tr>
                                            <td colspan="5" class="p-12 text-center text-slate-400 font-bold italic">
                                                Loading coordination registry...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div id="coord-active" class="hidden space-y-12">
                            <div class="flex items-center gap-4 mb-4">
                                <button onclick="exitCoordinationConsole()"
                                    class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 text-[10px] font-black uppercase hover:bg-slate-200 transition-all flex items-center gap-2">←
                                    Back to Projects</button>
                                <div class="h-4 w-px bg-slate-200"></div>
                                <h3 id="active-coord-title"
                                    class="text-sm font-black text-slate-800 uppercase tracking-tight">Project Name
                                    Placeholder</h3>
                            </div>
                            <!-- Coordination Actions -->
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                <div id="card-init-hod"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow">
                                    <span class="text-2xl block mb-4">🧬</span>
                                    <h3 class="font-bold text-slate-800">Stakeholder Review</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-4 leading-relaxed">Initiate a request for
                                        the HOD to define and tag testing parameters for this project.</p>

                                    <div id="hod-assigned-box"
                                        class="mb-4 p-3 bg-blue-50 rounded-xl border border-blue-100 hidden">
                                        <p class="text-[9px] font-black uppercase text-blue-400 tracking-widest">
                                            Assigned HOD</p>
                                        <p id="hod-assigned-name" class="text-xs font-bold text-blue-800">No HOD
                                            assigned</p>
                                    </div>

                                    <div id="hod-selector-group">
                                        <select id="request-dept-select" onchange="updateHODPreview(this.value)"
                                            class="w-full mb-3 px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs outline-none focus:ring-2 focus:ring-blue-500">
                                            <option value="">-- Target Department --</option>
                                        </select>
                                        <div id="hod-preview" class="mb-3 text-[10px] text-slate-500 italic hidden">
                                        </div>
                                        <button onclick="actionInitiateHODReview()"
                                            class="w-full py-2.5 bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-slate-800 transition-all">Initiate
                                            HOD Review</button>
                                    </div>
                                </div>
                                <div id="card-approve"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow hidden">
                                    <span class="text-2xl block mb-4">✅</span>
                                    <h3 class="font-bold text-slate-800">Verification & Approval</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-6 leading-relaxed">Review HOD parameters
                                        and grant final approval to move this project to LIVE status.</p>
                                    <div class="space-y-2">
                                        <button onclick="selectProject(state.activeProjectId, 'setup')"
                                            class="w-full py-2.5 bg-slate-100 text-slate-600 text-[10px] font-black uppercase tracking-widest rounded-lg border border-slate-200 hover:bg-slate-200 transition-all">🔍
                                            Review Parameters</button>
                                        <?php if ($is_it_support || $is_centre_head): ?>
                                            <button onclick="actionITForceLive()"
                                                class="w-full py-2 bg-blue-50 text-blue-600 text-[10px] font-black uppercase tracking-widest rounded-lg border border-blue-100 hover:bg-blue-100 transition-all">⚡
                                                Force Go-Live (Admin)</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div id="card-verified-tools"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow hidden">
                                    <span class="text-2xl block mb-4">🛡️</span>
                                    <h3 class="font-bold text-slate-800">Verified</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-6 leading-relaxed">Centre Head verified the setup.
                                        Now send Go-Live to the Lead. Lead will create/distribute the registration link.</p>
                                    <div class="space-y-2">
                                        <button onclick="actionApproveProject()"
                                            class="w-full py-2.5 bg-green-600 text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-green-700 transition-all">Go Live</button>
                                    </div>
                                </div>
                                <div id="card-live-tools"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow hidden">
                                    <span class="text-2xl block mb-4">🔗</span>
                                    <h3 class="font-bold text-slate-800">Operational Tools</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-4 leading-relaxed">This project is LIVE.
                                        Lead must create & publish the public registration link before athletes can register.</p>
                                    
                                    <div id="live-tools-link-display" class="mb-4"></div>

                                    <button id="lead-create-publish-registration-btn"
                                        onclick="publishLeadRegistrationLink(state.activeProjectId)"
                                        class="w-full py-2.5 bg-green-600 text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-green-700 transition-all hidden">Create & Publish
                                        Registration Link</button>

                                    <button id="lead-copy-registration-btn"
                                        onclick="copyRegistrationLink()"
                                        class="w-full py-2.5 bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-blue-700 transition-all hidden">Copy
                                        Registration Link</button>
                                    <div id="link-copy-success"
                                        class="text-[9px] font-bold text-green-600 mt-2 hidden text-center">✓ Link
                                        copied to clipboard</div>
                                </div>
                            </div>

                            <!-- Recent Registrations Section -->
                            <div class="pt-12 border-t border-slate-100">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-sm font-black text-slate-400 uppercase tracking-widest">Recent
                                        Public Registrations</h3>
                                    <span
                                        class="px-2 py-0.5 rounded bg-blue-100 text-blue-600 text-[9px] font-black uppercase">Live
                                        Bridge</span>
                                </div>
                                <div class="overflow-x-auto rounded-2xl border border-slate-100">
                                    <table class="w-full text-left">
                                        <thead
                                            class="bg-slate-50 text-[9px] font-black uppercase text-slate-400 tracking-widest">
                                            <tr>
                                                <th class="px-6 py-3">Athlete ID</th>
                                                <th class="px-6 py-3">Name</th>
                                                <th class="px-6 py-3">Status</th>
                                                <th class="px-6 py-3 text-right">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="registrations-table-body" class="divide-y divide-slate-50 text-xs">
                                            <tr>
                                                <td colspan="4"
                                                    class="px-6 py-8 text-center text-slate-400 font-bold italic">No
                                                    recent registrations found</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>


                <!-- Tab: Project Library -->
                <div id="content-project-library" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">Project Library</h2>
                                <p class="text-sm text-slate-500 mt-1">Uploaded data projects on one side, centre-head-created testing projects on the other.</p>
                            </div>
                            <span class="px-4 py-2 rounded-full text-[10px] font-black uppercase tracking-widest bg-blue-100 text-blue-700">Ingestion Linked</span>
                        </div>

                        <div class="space-y-8">
                            <div class="grid grid-cols-1 xl:grid-cols-2 gap-8">
                                <div class="rounded-2xl border border-slate-200 overflow-hidden">
                                    <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                                        <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">Uploaded Data Projects</p>
                                        <p class="text-xs text-slate-500 mt-1">Projects already carrying imported files or legacy result data.</p>
                                    </div>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left">
                                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                                <tr>
                                                    <th class="px-6 py-4">Project</th>
                                                    <th class="px-6 py-4">Files</th>
                                                    <th class="px-6 py-4">Data Rows</th>
                                                </tr>
                                            </thead>
                                            <tbody id="project-library-uploaded-body" class="divide-y divide-slate-50 text-sm">
                                                <tr>
                                                    <td colspan="3" class="px-6 py-12 text-center text-slate-400 italic font-bold">Loading uploaded projects...</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="rounded-2xl border border-slate-200 overflow-hidden">
                                    <div class="px-6 py-4 bg-blue-50/70 border-b border-blue-100">
                                        <p class="text-[10px] font-black uppercase tracking-widest text-blue-500">Centre Head Testing Projects</p>
                                        <p class="text-xs text-slate-500 mt-1">Projects created by Centre Head for workflow and parameter setup.</p>
                                    </div>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left">
                                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                                <tr>
                                                    <th class="px-6 py-4">Project</th>
                                                    <th class="px-6 py-4">Assigned HOD</th>
                                                    <th class="px-6 py-4">Data Rows</th>
                                                    <th class="px-6 py-4 text-right">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody id="project-library-workflow-body" class="divide-y divide-slate-50 text-sm">
                                                <tr>
                                                    <td colspan="4" class="px-6 py-12 text-center text-slate-400 italic font-bold">Loading centre-head projects...</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-6">
                                <div class="flex flex-col gap-2 text-slate-500">
                                    <p class="text-sm font-bold text-slate-700">Uploaded project names are listed here without a separate view action.</p>
                                    <p class="text-xs">Open the <b>Data Explorer</b> tab to inspect project files, ingested rows, and IT submissions properly.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab: Parameter Setup (HOD Only) -->
                <div id="content-setup" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">🧬 Parameter Setup Module</h2>
                                <p class="text-sm text-slate-500 mt-1">Define testing schemas and tag demographic fields
                                    for approval.</p>
                            </div>
                        </div>
                        <div id="setup-listing" class="">
                            <div class="overflow-x-auto rounded-2xl border border-slate-100">
                                <table class="w-full text-left">
                                    <thead
                                        class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                        <tr>
                                            <th class="px-6 py-4">Project</th>
                                            <th class="px-6 py-4">Workflow Phase</th>
                                            <th class="px-6 py-4">Stakeholders</th>
                                            <th class="px-6 py-4 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="setup-listing-body" class="divide-y divide-slate-50 text-sm">
                                        <tr>
                                            <td colspan="4" class="p-12 text-center text-slate-400 font-bold italic">
                                                Loading technical registry...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div id="hod-setup-active" class="hidden space-y-8">
                            <div class="flex items-center gap-4 mb-4">
                                <button onclick="exitSetupConsole()"
                                    class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 text-[10px] font-black uppercase hover:bg-slate-200 transition-all flex items-center gap-2">←
                                    Back to Projects</button>
                                <div class="h-4 w-px bg-slate-200"></div>
                                <h3 id="active-setup-title"
                                    class="text-sm font-black text-slate-800 uppercase tracking-tight">Project Name
                                    Placeholder</h3>
                            </div>

                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                                <div class="space-y-4">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Selected Project</p>
                                            <div class="px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-700" id="setup-project-name-display">Awaiting project</div>
                                        </div>
                                        <div>
                                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Project Category</p>
                                            <div class="px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-700" id="setup-project-category-display">General</div>
                                        </div>
                                    </div>
                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                        <div class="flex items-center justify-between gap-3">
                                            <div>
                                                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Selected Parameters</p>
                                            </div>
                                            <div id="setup-selected-pill" class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-black uppercase tracking-widest">0 Selected</div>
                                        </div>
                                    </div>
                                    <div class="rounded-2xl border border-emerald-100 bg-emerald-50/50 p-4">
                                        <div class="flex items-center justify-between mb-3">
                                            <h3 class="text-sm font-black text-emerald-700 uppercase tracking-widest">Category A: Demographics</h3>
                                            <div class="flex items-center gap-2">
                                                <button type="button" onclick="addCustomFieldToBucket(0)" class="px-3 py-1 rounded-lg bg-white border border-emerald-200 text-emerald-700 text-[10px] font-black uppercase tracking-widest hover:bg-emerald-100 transition-all">+ Add Field</button>
                                                <span class="text-[9px] font-black uppercase tracking-widest text-emerald-500">Public</span>
                                            </div>
                                        </div>
                                        <div id="bucket-demo-fields" class="space-y-3"></div>
                                    </div>
                                    <div class="rounded-2xl border border-blue-100 bg-blue-50/50 p-4">
                                        <div class="flex items-center justify-between mb-3">
                                            <h3 class="text-sm font-black text-blue-700 uppercase tracking-widest">Category B: Laboratory / Testing</h3>
                                            <div class="flex items-center gap-2">
                                                <button type="button" onclick="addCustomFieldToBucket(1)" class="px-3 py-1 rounded-lg bg-white border border-blue-200 text-blue-700 text-[10px] font-black uppercase tracking-widest hover:bg-blue-100 transition-all">+ Add Field</button>
                                                <span class="text-[9px] font-black uppercase tracking-widest text-blue-500">Specialist</span>
                                            </div>
                                        </div>
                                        <div id="bucket-testing-fields" class="space-y-3"></div>
                                    </div>
                                    <div id="hod-active-fields" class="space-y-3 hidden">
                                        <!-- Fields will be shown here -->
                                        <div
                                            class="p-8 text-center border-2 border-dashed border-slate-200 rounded-2xl text-slate-400 text-xs font-bold italic">
                                            No parameters mapped yet. Search dictionary to add.
                                        </div>
                                    </div>
                                </div>
                                <div class="space-y-4">
                                    <div class="flex items-center justify-between">
                                        <h3 class="text-sm font-black text-slate-400 uppercase tracking-widest">Available Metrics</h3>
                                        <span class="text-[9px] font-black text-blue-500 animate-pulse">AUTO-DISCOVERED</span>
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Filter by Category</p>
                                            <select id="setup-discovery-category-filter" onchange="setDiscoveryCategoryFilter(this.value)" class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-bold shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                                <option value="all">All Categories</option>
                                                <option value="Physical">Physical</option>
                                                <option value="Cognitive">Cognitive</option>
                                                <option value="Nutrition">Nutrition</option>
                                            </select>
                                        </div>
                                        <div>
                                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Search Metrics</p>
                                            <input type="text" id="setup-discovery-search" oninput="setDiscoverySearch(this.value)" placeholder="Search discovered metrics..." class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-bold shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <button type="button" onclick="toggleAllDisplayedDiscoveries()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 text-[10px] font-black uppercase tracking-widest hover:bg-slate-200 transition-all">Select All</button>
                                        <span id="legacy-discovery-pill" class="px-3 py-1 rounded-full bg-blue-100 text-blue-700 text-[10px] font-black uppercase tracking-widest">Awaiting Project</span>
                                    </div>
                                    <div id="legacy-discovery-list" class="space-y-3 max-h-[30rem] overflow-y-auto pr-1"></div>
                                    <div id="discovery-target-controls" class="hidden grid grid-cols-1 md:grid-cols-[1fr_auto] gap-3">
                                        <select id="discovery-target-bucket" onchange="selectedDiscoveryTargetBucket = Number(this.value)" class="w-full px-4 py-3 bg-white border border-slate-300 rounded-xl text-sm font-bold text-slate-700 shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                            <option value="0">Add selected to Demographics</option>
                                            <option value="1" selected>Add selected to Testing</option>
                                        </select>
                                        <button type="button" onclick="addSelectedDiscoveries()" class="px-4 py-3 rounded-xl bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all">Add Selected</button>
                                    </div>
                                    <div class="relative">
                                        <input type="text" id="dict-search-input" oninput="searchDict(this.value)"
                                            placeholder="Add parameter from dictionary..."
                                            class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-bold shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                        <div id="dict-results"
                                            class="absolute left-0 right-0 mt-2 bg-white border border-slate-200 rounded-xl shadow-xl z-20 hidden overflow-hidden divide-y divide-slate-50">
                                            <!-- Results via JS -->
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-[1fr_auto] gap-3">
                                        <select id="dict-target-bucket" class="w-full px-4 py-3 bg-white border border-slate-300 rounded-xl text-sm font-bold text-slate-700 shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                            <option value="0">Add to Demographics</option>
                                            <option value="1">Add to Testing</option>
                                        </select>
                                        <button type="button" onclick="addSelectedDictionaryParam()" class="px-4 py-3 rounded-xl bg-slate-800 text-white text-[10px] font-black uppercase tracking-widest hover:bg-slate-900 transition-all">Add Parameter</button>
                                    </div>
                                    <div class="p-4 bg-slate-50 rounded-xl border border-slate-200">
                                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">
                                            Workflow Rules</p>
                                        <ul class="text-[10px] text-slate-500 space-y-2">
                                            <li>• <b>Demographic (Public)</b>: Field shown on registration link.</li>
                                            <li>• <b>Laboratory (Testing)</b>: Specialist-only manual entry.</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <div class="flex justify-end pt-8 border-t border-slate-100 gap-4">
                                <div id="hod-setup-status" class="text-xs font-bold text-slate-400 flex items-center">
                                </div>
                                <button id="setup-submit-btn" onclick="actionSaveHODParams()"
                                    class="px-8 py-3 btn-premium text-white font-black rounded-xl uppercase tracking-widest text-xs">Submit
                                    Setup</button>
                            </div>
                        </div>
                    </div>
                </div>

                <?php include __DIR__ . '/projects/shared_projects_files/data_entry_tab.php'; ?>

                <div id="content-explorer" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">Project Data Explorer</h2>
                                <p class="text-sm text-slate-500 mt-1">Embedded IT-style explorer for project files, ingested rows, and registrations.</p>
                            </div>
                            <span class="px-4 py-2 rounded-full text-[10px] font-black uppercase tracking-widest bg-blue-100 text-blue-700">In Projects Module</span>
                        </div>

                        <div class="mb-8 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select Project</label>
                                <select id="explorer-project-select" onchange="loadExplorerFiles(); loadExplorerKPIs();" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- Choose a Project --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select Category</label>
                                <select id="explorer-category-select" onchange="loadExplorerFiles(); loadProjectData(); loadExplorerKPIs();" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- All Categories --</option>
                                    <option value="Physical">Physical</option>
                                    <option value="Cognitive">Cognitive</option>
                                    <option value="Nutritional">Nutrition</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select File</label>
                                <select id="explorer-file-select" onchange="loadProjectData(); loadExplorerKPIs();" disabled class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none disabled:opacity-50">
                                    <option value="">-- Choose Project First --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Search Athlete (Name or ID)</label>
                                <input type="text" id="explorer-search" oninput="filterExplorerTable()" placeholder="e.g. Name / ID" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
                            <div class="bg-blue-50/50 border border-blue-100 rounded-xl p-5">
                                <p class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-1">Total Athletes</p>
                                <p id="kpi-athletes" class="text-3xl font-black text-slate-800">0</p>
                            </div>
                            <div class="bg-purple-50/50 border border-purple-100 rounded-xl p-5">
                                <p class="text-xs font-bold text-purple-600 uppercase tracking-wider mb-1">Total Sessions</p>
                                <p id="kpi-files" class="text-3xl font-black text-slate-800">0</p>
                            </div>
                            <div class="bg-emerald-50/50 border border-emerald-100 rounded-xl p-5">
                                <p class="text-xs font-bold text-emerald-600 uppercase tracking-wider mb-1">Total Data Points</p>
                                <p id="kpi-rows" class="text-3xl font-black text-slate-800">0</p>
                            </div>
                        </div>

                        <div class="mb-4 flex justify-end">
                            <button onclick="clearExplorer()" class="text-xs font-bold text-red-500 bg-red-50 px-3 py-1.5 rounded-lg hover:bg-red-100 transition-colors border border-red-200 shadow-sm">Close / Reset Viewer</button>
                        </div>

                        <div id="explorer-toolbar" class="mb-4 hidden flex items-center justify-between gap-3 flex-wrap">
                            <p id="explorer-summary" class="text-xs font-semibold text-slate-500"></p>
                            <div class="flex items-center gap-2">
                                <button type="button" id="explorer-prev-btn" onclick="changeExplorerPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-50" disabled>Previous</button>
                                <span id="explorer-page-indicator" class="text-xs font-bold text-slate-500">Page 1</span>
                                <button type="button" id="explorer-next-btn" onclick="changeExplorerPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-50" disabled>Next</button>
                            </div>
                        </div>

                        <div id="explorer-table-container" class="overflow-x-auto border border-slate-100 rounded-xl hidden">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead id="explorer-thead" class="bg-slate-50 text-slate-600 uppercase tracking-wider text-[10px] font-black"></thead>
                                <tbody id="explorer-tbody" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                        <div id="explorer-empty" class="text-center py-20 text-slate-400 hidden">
                            <p>No results found for this project.</p>
                        </div>

                        <div class="mt-8 border-t border-slate-100 pt-8">
                            <h3 class="text-base font-bold text-[#0a192f] mb-3">Testee Submissions (IT View)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Project</label>
                                    <select id="it-testee-project-select" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg">
                                        <option value="">-- Select Project --</option>
                                    </select>
                                </div>
                                <div class="flex items-end gap-2">
                                    <button type="button" onclick="loadTesteeSubmissions()" class="px-4 py-2 rounded-lg bg-slate-700 hover:bg-slate-800 text-white font-bold text-xs">View Submissions</button>
                                    <button type="button" onclick="exportTesteeSubmissions()" id="it-export-testees-btn" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs disabled:opacity-50" disabled>Export CSV</button>
                                </div>
                                <div class="flex items-end">
                                    <span id="it-testee-summary" class="text-xs text-slate-500"></span>
                                </div>
                            </div>
                            <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white">
                                <table class="w-full text-sm">
                                    <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider">
                                        <tr>
                                            <th class="p-3 text-left">Unique ID</th>
                                            <th class="p-3 text-left">Name</th>
                                            <th class="p-3 text-left">Phone</th>
                                            <th class="p-3 text-left">Email</th>
                                            <th class="p-3 text-left">Submitted</th>
                                        </tr>
                                    </thead>
                                    <tbody id="it-testee-submissions-body">
                                        <tr><td colspan="5" class="p-4 text-slate-400">Select a project to view submissions.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab: IT View (Superuser) -->
                <div id="content-it-view" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">🛠️ Administrative IT View</h2>
                                <p class="text-sm text-slate-500 mt-1">Force-management of projects and master database
                                    synchronization.</p>
                            </div>
                            <div class="flex gap-2">
                                <button onclick="loadMasterITDataset()"
                                    class="px-4 py-2 bg-slate-100 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 transition-all">🔄
                                    Refresh Dataset</button>
                                <button onclick="exportMasterCSV()"
                                    class="px-4 py-2 bg-green-600 rounded-xl text-xs font-bold text-white shadow-md hover:bg-green-700 transition-all">📊
                                    Export CSV</button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 xl:grid-cols-3 gap-8">
                            <div class="xl:col-span-2 overflow-x-auto rounded-2xl border border-slate-100">
                                <table class="w-full text-left">
                                    <thead
                                        class="bg-slate-50 text-[9px] font-black uppercase text-slate-400 tracking-widest">
                                        <tr>
                                            <th class="px-6 py-3">Project</th>
                                            <th class="px-6 py-3">Athlete ID</th>
                                            <th class="px-6 py-3">Name</th>
                                            <th class="px-6 py-3">JSON Snapshot</th>
                                            <th class="px-6 py-3 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="it-master-body" class="divide-y divide-slate-50 text-xs">
                                        <tr>
                                            <td colspan="5"
                                                class="px-6 py-12 text-center text-slate-400 italic font-bold">Loading
                                                master database...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="space-y-6">
                                <div class="p-6 bg-slate-50 rounded-2xl border border-slate-200">
                                    <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4">
                                        Workflow Override</h3>
                                    <div class="space-y-3">
                                        <button onclick="actionITForceLive()"
                                            class="w-full py-3 bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest rounded-xl hover:bg-blue-700 transition-all shadow-md">⚡
                                            Force Project Live</button>
                                        <button onclick="actionITWipeData()"
                                            class="w-full py-3 bg-red-50 text-red-600 border border-red-100 text-[10px] font-black uppercase tracking-widest rounded-xl hover:bg-red-100 transition-all">🗑️
                                            Wipe Results Data</button>
                                    </div>
                                </div>
                                <div class="p-6 bg-slate-50 rounded-2xl border border-slate-200">
                                    <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4">Meta
                                        Management</h3>
                                    <p class="text-[10px] text-slate-500 mb-4">Direct mapping of the Parameters
                                        Dictionary. Use caution when editing live projects.</p>
                                    <button onclick="switchTab('setup')"
                                        class="w-full py-3 bg-white border border-slate-200 text-slate-600 text-[10px] font-black uppercase tracking-widest rounded-xl hover:bg-slate-50 transition-all">Open
                                        HOD Mapper</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab: Live Registry (Custom Lead View) -->
                <div id="content-live-registry" class="tab-content hidden">
                    <div class="glass-card p-6 shadow-sm border border-slate-200">
                        <div class="mb-6">
                            <h2 class="text-xl font-bold flex items-center gap-2">🌐 Live Project Links</h2>
                            <p class="text-[10px] font-black uppercase text-slate-400 tracking-widest mt-1">Direct registration links for active studies</p>
                        </div>
                        
                        <div class="overflow-x-auto rounded-xl border border-slate-100">
                            <table class="w-full text-left">
                                <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                    <tr>
                                        <th class="px-6 py-4">Project Name</th>
                                        <th class="px-6 py-4">Status</th>
                                        <th class="px-6 py-4">Registration Link</th>
                                        <th class="px-6 py-4 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="live-registry-body" class="divide-y divide-slate-50 text-sm font-semibold text-slate-700">
                                    <tr id="live-registry-empty">
                                        <td colspan="4" class="px-6 py-12 text-center text-slate-400 italic font-bold">No live projects available for your role.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Bridge Workspace Modal -->
    <div id="bridgeModal"
        class="fixed inset-0 z-50 hidden flex items-center justify-center bg-slate-900/60 backdrop-blur-md">
        <div
            class="bg-white rounded-[2rem] w-full max-w-5xl h-[85vh] flex flex-col shadow-2xl overflow-hidden border border-white/20">
            <header class="p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                <div class="flex items-center gap-3">
                    <div
                        class="w-10 h-10 rounded-full bg-blue-600 flex items-center justify-center text-white font-bold">
                        🧬</div>
                    <div>
                        <h3 class="text-lg font-black text-slate-800 tracking-tight" id="bridge-modal-title">Laboratory
                            Data Bridge</h3>
                        <p class="text-[10px] font-black uppercase tracking-widest text-slate-400"
                            id="bridge-modal-subtitle">Athlete ID: PROJ-...</p>
                    </div>
                </div>
                <button onclick="closeBridgeModal()"
                    class="w-8 h-8 rounded-full hover:bg-slate-200 flex items-center justify-center transition-all">✕</button>
            </header>

            <div class="flex-1 overflow-hidden flex">
                <!-- Left Panel: Demographic Preview -->
                <div class="w-1/3 border-r border-slate-100 p-8 overflow-y-auto bg-slate-50/30">
                    <div class="flex items-center justify-between mb-6">
                        <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest">Demographic Profile</h4>
                        <button onclick="toggleDemographicEdit()" id="btn-edit-demo"
                            class="text-[10px] font-bold text-blue-600 hover:underline">Edit Fields</button>
                    </div>
                    <div id="bridge-demographic-container" class="space-y-6">
                        <!-- Loaded dynamically -->
                    </div>
                </div>

                <!-- Right Panel: Testing Parameters -->
                <div class="flex-1 p-8 overflow-y-auto">
                    <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-6">Laboratory testing
                        metrics</h4>
                    <form id="bridge-testing-form" class="grid grid-cols-2 gap-6">
                        <!-- Loaded dynamically -->
                    </form>
                </div>
            </div>

            <footer class="p-6 border-t border-slate-100 bg-slate-50/50 flex justify-end gap-3">
                <button onclick="closeBridgeModal()"
                    class="px-6 py-2.5 text-xs font-bold text-slate-400 hover:text-slate-600">Discard Session</button>
                <button onclick="submitBridgeTest()" id="btn-submit-bridge"
                    class="px-8 py-2.5 btn-premium text-white text-[10px] font-black uppercase tracking-widest rounded-xl">Submit
                    Test Results</button>
            </footer>
        </div>
    </div>

    <!-- Create Project Modal -->
    <div id="createProjectModal"
        class="fixed inset-0 z-[60] hidden flex items-center justify-center bg-slate-900/40 backdrop-blur-sm">
        <div class="bg-white rounded-[2rem] w-full max-w-xl shadow-2xl overflow-hidden border border-slate-100">
            <header class="p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                <div class="flex items-center gap-3">
                    <div
                        class="w-10 h-10 rounded-full bg-blue-600 flex items-center justify-center text-white font-bold">
                        ➕</div>
                    <h3 class="text-lg font-black text-slate-800 tracking-tight">Initialize New Project</h3>
                </div>
                <button onclick="closeCreateProjectModal()" class="text-slate-400 hover:text-slate-600">✕</button>
            </header>
            <div class="p-8 space-y-6">
                <div>
                    <label class="block text-xs font-black text-slate-400 uppercase tracking-widest mb-2">Project
                        Identity</label>
                    <input type="text" id="new-proj-name" placeholder="Project Title"
                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                </div>
                <div>
                    <label class="block text-xs font-black text-slate-400 uppercase tracking-widest mb-2">Brief
                        Description</label>
                    <textarea id="new-proj-desc" placeholder="Objectives & Scope..."
                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-600 outline-none focus:ring-2 focus:ring-blue-500 transition-all h-24"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label
                            class="block text-xs font-black text-slate-400 uppercase tracking-widest mb-2">Category</label>
                        <select id="new-proj-cat"
                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 outline-none">
                            <option value="Physical">Physical</option>
                            <option value="Nutritional">Nutritional</option>
                            <option value="Cognitive">Cognitive</option>
                            <option value="General" selected>General</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-black text-slate-400 uppercase tracking-widest mb-2">Initial
                            Status</label>
                        <div
                            class="px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-400 uppercase italic">
                            Draft (Locked)</div>
                    </div>
                </div>
                <div class="border-t border-slate-100 pt-6">
                    <label class="block text-xs font-black text-slate-400 uppercase tracking-widest mb-4">Stakeholder
                        Assignment</label>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-[9px] font-black text-slate-400 uppercase mb-2">Technical HOD</p>
                            <select id="new-proj-hod"
                                class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-[10px] font-bold outline-none"></select>
                        </div>
                        <div>
                            <p class="text-[9px] font-black text-slate-400 uppercase mb-2">Project Lead</p>
                            <select id="new-proj-lead"
                                class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-[10px] font-bold outline-none"></select>
                        </div>
                    </div>
                </div>
            </div>
            <footer class="p-6 bg-slate-50/50 border-t border-slate-100 flex justify-end gap-3">
                <button onclick="closeCreateProjectModal()"
                    class="px-6 py-2.5 text-xs font-bold text-slate-400 hover:text-slate-600">Cancel</button>
                <button onclick="submitCreateProject()"
                    class="px-8 py-2.5 bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest rounded-xl shadow-lg shadow-blue-200">Initialize
                    Project</button>
            </footer>
        </div>
    </div>


    <script>
        // State Management
        const state = {
            userId: <?php echo $user_id; ?>,
            role: '<?php echo $user_role; ?>',
            isCH: <?php echo $is_centre_head ? 'true' : 'false'; ?>,
            isSpecialist: <?php echo rbac_user_is_specialist_equivalent() ? 'true' : 'false'; ?>,
            isHOD: <?php echo $is_hod ? 'true' : 'false'; ?>,
            isIT: <?php echo $is_it_support ? 'true' : 'false'; ?>,
            deptId: <?php echo $user_dept_id; ?>,
            projects: [],
            activeProjectId: null,
            activeProject: null,
            // Server-driven edit permission for the Parameter Setup UI.
            // This avoids mismatches between "HOD" flags and actual workflow permissions.
            setupCanEdit: false,
            importerType: 'new'
        };
        let currentEntryParams = [];
        let testerFields = [];
        let testerResultsCache = [];
        let testerTesteesCache = [];
        let testerSelectedTestee = null;
        let testerDemographicFields = [];

        // Initialize UI
        document.addEventListener('DOMContentLoaded', () => {
            loadProjects();
            loadDepartments();
            loadSpecialists();
            loadAthletes();

            // Set initial tab based on role
            if (state.isCH || state.isIT) switchTab('manage');
            else if (state.isHOD || state.isSpecialist) switchTab('coordination');
            else switchTab('entry');

            // Form listeners
            const importerForm = document.getElementById('importer-form');
            if (importerForm) {
                importerForm.onsubmit = handleUpload;
                setImporterType('new');
                loadImporterCategories();
            }

            document.getElementById('global-project-select').onchange = (e) => {
                selectProject(parseInt(e.target.value));
            };
        });

        function switchTab(tabId) {
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(b => {
                b.classList.remove('bg-blue-100', 'text-blue-600', 'font-bold');
                b.classList.add('bg-white', 'text-slate-500');
            });

            const btn = document.getElementById('tab-btn-' + tabId);
            const content = document.getElementById('content-' + tabId);
            if (content) content.classList.add('active');
            if (btn) {
                btn.classList.add('bg-blue-100', 'text-blue-600', 'font-bold');
                btn.classList.remove('bg-white', 'text-slate-500');
            }

            if (tabId === 'explorer') loadExplorer();
            if (tabId === 'it-view') loadMasterITDataset();
            if (tabId === 'manage') loadProjects();
            if (tabId === 'project-library') renderProjectLibrary();
            if (tabId === 'live-registry') renderLiveRegistry();
            if (tabId === 'coordination') {
                if (!state.activeProjectId) {
                    renderCoordinationListing();
                }
            }
            if (tabId === 'entry') {
                syncEntryProjectOptions();
                const entryProject = (document.getElementById('entry-project-select') || {}).value || '';
                const testerProject = (document.getElementById('tester-project-select') || {}).value || '';
                if (entryProject) {
                    loadProjectForm();
                    loadEntryFiles();
                }
                if (testerProject) {
                    onTesterProjectChange();
                }
            }
            if (tabId === 'setup') {
                // Do NOT call selectProject() here; selectProject() already switches tabs
                // and loads HOD parameter state. Calling it again creates a loop and floods
                // the API, leading to resource/fetch errors and disabled inputs.
                if (!state.activeProjectId) renderSetupListing();
            }
        }

        async function loadProjects() {
            const registry = document.getElementById('registry-table-body');
            if (!registry) return;

            try {
                const r = await fetch('api_dynamic_handler.php?action=get_manage_projects_registry');
                const d = await r.json();
                if (d.ok) {
                    state.projects = d.projects;
                    updateProjectDropdowns();
                    syncExplorerProjectOptions();
                    syncTesteeProjectOptions();
                    syncEntryProjectOptions();
                    renderProjectsTable(d.projects);

                    // Automatically render the active tab view if it depends on project data
                    const activeTab = document.querySelector('.tab-content.active')?.id.replace('content-', '');
                    if (activeTab === 'coordination' && !state.activeProjectId) {
                        renderCoordinationListing();
                    }
                    if (activeTab === 'project-library') {
                        renderProjectLibrary();
                    }
                    if (activeTab === 'setup' && !state.activeProjectId) {
                        renderSetupListing();
                    }
                    if (activeTab === 'explorer') {
                        loadExplorer();
                    }
                    if (activeTab === 'entry') {
                        const entryProject = (document.getElementById('entry-project-select') || {}).value || '';
                        const testerProject = (document.getElementById('tester-project-select') || {}).value || '';
                        if (entryProject) {
                            loadProjectForm();
                            loadEntryFiles();
                        }
                        if (testerProject) {
                            onTesterProjectChange();
                        }
                    }

                } else {
                    console.error('API Error:', d.message);
                    alert('Registry Diagnostic: ' + (d.message || 'Unknown Server Error'));
                }
            } catch (e) {
                console.error('Load projects failed', e);
                alert('Connection Diagnostic: Failed to fetch registry rows. Please check console.');
            }
        }

        function renderProjectsTable(data) {
            const registry = document.getElementById('registry-table-body');
            if (!registry) return;

            const rows = (state.isCH || state.isIT)
                ? (data || []).filter(p => Number(p.lead_id || 0) > 0)
                : (data || []);

            if (!rows || rows.length === 0) {
                registry.innerHTML = '<tr><td colspan="6" class="p-8 text-center text-slate-400 font-bold italic">No projects found. Use "+ Create New Project" to begin.</td></tr>';
                return;
            }

            registry.innerHTML = rows.map(p => {
                const isMyLead = p.lead_id == state.userId;
                const isMyHOD = p.assigned_hod_id == state.userId;
                const statusCls = p.status === 'Published' ? 'bg-green-100 text-green-700' : 'bg-orange-100 text-orange-700';

                // Coordination Status Highlighting
                let coordStatusHtml = `<span class="text-xs font-bold text-slate-600">${p.coordination_status || 'Draft'}</span>`;
                if (isMyHOD && p.coordination_status === 'Pending HOD') {
                    coordStatusHtml = `<span class="px-2 py-1 rounded bg-red-100 text-red-600 text-[10px] font-black animate-pulse">AWAITING SETUP</span>`;
                }

                const createdDate = p.created_at ? new Date(p.created_at).toLocaleDateString() : 'N/A';

                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-[#1e293b]">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">Created by: ${p.creator_name || 'Admin'} • ${createdDate}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-blue-50 text-blue-600 text-[10px] font-black uppercase">${p.Category}</span></td>
                        <td class="px-6 py-4">
                             ${p.lead_name
                        ? `<span class="text-xs font-semibold text-slate-700 flex items-center gap-1">👤 ${p.lead_name} ${isMyLead ? '<span class="text-[8px] bg-indigo-100 text-indigo-600 px-1 rounded">My Project</span>' : ''}</span>`
                        : '<span class="text-slate-300 text-[10px]">Unassigned</span>'
                    }
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded-full text-[9px] font-black uppercase tracking-wider ${statusCls}">${p.status}</span></td>
                        <td class="px-6 py-4">${coordStatusHtml}</td>
                        <td class="px-6 py-4 text-right">
                                <button onclick="selectProject(${p.ProjectID})" class="px-3 py-1.5 rounded-lg bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest transition-all">Coordinate</button>
                                <button onclick="selectProject(${p.ProjectID}, 'explorer')" class="px-3 py-1.5 rounded-lg bg-blue-50 text-blue-600 text-[10px] font-black uppercase tracking-widest transition-all">Explore</button>


                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderCoordinationListing() {
            const body = document.getElementById('coord-listing-body');
            if (!body) return;

            document.getElementById('coord-listing').classList.remove('hidden');
            document.getElementById('coord-active').classList.add('hidden');
            document.getElementById('coord-status-badge').textContent = 'Project Registry';

            if (state.projects.length === 0) {
                body.innerHTML = '<tr><td colspan="5" class="p-12 text-center text-slate-400 font-bold italic">No projects available for coordination.</td></tr>';
                return;
            }

            const filtered = state.projects;

            body.innerHTML = filtered.map(p => {
                const isMyLead = p.lead_id == state.userId;
                const isMyHOD = p.assigned_hod_id == state.userId;
                const phase = p.coordination_status || 'Initialization';

                let phaseCls = 'bg-slate-100 text-slate-500';
                if (phase === 'Live') phaseCls = 'bg-green-100 text-green-700';
                else if (phase === 'Pending HOD') phaseCls = 'bg-orange-100 text-orange-700';
                else if (phase === 'Pending PM') phaseCls = 'bg-blue-100 text-blue-700';

                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-1 rounded text-[10px] font-black uppercase tracking-wider ${phaseCls}">${phase}</span>
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold text-slate-600">HOD: ${p.hod_name || 'Unassigned'}</span>
                                <span class="text-[10px] font-semibold text-slate-600">Lead: ${p.lead_name || 'Unassigned'}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase ${p.status === 'Published' ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-50 text-slate-400'}">${p.status}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="flex justify-end gap-2">
                                ${isMyHOD && phase === 'Pending HOD' ?
                        `<button onclick="selectProject(${p.ProjectID}, 'setup')" class="px-3 py-1.5 rounded-lg bg-amber-500 text-white text-[10px] font-black uppercase tracking-widest hover:bg-amber-600 transition-all">Choose Parameters</button>` : ''
                    }
                                <button onclick="selectProject(${p.ProjectID})" class="px-3 py-1.5 rounded-lg bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest hover:bg-slate-800 transition-all">
                                    ${(state.isCH || state.isIT || isMyLead) ? 'Manage Workflow' : 'View Status'}
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function exitCoordinationConsole() {
            state.activeProjectId = null;
            state.activeProject = null;
            renderCoordinationListing();

            // Hide secondary UI markers
            document.getElementById('workflow-nav')?.classList.add('hidden');
            document.getElementById('project-selector-container')?.classList.add('hidden');
        }

        function selectProjectDropdown(id) {
            const gps = document.getElementById('global-project-select');
            if (gps) {
                gps.value = id;
                gps.dispatchEvent(new Event('change'));
            }
        }

        function renderSetupListing() {
            const body = document.getElementById('setup-listing-body');
            if (!body) return;

            document.getElementById('setup-listing').classList.remove('hidden');
            document.getElementById('hod-setup-active').classList.add('hidden');

            if (state.projects.length === 0) {
                body.innerHTML = '<tr><td colspan="4" class="p-12 text-center text-slate-400 font-bold italic">No projects available for technical setup.</td></tr>';
                return;
            }

            const filtered = state.projects;

            body.innerHTML = filtered.map(p => {
                const phase = p.coordination_status || 'Initialization';
                const isMyPending = p.assigned_hod_id == state.userId && phase === 'Pending HOD';

                let phaseCls = 'bg-slate-100 text-slate-500';
                if (phase === 'Live') phaseCls = 'bg-green-100 text-green-700';
                else if (phase === 'Pending HOD') phaseCls = 'bg-amber-100 text-amber-700';
                else if (phase === 'Pending PM') phaseCls = 'bg-blue-100 text-blue-700';

                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-1 rounded text-[10px] font-black uppercase tracking-wider ${phaseCls}">${phase}</span>
                            ${isMyPending ? '<span class="ml-2 px-1.5 py-0.5 rounded bg-red-100 text-red-600 text-[8px] font-black animate-pulse">ACTION REQUIRED</span>' : ''}
                        </td>
                        <td class="px-6 py-4">
                             <div class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold text-slate-600">HOD: ${p.hod_name || 'Unassigned'}</span>
                                <span class="text-[10px] font-semibold text-slate-600">Lead: ${p.lead_name || 'Unassigned'}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="flex justify-end gap-2">
                                <button onclick="selectProject(${p.ProjectID}, 'setup')" class="px-3 py-1.5 rounded-lg bg-amber-500 text-white text-[10px] font-black uppercase tracking-widest hover:bg-amber-600 transition-all">
                                    ${phase === 'Pending HOD' ? 'Setup Parameters' : 'View Mapping'}
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function exitSetupConsole() {
            state.activeProjectId = null;
            state.activeProject = null;
            state.setupCanEdit = false;
            renderSetupListing();

            // Hide secondary UI markers
            document.getElementById('workflow-nav')?.classList.add('hidden');
            document.getElementById('project-selector-container')?.classList.add('hidden');
        }

        function updateProjectDropdowns() {
            const selects = ['importer-project-select', 'global-project-select'];
            const visibleProjects = visibleProjectsForCurrentView();
            selects.forEach(id => {
                const s = document.getElementById(id);
                if (!s) return;
                const val = s.value;
                s.innerHTML = '<option value="">-- Choose Project --</option>' +
                    visibleProjects.map(p => `<option value="${p.ProjectID}" ${p.ProjectID == val ? 'selected' : ''}>${p.ProjectName}</option>`).join('');
            });
        }

        async function selectProject(id, targetTab = 'coordination') {
            state.activeProjectId = id;
            state.activeProject = state.projects.find(p => p.ProjectID == id);

            if (!state.activeProject) {
                console.warn('Project not found in registry:', id);
                return;
            }

            // Show secondary UI
            document.getElementById('workflow-nav')?.classList.remove('hidden');
            document.getElementById('project-selector-container')?.classList.remove('hidden');
            const gps = document.getElementById('global-project-select');
            if (gps) gps.value = id;

            updateWorkflowBar(state.activeProject.coordination_status || 'Draft');

            // UI Toggle logic for tabs
            if (targetTab === 'coordination') {
                document.getElementById('coord-listing')?.classList.add('hidden');
                document.getElementById('coord-active')?.classList.remove('hidden');
                document.getElementById('active-coord-title').textContent = state.activeProject.ProjectName;
            } else if (targetTab === 'setup') {
                selectedDiscoveryKeys = new Set();
                setupDiscoveryFilter = 'all';
                setupDiscoverySearch = '';
                state.setupCanEdit = false;
                document.getElementById('setup-listing')?.classList.add('hidden');
                document.getElementById('hod-setup-active')?.classList.remove('hidden');
                document.getElementById('active-setup-title').textContent = state.activeProject.ProjectName;
                const filterSelect = document.getElementById('setup-discovery-category-filter');
                const searchInput = document.getElementById('setup-discovery-search');
                if (filterSelect) filterSelect.value = 'all';
                if (searchInput) searchInput.value = '';
                loadHODMappedFields();
            }

            const csb = document.getElementById('coord-status-badge');
            if (csb) csb.textContent = state.activeProject.coordination_status || 'Draft';

            // Toggle setup tab button visibility if needed (though it should mostly stay visible for HODs)
            const setupTabBtn = document.getElementById('tab-btn-setup');
            if (setupTabBtn) {
                const isRelevantHOD = state.isHOD && state.activeProject.assigned_hod_id == state.userId;
                const isProjectLead = state.activeProject.lead_id == state.userId;
                if (!state.isIT && !state.isCH && !isRelevantHOD && !isProjectLead) setupTabBtn.classList.add('hidden');
                else setupTabBtn.classList.remove('hidden');
            }

            // --- ROBUST CARD VISIBILITY LOGIC ---
            const statusRaw = state.activeProject.coordination_status || 'Draft';
            const status = statusRaw.trim().toUpperCase();
            state.isLead = (state.activeProject.lead_id == state.userId);
            const isCH_or_IT = state.isCH || state.isIT;
            const canApprove = isCH_or_IT || state.isLead;

            // HOD Identity Preview
            const hab = document.getElementById('hod-assigned-box');
            const hsg = document.getElementById('hod-selector-group');
            if (state.activeProject.assigned_hod_id && state.activeProject.assigned_hod_id != "0") {
                if (hab) {
                    hab.classList.remove('hidden');
                    document.getElementById('hod-assigned-name').textContent = state.activeProject.hod_name || 'Assigned HOD';
                }
                if (hsg) hsg.classList.add('hidden');
            } else {
                if (hab) hab.classList.add('hidden');
                if (hsg) hsg.classList.remove('hidden');
            }

            // Card Toggle References
            const cInit = document.getElementById('card-init-hod');
            const cApprove = document.getElementById('card-approve');
            const cLive = document.getElementById('card-live-tools');

            // Hide initialize card if we've moved past Draft phase
            if (cInit) {
                const shouldHideInit = (status !== 'DRAFT');
                cInit.classList.toggle('hidden', shouldHideInit);
            }

            // Show approval card for CH/IT/Lead when project is Pending PM
            if (cApprove) {
                const isPendingPM = (status === 'PENDING PM');
                cApprove.classList.toggle('hidden', !canApprove || !isPendingPM);
            }

            // Show live tools for everyone when project is Live
            if (cLive) {
                cLive.classList.toggle('hidden', status !== 'LIVE');
                if (status === 'LIVE') updateLiveProjectUI();
            }

            // --- END ROBUST LOGIC ---

            switchTab(targetTab);
            loadRegistrations(id);
        }

        function updateWorkflowBar(status) {
            const steps = ['Draft', 'Pending HOD', 'Pending PM', 'Live'];
            const curIdx = steps.indexOf(status);
            const progress = (curIdx / (steps.length - 1)) * 100;

            const fill = document.getElementById('status-progress-fill');
            if (fill) fill.style.width = `${progress}%`;

            const badge = document.getElementById('lifecycle-badge');
            if (badge) {
                badge.textContent = status;
                badge.className = `px-2 py-0.5 rounded text-[9px] font-black uppercase ${status === 'Live' ? 'bg-green-100 text-green-600' : 'bg-blue-100 text-blue-600'}`;
            }

            document.querySelectorAll('.workflow-step').forEach((el, idx) => {
                el.classList.remove('active', 'completed');
                if (idx < curIdx) el.classList.add('completed');
                if (idx === curIdx) el.classList.add('active');
            });
        }

        async function loadRegistrations(projectId) {
            const tbody = document.getElementById('registrations-table-body');
            if (!tbody) return;

            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_registrations&projectId=${projectId}`);
                const d = await r.json();
                if (d.ok && d.registrations) {
                    if (d.registrations.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="4" class="px-6 py-8 text-center text-slate-400 font-bold italic">No recent registrations found</td></tr>';
                        return;
                    }
                    tbody.innerHTML = d.registrations.map(reg => `
                        <tr class="hover:bg-slate-50/80 transition-all border-b border-slate-50">
                            <td class="px-6 py-3 font-bold text-slate-800">${reg.unique_testee_id}</td>
                            <td class="px-6 py-3 font-semibold text-slate-600">${reg.full_name}</td>
                            <td class="px-6 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase ${reg.is_completed_test ? 'bg-green-50 text-green-600' : 'bg-amber-50 text-amber-600'}">
                                    ${reg.is_completed_test ? 'Done' : 'Pending Test'}
                                </span>
                            </td>
                            <td class="px-6 py-3 text-right">
                                <button onclick="openBridgeModal('${projectId}', '${reg.unique_testee_id}')" class="text-[10px] font-black text-blue-600 uppercase tracking-widest hover:underline">Start Testing</button>
                            </td>
                        </tr>
                    `).join('');
                }
            } catch (e) { console.error('Load registrations failed', e); }
        }

        function searchTestee() {
            const id = document.getElementById('bridge-search-input').value.trim();
            if (!id || !state.activeProjectId) return alert('Enter an ID and select a project');
            openBridgeModal(state.activeProjectId, id);
        }

        let bridgeState = {
            activeDemo: {},
            testingFields: [],
            registrationId: null,
            isEditingDemo: false
        };

        async function openBridgeModal(projectId, testeeId) {
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_testee_bridge_data&projectId=${projectId}&testeeId=${testeeId}`);
                const d = await r.json();
                if (!d.ok) {
                    if (confirm(d.message + ' \n\nCreate a new athlete record manually instead?')) {
                        switchTab('entry');
                    }
                    return;
                }

                bridgeState.activeDemo = d.demographics;
                bridgeState.testingFields = d.testingFields;
                bridgeState.registrationId = d.registrationId;
                bridgeState.isEditingDemo = false;

                document.getElementById('bridge-modal-subtitle').textContent = `Athlete ID: ${testeeId}`;
                renderBridgeUI();
                document.getElementById('bridgeModal').classList.remove('hidden');
            } catch (e) { alert('Failed to load bridge data'); }
        }

        function renderBridgeUI() {
            const demoContainer = document.getElementById('bridge-demographic-container');
            const testForm = document.getElementById('bridge-testing-form');

            // Render Demographics
            demoContainer.innerHTML = Object.keys(bridgeState.activeDemo).map(key => `
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">${key}</label>
                    ${bridgeState.isEditingDemo ?
                    `<input type="text" data-key="${key}" value="${bridgeState.activeDemo[key] || ''}" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500 transition-all">` :
                    `<p class="text-sm font-bold text-slate-700 break-words">${bridgeState.activeDemo[key] || '—'}</p>`
                }
                </div>
            `).join('');

            // Render Testing Form
            testForm.innerHTML = bridgeState.testingFields.map(f => `
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700">${f.field_label}${f.is_mandatory ? ' *' : ''}</label>
                    <input type="${f.field_type === 'number' ? 'number' : 'text'}" 
                           name="field_${f.id}" 
                           data-label="${f.field_label}"
                           class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all text-sm font-semibold"
                           ${f.is_mandatory ? 'required' : ''}>
                </div>
            `).join('');

            document.getElementById('btn-edit-demo').textContent = bridgeState.isEditingDemo ? 'Save View' : 'Edit Fields';
        }

        function toggleDemographicEdit() {
            if (bridgeState.isEditingDemo) {
                // Save values from inputs back to state
                const inputs = document.querySelectorAll('#bridge-demographic-container input');
                inputs.forEach(i => {
                    bridgeState.activeDemo[i.dataset.key] = i.value;
                });
            }
            bridgeState.isEditingDemo = !bridgeState.isEditingDemo;
            renderBridgeUI();
        }

        async function submitBridgeTest() {
            const form = document.getElementById('bridge-testing-form');
            if (!form.reportValidity()) return;

            const labData = {};
            new FormData(form).forEach((value, key) => {
                const input = form.querySelector(`[name="${key}"]`);
                labData[input.dataset.label] = value;
            });

            const btn = document.getElementById('btn-submit-bridge');
            btn.disabled = true;
            btn.textContent = 'Bridging Data...';

            try {
                const fd = new FormData();
                fd.append('action', 'submit_bridge_test');
                fd.append('projectId', state.activeProjectId);
                fd.append('registrationId', bridgeState.registrationId);
                fd.append('demographics_json', JSON.stringify(bridgeState.activeDemo));
                fd.append('testing_json', JSON.stringify(labData));

                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
                const d = await r.json();

                if (d.ok) {
                    alert('Bridge Successful! Record synced to Live Study.');
                    closeBridgeModal();
                    loadRegistrations(state.activeProjectId);
                } else {
                    alert(d.message);
                }
            } catch (e) { alert('Submission error'); }
            finally {
                btn.disabled = false;
                btn.textContent = 'Submit Test Results';
            }
        }

        function closeBridgeModal() {
            document.getElementById('bridgeModal').classList.add('hidden');
        }

        async function actionInitiateHODReview() {
            const deptId = document.getElementById('request-dept-select').value;
            if (!deptId) return alert('Select a department');

            // First get the HOD for this dept
            const hr = await fetch('api_dynamic_handler.php?action=get_hod_for_department&deptId=' + deptId);
            const hd = await hr.json();
            if (!hd.ok) return alert(hd.message);

            if (!confirm(`Initiate review with ${hd.hod.name}?`)) return;

            const formData = new FormData();
            formData.append('action', 'initiate_hod_review');
            formData.append('projectId', state.activeProjectId);
            formData.append('hodId', hd.hod.id);

            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: formData });
            const d = await r.json();
            alert(d.message);
            if (d.ok) loadProjects().then(() => selectProject(state.activeProjectId));
        }

        async function updateHODPreview(deptId) {
            const preview = document.getElementById('hod-preview');
            if (!deptId) { preview.classList.add('hidden'); return; }
            const r = await fetch('api_dynamic_handler.php?action=get_hod_for_department&deptId=' + deptId);
            const d = await r.json();
            preview.classList.remove('hidden');
            preview.textContent = d.ok ? `Identified HOD: ${d.hod.name}` : `⚠️ ${d.message}`;
        }

        // HOD Parameter Mapper Logic
        let hodMappedFieldsLegacy = [];

        async function searchDict(q) {
            const resBox = document.getElementById('dict-results');
            if (q.length < 2) { resBox.classList.add('hidden'); return; }
            const r = await fetch('api_dynamic_handler.php?action=search_parameters_dict&q=' + encodeURIComponent(q));
            const d = await r.json();
            if (d.ok && d.results.length > 0) {
                resBox.classList.remove('hidden');
                resBox.innerHTML = d.results.map(p => `
                    <div onclick="addParamToMap('${p.name}')" class="px-4 py-2 hover:bg-blue-50 cursor-pointer flex justify-between items-center group">
                        <span class="text-xs font-bold text-slate-700">${p.name}</span>
                        <span class="text-[9px] font-black uppercase text-slate-400 group-hover:text-blue-500">${p.Category}</span>
                    </div>
                `).join('');
            } else {
                resBox.classList.add('hidden');
            }
        }

        function addParamToMap(name) {
            document.getElementById('dict-results').classList.add('hidden');
            document.getElementById('dict-search-input').value = '';
            if (hodMappedFields.some(f => (f.field_label || f.label) === name)) return;
            hodMappedFields.push({ field_label: name, type: 'text', is_mandatory: 0, is_demographic: 0 });
            renderHODFields();
        }

        function renderHODFields() {
            const container = document.getElementById('hod-active-fields');
            if (!container) return;
            if (hodMappedFields.length === 0) {
                container.innerHTML = '<div class="p-8 text-center border-2 border-dashed border-slate-200 rounded-2xl text-slate-400 text-xs font-bold italic">No parameters mapped yet. Search dictionary to add.</div>';
                return;
            }
            const statusRaw = state.activeProject?.coordination_status || 'Draft';
            const status = statusRaw.trim().toUpperCase();
            const isReadOnly = (status === 'PENDING PM' || status === 'LIVE');

            container.innerHTML = hodMappedFields.map((f, i) => {
                const label = (f.field_label && f.field_label !== 'undefined') ? f.field_label : (f.label && f.label !== 'undefined') ? f.label : 'Untitled';
                return `
                    <div class="p-4 bg-white border border-slate-200 rounded-xl shadow-sm flex items-center justify-between gap-4 transition-all hover:border-slate-300">
                        <div class="flex-1">
                            <p class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1">Parameter</p>
                            <p class="text-xs font-bold text-slate-800">${label}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <select onchange="hodMappedFields[${i}].type = this.value" ${isReadOnly ? 'disabled' : ''} class="px-2 py-1 bg-slate-50 border border-slate-200 rounded-lg text-[10px] font-bold outline-none ${isReadOnly ? 'opacity-50 cursor-not-allowed' : ''}">
                                <option value="text" ${f.type === 'text' ? 'selected' : ''}>Text</option>
                                <option value="number" ${f.type === 'number' ? 'selected' : ''}>Number</option>
                            </select>
                            <label class="flex items-center gap-2 px-3 py-1 bg-slate-50 rounded-lg border border-slate-200 cursor-pointer">
                                 <input type="checkbox" ${f.is_demographic ? 'checked' : ''} ${isReadOnly ? 'disabled' : ''} onchange="hodMappedFields[${i}].is_demographic = this.checked ? 1 : 0" class="w-3 h-3">
                                 <span class="text-[9px] font-bold text-slate-500 uppercase">Public</span>
                            </label>
                            ${!isReadOnly ? `
                                <button onclick="hodMappedFields.splice(${i}, 1); renderHODFields();" class="p-2 text-slate-300 hover:text-red-500 hover:bg-red-50 rounded-lg transition-all">🗑️</button>
                            ` : ''}
                        </div>
                    </div>
                `;
            }).join('');

            const searchGroup = document.getElementById('dict-search-input')?.closest('.space-y-4');
            if (searchGroup) {
                searchGroup.classList.toggle('opacity-50', isReadOnly);
                searchGroup.classList.toggle('pointer-events-none', isReadOnly);
            }
        }

        function updateHODFieldType(idx, val) { hodMappedFields[idx].type = val; }

        async function actionSaveHODParams() {
            if (hodMappedFields.length === 0) return alert('Add at least one parameter');
            const btn = event.target;
            btn.disabled = true;
            btn.textContent = 'Saving Metadata...';

            const fd = new FormData();
            fd.append('action', 'save_project_form_fields_bulk');
            fd.append('projectId', state.activeProjectId);
            fd.append('fields_json', JSON.stringify(hodMappedFields));

            try {
                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
                const d = await r.json();
                if (d.ok) {
                    // Update project status to Pending PM
                    const upr = await fetch('api_dynamic_handler.php', {
                        method: 'POST',
                        body: new URLSearchParams({ action: 'submit_hod_params', projectId: state.activeProjectId })
                    });
                    const upd = await upr.json();
                    alert('Parameters saved and submitted for PM verification!');
                    loadProjects().then(() => selectProject(state.activeProjectId));
                } else { alert(d.message); }
            } catch (e) { alert('Save failed'); }
            finally { btn.disabled = false; btn.textContent = 'Submit for Verification'; }
        }

        async function loadHODMappedFields() {
            if (!state.activeProjectId) return;
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_form_fields&projectId=${state.activeProjectId}`);
                const d = await r.json();
                if (d.ok) {
                    hodMappedFields = d.fields || [];
                    renderHODFields();
                }
            } catch (e) {
                console.error('Failed to load fields', e);
                hodMappedFields = [];
                renderHODFields();
            }
        }

        // IT Master View Logic
        async function loadMasterITDataset() {
            const tbody = document.getElementById('it-master-body');
            if (!tbody) return;
            try {
                const r = await fetch('api_dynamic_handler.php?action=get_master_it_dataset');
                const d = await r.json();
                if (d.ok) {
                    tbody.innerHTML = d.dataset.map(row => `
                        <tr class="hover:bg-slate-50 transition-all">
                            <td class="px-6 py-4 font-bold text-slate-800">${row.ProjectName}</td>
                            <td class="px-6 py-4 font-mono text-[10px]">${row.unique_testee_id}</td>
                            <td class="px-6 py-4 font-bold text-slate-600">${row.full_name || 'N/A'}</td>
                            <td class="px-6 py-4"><code class="text-[9px] text-slate-400 bg-slate-50 px-2 py-1 rounded">Metrics Snapshot...</code></td>
                            <td class="px-6 py-4 text-right">
                                <button onclick="selectProjectByIT('${row.unique_testee_id}')" class="text-blue-600 font-bold">Inspect</button>
                            </td>
                        </tr>
                    `).join('');
                }
            } catch (e) { }
        }

        async function actionITForceLive() {
            if (!confirm('BYPASS WORKFLOW: Force this project into LIVE status?')) return;
            const fd = new FormData();
            fd.append('action', 'force_live_project');
            fd.append('projectId', state.activeProjectId);
            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
            const d = await r.json();
            alert(d.message);
            if (d.ok) loadProjects().then(() => selectProject(state.activeProjectId));
        }

        async function actionAssignLead() {
            const userId = document.getElementById('assign-spec-select').value;
            if (!userId) return alert('Select a specialist');

            const fd = new FormData();
            fd.append('action', 'assign_project_lead');
            fd.append('projectId', state.activeProjectId);
            fd.append('userId', userId);
            fd.append('isLead', '1');

            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
            const d = await r.json();
            if (d.ok) {
                alert('Project Lead Assigned!');
                loadProjects();
            } else { alert(d.message); }
        }

        async function actionApproveProject() {
            const formData = new FormData();
            const status = currentWorkflowStatus();
            const actionName = (status === 'Verified')
                ? 'centre_head_go_live_without_publish'
                : 'approve_project_workflow';
            formData.append('action', actionName);
            formData.append('projectId', state.activeProjectId);

            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: formData });
            const d = await r.json();
            alert(d.message);
            if (d.ok) loadProjects().then(() => selectProject(state.activeProjectId));
        }

        function setImporterType(type) {
            if (!state.isCH && !state.isIT) return;
            state.importerType = type;
            const newFields = document.getElementById('import-new-fields');
            const existingFields = document.getElementById('import-exist-fields');
            const newBtn = document.getElementById('btn-import-new');
            const existingBtn = document.getElementById('btn-import-exist');

            if (newFields) newFields.classList.toggle('hidden', type !== 'new');
            if (existingFields) existingFields.classList.toggle('hidden', type !== 'existing');
            if (newBtn) newBtn.className = type === 'new' ? 'py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all' : 'py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all';
            if (existingBtn) existingBtn.className = type === 'existing' ? 'py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all' : 'py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all';

            if (type === 'existing') loadImporterExistingFiles();
        }

        function toggleNewCategoryInput() {
            const categorySelect = document.getElementById('importer-category-select');
            const container = document.getElementById('new-category-container');
            if (!categorySelect || !container) return;
            container.classList.toggle('hidden', categorySelect.value !== '__new__');
        }

        async function loadImporterCategories() {
            const categorySelect = document.getElementById('importer-category-select');
            if (!categorySelect) return;
            try {
                const r = await fetch('api_dynamic_handler.php?action=get_project_categories');
                const d = await r.json();
                if (d.ok && Array.isArray(d.categories) && d.categories.length > 0) {
                    const cleaned = d.categories
                        .map(c => {
                            if (c && typeof c === 'object') {
                                return c.category_name ?? c.category ?? c.name ?? c.value ?? '';
                            }
                            return c;
                        })
                        .map(v => String(v ?? '').trim())
                        .filter(v => v !== '' && v !== '0');

                    const options = [...new Set(cleaned)]
                        .map(c => `<option value="${c.replace(/"/g, '&quot;')}">${c}</option>`)
                        .join('');
                    categorySelect.innerHTML = options + '<option value="__new__">+ Add New Category</option>';
                }
            } catch (e) {
                console.error('Failed to load importer categories', e);
            } finally {
                toggleNewCategoryInput();
            }
        }

        async function loadImporterExistingFiles() {
            const projectSelect = document.getElementById('importer-project-select');
            const wrap = document.getElementById('importer-existing-files-container');
            const list = document.getElementById('importer-existing-files-list');
            if (!projectSelect || !wrap || !list) return;

            const projectId = projectSelect.value;
            if (!projectId) {
                wrap.classList.add('hidden');
                list.innerHTML = '';
                return;
            }

            list.innerHTML = '<li class="text-slate-400 italic">Loading files...</li>';
            wrap.classList.remove('hidden');
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_files&projectId=${encodeURIComponent(projectId)}`);
                const d = await r.json();
                const files = (d.ok && Array.isArray(d.files)) ? d.files : [];
                if (files.length === 0) {
                    list.innerHTML = '<li class="text-slate-400 italic">No files uploaded yet.</li>';
                    return;
                }
                list.innerHTML = files.map(f => {
                    const name = f.file_name || f.FileName || 'Unnamed CSV';
                    const category = f.category_name || f.category || '';
                    const label = category ? `${name} (${category})` : name;
                    return `<li class="px-3 py-2 bg-white rounded-lg border border-slate-200">${label}</li>`;
                }).join('');
            } catch (e) {
                list.innerHTML = '<li class="text-red-500 italic">Failed to load existing files.</li>';
            }
        }

        async function handleUpload(e) {
            e.preventDefault();
            if (!state.isCH && !state.isIT) {
                alert('CSV importer controls are restricted to Centre Head and IT.');
                return;
            }

            const form = e.target;
            const categorySelect = document.getElementById('importer-category-select');
            const newCategoryInput = document.getElementById('new-category-input');
            if (categorySelect && categorySelect.value === '__new__' && (!newCategoryInput || !newCategoryInput.value.trim())) {
                alert('Please type a new category name.');
                return;
            }

            const isNew = state.importerType === 'new';
            const projectNameInput = document.getElementById('importer-project-name');
            const projectSelect = document.getElementById('importer-project-select');
            if (isNew && projectNameInput && !projectNameInput.value.trim()) {
                alert('Please enter a new project name.');
                return;
            }
            if (!isNew && projectSelect && !projectSelect.value) {
                alert('Please select an existing project.');
                return;
            }

            const btn = e.target.querySelector('button[type="submit"]');
            const status = document.getElementById('upload-status');
            btn.disabled = true;
            btn.textContent = 'Processing...';
            if (status) {
                status.classList.remove('hidden', 'text-red-600', 'text-green-600');
                status.textContent = 'Uploading and processing CSV...';
            }

            try {
                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: new FormData(form) });
                const d = await r.json();
                if (d.ok) {
                    if (status) {
                        status.classList.add('text-green-600');
                        status.textContent = d.message || 'Ingestion complete.';
                    }
                    loadProjects();
                    if (d.projectId) selectProject(d.projectId);
                    form.reset();
                    setImporterType('new');
                    loadImporterCategories();
                } else {
                    if (status) {
                        status.classList.add('text-red-600');
                        status.textContent = d.message || 'Upload failed.';
                    } else {
                        alert('Error: ' + d.message);
                    }
                }
            } catch (err) {
                if (status) {
                    status.classList.add('text-red-600');
                    status.textContent = 'Network or server error.';
                } else {
                    alert('Network error');
                }
            }
            finally {
                btn.disabled = false;
                btn.textContent = 'Start Ingestion';
            }
        }

        async function loadDepartments() {
            try {
                const r = await fetch('api_dynamic_handler.php?action=get_departments');
                const d = await r.json();
                if (d.ok) {
                    const s = document.getElementById('request-dept-select');
                    if (s) s.innerHTML = '<option value="">-- Target Department --</option>' +
                        d.departments.map(dt => `<option value="${dt.id}">${dt.name}</option>`).join('');
                }
            } catch (e) { console.error('Load depts failed', e); }
        }

        async function loadSpecialists() {
            // No strict isCH guard since IT and leads need it too
            try {
                const r = await fetch('api_dynamic_handler.php?action=get_assignable_specialists');
                const raw = await r.text();
                if (!r.ok) throw new Error(`HTTP ${r.status}`);
                if (!raw.trim()) throw new Error('Empty response');
                const d = JSON.parse(raw);
                if (d.ok && d.users) {
                    const list = document.getElementById('lead-spec-list');
                    if (list) list.innerHTML = d.users.map(u => `
                        <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl">
                            <span class="text-xs font-bold text-slate-700">${u.display_name}</span>
                            <button onclick="toggleLead(${u.id}, this)" class="px-3 py-1 bg-white border border-slate-200 rounded-lg text-[10px] font-black uppercase tracking-widest text-slate-400 hover:text-blue-600 transition-all">Assign</button>
                        </div>
                    `).join('');

                    const drop = document.getElementById('assign-spec-select');
                    if (drop) {
                        drop.innerHTML = '<option value="">-- Choose Specialist --</option>' +
                            d.users.map(u => `<option value="${u.id}">${u.display_name}</option>`).join('');
                    }
                } else {
                    console.error('Load specialists failed', d.message || 'Unknown error');
                }
            } catch (e) { console.error('Load specialists failed', e); }
        }



        async function openCreateProjectModal() {
            console.log('Opening Create Project Modal...');
            const modal = document.getElementById('createProjectModal');
            if (modal) modal.classList.remove('hidden');

            // Load stakeholders
            try {
                const r = await fetch('api_dynamic_handler.php?action=get_assignable_stakeholders');
                const d = await r.json();
                console.log('Stakeholders Response:', d);
                if (d.ok) {
                    const hodSel = document.getElementById('new-proj-hod');
                    const leadSel = document.getElementById('new-proj-lead');
                    if (hodSel) hodSel.innerHTML = '<option value="">-- Select HOD --</option>' + d.hods.map(h => `<option value="${h.id}">${h.display_name}</option>`).join('');
                    if (leadSel) leadSel.innerHTML = '<option value="">-- Select Lead --</option>' + d.leads.map(l => `<option value="${l.id}">${l.display_name}</option>`).join('');
                } else {
                    console.error('Stakeholder fetch failed:', d.message);
                }
            } catch (e) {
                console.error('Network error during stakeholder fetch:', e);
            }
        }

        function closeCreateProjectModal() {
            document.getElementById('createProjectModal').classList.add('hidden');
        }

        async function submitCreateProject() {
            const name = document.getElementById('new-proj-name').value.trim();
            if (!name) return alert('Project Name is required');

            const fd = new FormData();
            fd.append('action', 'create_new_project');
            fd.append('name', name);
            fd.append('description', document.getElementById('new-proj-desc').value);
            fd.append('category', document.getElementById('new-proj-cat').value);
            fd.append('hodId', document.getElementById('new-proj-hod').value);
            fd.append('leadId', document.getElementById('new-proj-lead').value);

            try {
                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
                const d = await r.json();
                if (d.ok) {
                    // Success Toast logic could be expanded, but for now simple feedback
                    alert(`✅ Project Created!\nAssigned Lead: ${document.getElementById('new-proj-lead').selectedOptions[0]?.text || 'None'}\nAssigned HOD: ${document.getElementById('new-proj-hod').selectedOptions[0]?.text || 'None'}`);
                    closeCreateProjectModal();
                    loadProjects().then(() => selectProject(d.projectId));
                } else { alert(d.message); }
            } catch (e) { console.error(e); alert('Creation failed'); }
        }

        function copyRegistrationLink() {
            if (!state.activeProject || !state.activeProject.slug) return alert('Link not available for this project.');
            const link = `https://ilitmysport.com/register.php?project=${encodeURIComponent(state.activeProject.slug)}`;
            navigator.clipboard.writeText(link).then(() => {
                const s = document.getElementById('link-copy-success');
                if (s) s.classList.remove('hidden');
                showToast('Registration link copied!');
                setTimeout(() => { if (s) s.classList.add('hidden'); }, 3000);
            });
        }

        function updateLiveProjectUI() {
            const container = document.getElementById('live-tools-link-display');
            if (!container || !state.activeProject) return;
            const status = String(state.activeProject.status || '').toLowerCase();
            const slug = String(state.activeProject.slug || '').trim();
            const canCopy = (status === 'published' && slug !== '');

            const createBtn = document.getElementById('lead-create-publish-registration-btn');
            const copyBtn = document.getElementById('lead-copy-registration-btn');

            if (createBtn) createBtn.classList.toggle('hidden', canCopy);
            if (copyBtn) copyBtn.classList.toggle('hidden', !canCopy);

            if (canCopy) {
                const link = `https://ilitmysport.com/register.php?project=${encodeURIComponent(slug)}`;
                container.innerHTML = `
                    <div class="p-4 bg-blue-50 rounded-2xl border border-blue-100 flex items-center justify-between">
                        <div class="flex-1 min-w-0 pr-4">
                            <p class="text-[9px] font-black uppercase text-blue-400 tracking-widest mb-1">Direct Registration URL</p>
                            <p class="text-xs font-bold text-blue-800 truncate">${link}</p>
                        </div>
                    </div>
                `;
            } else {
                container.innerHTML = `
                    <div class="p-4 bg-amber-50 rounded-2xl border border-amber-100 flex items-center justify-between">
                        <div class="flex-1 min-w-0 pr-4">
                            <p class="text-[9px] font-black uppercase text-amber-500 tracking-widest mb-1">Registration Link Not Published</p>
                            <p class="text-xs font-bold text-amber-800">Lead must create & publish the demographics registration link.</p>
                        </div>
                    </div>
                `;
            }
        }

        function renderLiveRegistry() {
            const body = document.getElementById('live-registry-body');
            if (!body) return;

            const isCentreHeadView = Boolean(state.isCH);
            const filtered = visibleProjectsForCurrentView().filter(p => {
                const isLive = (p.coordination_status || '').toLowerCase() === 'live';
                if (!isLive) return false;
                if (isCentreHeadView) return true;
                const isMyLeadProject = String(p.lead_id || '') !== '' && Number(p.lead_id) === Number(state.userId);
                return isMyLeadProject;
            });

            if (filtered.length === 0) {
                body.innerHTML = `<tr><td colspan="4" class="px-6 py-12 text-center text-slate-400 italic font-bold">${isCentreHeadView ? 'No live projects available.' : 'No live projects currently assigned to you.'}</td></tr>`;
                return;
            }

            body.innerHTML = filtered.map(p => {
                const status = String(p.status || '').toLowerCase();
                const slug = String(p.slug || '').trim();
                const isPublished = status === 'published' && slug !== '';
                const link = `https://ilitmysport.com/register.php?project=${encodeURIComponent(slug || '')}`;
                return `
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase bg-green-100 text-green-700">Live</span>
                        </td>
                        <td class="px-6 py-4">
                            ${isPublished
                                ? `<span class="text-xs font-medium text-slate-500 truncate block max-w-xs cursor-pointer hover:text-blue-600" onclick="copyValueToClipboard('${link}')">${link}</span>`
                                : `<span class="text-xs font-medium text-slate-400 truncate block max-w-xs">Not published yet</span>`
                            }
                        </td>
                        <td class="px-6 py-4 text-right">
                            ${isCentreHeadView
                                ? (isPublished
                                    ? `<button onclick="copyValueToClipboard('${link}')" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-[9px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all shadow-sm">Copy URL</button>`
                                    : `<span class="text-[9px] font-black uppercase tracking-widest text-slate-400">Not Published</span>`)
                                : (isPublished
                                    ? `<button onclick="copyValueToClipboard('${link}')" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-[9px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all shadow-sm">Copy URL</button>`
                                    : `<button onclick="publishLeadRegistrationLink(${p.ProjectID})" class="px-3 py-1.5 rounded-lg bg-green-600 text-white text-[9px] font-black uppercase tracking-widest hover:bg-green-700 transition-all shadow-sm">Create & Publish</button>`)
                            }
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function copyValueToClipboard(text) {
            navigator.clipboard.writeText(text).then(() => {
                showToast('Link copied to clipboard!');
            });
        }

        async function publishLeadRegistrationLink(projectId) {
            if (!projectId) return;
            if (!confirm('Create & publish the demographics registration link for this LIVE project?')) return;

            const fd = new FormData();
            fd.append('action', 'lead_publish_registration_link');
            fd.append('projectId', projectId);

            try {
                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
                const raw = await r.text();
                if (!r.ok) throw new Error(`HTTP ${r.status}`);
                if (!raw.trim()) throw new Error('Empty response');
                const d = JSON.parse(raw);
                if (!d.ok) return alert(d.message || 'Failed to publish registration link');

                showToast('Registration link published!');
                await loadProjects();
                await selectProject(projectId);
                if (document.getElementById('content-live-registry') && !document.getElementById('content-live-registry').classList.contains('hidden')) {
                    renderLiveRegistry();
                }
            } catch (e) {
                alert('Network error while publishing registration link.');
            }
        }

        async function openProjectLibraryProject(projectId) {
            const detail = document.getElementById('project-library-detail');
            if (!detail) return;
            detail.innerHTML = '<div class="text-center text-slate-400 py-12 text-sm font-bold">Loading project library detail...</div>';
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_library_detail&projectId=${projectId}`);
                const d = await r.json();
                if (!d.ok) throw new Error(d.message || 'Failed to load project library detail');

                const filesHtml = (d.files || []).length
                    ? d.files.map(file => `
                        <div class="p-3 rounded-xl border border-slate-200 bg-white">
                            <p class="text-xs font-bold text-slate-800">${file.FileName}</p>
                            <p class="text-[10px] text-slate-500 mt-1">${file.Category} • ${file.UploadedAt}</p>
                        </div>
                    `).join('')
                    : '<div class="p-4 text-center border border-dashed border-slate-200 rounded-xl text-slate-400 text-xs font-bold italic">No imported files yet.</div>';

                const metricsHtml = (d.rows || []).length
                    ? d.rows.slice(0, 8).map(row => {
                        const metrics = Object.entries(row.Metrics || {});
                        const metricsPreview = metrics.length
                            ? metrics.slice(0, 4).map(([key, value]) => `
                                <div class="flex items-start justify-between gap-3 text-[11px]">
                                    <span class="font-semibold text-slate-500 break-all">${key}</span>
                                    <span class="font-bold text-slate-700 text-right break-all">${String(value ?? '-')}</span>
                                </div>
                            `).join('')
                            : '<div class="text-[11px] text-slate-400 italic">No captured values in this row.</div>';
                        const athleteRef = row.system_athlete_ref
                            ? `<p class="text-[10px] text-slate-400 mt-1">Testee: ${row.system_athlete_ref}</p>`
                            : '';
                        return `
                            <div class="p-3 rounded-xl border border-slate-200 bg-white space-y-2">
                                <div>
                                    <p class="text-xs font-bold text-slate-800">Result #${row.ResultID}</p>
                                    <p class="text-[10px] text-slate-500">${row.DateRecorded || 'No date available'}</p>
                                    ${athleteRef}
                                </div>
                                <div class="space-y-1">${metricsPreview}</div>
                            </div>
                        `;
                    }).join('')
                    : '<div class="p-4 text-center border border-dashed border-slate-200 rounded-xl text-slate-400 text-xs font-bold italic">No project data captured yet.</div>';

                const statsHtml = `
                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-center">
                            <p class="text-[9px] font-black uppercase tracking-widest text-slate-400">Files</p>
                            <p class="mt-1 text-lg font-black text-slate-800">${Number(d.summary?.file_count || 0)}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-center">
                            <p class="text-[9px] font-black uppercase tracking-widest text-slate-400">Data Rows</p>
                            <p class="mt-1 text-lg font-black text-slate-800">${Number(d.summary?.legacy_result_count || 0)}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-center">
                            <p class="text-[9px] font-black uppercase tracking-widest text-slate-400">Parameters</p>
                            <p class="mt-1 text-lg font-black text-slate-800">${Number(d.summary?.mapped_field_count || 0)}</p>
                        </div>
                    </div>
                `;

                const detailActionHtml = isCentreHeadCreatedProject(d.project)
                    ? `<button onclick="selectProject(${projectId}, 'setup')" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all">${setupActionLabel({ ...d.project, mapped_field_count: d.summary?.mapped_field_count || 0 })}</button>`
                    : `<span class="px-3 py-1 rounded-full bg-slate-100 text-slate-500 text-[10px] font-black uppercase tracking-widest">Uploaded Data Source</span>`;

                detail.innerHTML = `
                    <div class="space-y-6">
                        <div>
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">Library Project</p>
                                    <h3 class="text-lg font-black text-slate-800 mt-1">${d.project.ProjectName}</h3>
                                    <p class="text-[11px] text-slate-500 mt-1">${d.project.Category} • ${normalizedProjectStatus(d.project.coordination_status)}</p>
                                </div>
                                ${detailActionHtml}
                            </div>
                        </div>
                        ${statsHtml}
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-3">Imported Files</p>
                            <div class="space-y-2 max-h-48 overflow-y-auto">${filesHtml}</div>
                        </div>
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-3">Recent Data</p>
                            <div class="space-y-2 max-h-[22rem] overflow-y-auto">${metricsHtml}</div>
                        </div>
                    </div>
                `;
            } catch (e) {
                detail.innerHTML = `<div class="text-center text-red-500 py-12 text-sm font-bold">${e.message || 'Failed to load project library detail.'}</div>`;
            }
        }

        function renderProjectLibrary() {
            const uploadedBody = document.getElementById('project-library-uploaded-body');
            const workflowBody = document.getElementById('project-library-workflow-body');
            if (!uploadedBody || !workflowBody) return;

            const visibleProjects = visibleProjectsForCurrentView();
            const uploadedProjects = visibleProjects.filter(isUploadedDataProject);
            const workflowProjects = visibleProjects.filter(p => {
                if (isUploadedDataProject(p)) return false;
                return true;
            });

            if (!uploadedProjects.length) {
                uploadedBody.innerHTML = '<tr><td colspan="3" class="px-6 py-12 text-center text-slate-400 italic font-bold">No uploaded-data projects available yet.</td></tr>';
            } else {
                uploadedBody.innerHTML = uploadedProjects.map(p => `
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-left text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-slate-100 text-slate-700 text-[10px] font-black uppercase">${p.file_count || 0}</span></td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-blue-50 text-blue-700 text-[10px] font-black uppercase">${p.legacy_result_count || 0}</span></td>
                    </tr>
                `).join('');
            }

            if (!workflowProjects.length) {
                workflowBody.innerHTML = '<tr><td colspan="4" class="px-6 py-12 text-center text-slate-400 italic font-bold">No centre-head-created testing projects available yet.</td></tr>';
                return;
            }

            workflowBody.innerHTML = workflowProjects.map(p => `
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="px-6 py-4">
                        <div class="flex flex-col">
                            <span class="text-left text-sm font-bold text-slate-800">${p.ProjectName}</span>
                            <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${normalizedProjectStatus(p.coordination_status || 'Draft')}</span>
                        </div>
                    </td>
                    <td class="px-6 py-4"><span class="text-xs font-semibold text-slate-600">${p.hod_name || 'Unassigned'}</span></td>
                    <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-blue-50 text-blue-700 text-[10px] font-black uppercase">${p.legacy_result_count || 0}</span></td>
                    <td class="px-6 py-4 text-right">
                        ${Number(p.assigned_hod_id || 0) > 0
                            ? `<button onclick="selectProject(${p.ProjectID}, 'setup')" class="px-3 py-1.5 rounded-lg bg-amber-500 text-white text-[10px] font-black uppercase tracking-widest hover:bg-amber-600 transition-all">${setupActionLabel(p)}</button>`
                            : `<span class="px-3 py-1 rounded-full bg-slate-100 text-slate-500 text-[10px] font-black uppercase tracking-widest">Assign HOD First</span>`
                        }
                    </td>
                </tr>
            `).join('');
        }

        // Legacy-to-Live workflow overrides
        function workflowPhases() {
            return ['Draft', 'Pending HOD', 'Awaiting Lead Refinement', 'Awaiting Centre Head Approval', 'Verified', 'Live'];
        }

        function normalizedProjectStatus(status) {
            const raw = String(status || 'Draft').trim();
            if (raw === 'Pending PM') return 'Awaiting Centre Head Approval';
            return raw;
        }

        function isCentreHeadCreatedProject(project) {
            const normalizedCreatorRole = String(project?.creator_role || '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '');
            const normalizedCreatorName = String(project?.creator_name || '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '');
            const roleLooksLikeCentreHead = normalizedCreatorRole.includes('centrehead')
                || normalizedCreatorRole.includes('centerhead');
            const nameLooksLikeCentreHead = normalizedCreatorName.includes('centrehead')
                || normalizedCreatorName.includes('centerhead');

            return Number(project?.is_centre_head_created || 0) === 1
                || roleLooksLikeCentreHead
                || nameLooksLikeCentreHead
                || (state.isCH && Number(project?.created_by || 0) === Number(state.userId || 0));
        }

        function visibleProjectsForCurrentView() {
            return state.projects || [];
        }

        function isUploadedDataProject(project) {
            return !isCentreHeadCreatedProject(project) && (Number(project?.file_count || 0) > 0 || Number(project?.legacy_result_count || 0) > 0);
        }

        function displayProjectCategory(project) {
            const raw = String(project?.Category ?? '').trim();
            return !raw || raw === '0' ? 'General' : raw;
        }

        function normalizeMetricLookupKey(value) {
            return String(value || '').toLowerCase().replace(/[^a-z0-9]+/g, '');
        }

        function setupActionLabel(project) {
            const mappedCount = Number(project?.mapped_field_count || 0);
            const phase = normalizedProjectStatus(project?.coordination_status || 'Draft');
            if (mappedCount > 0) {
                if (phase === 'Live') return 'View Parameters';
                if (phase === 'Awaiting Centre Head Approval') return 'Review Parameters';
                return 'Edit Parameters';
            }
            return 'Set Parameters';
        }

        function coordinationActionLabel(project) {
            const phase = normalizedProjectStatus(project?.coordination_status || 'Draft');
            const mappedCount = Number(project?.mapped_field_count || 0);
            if (phase === 'Draft' || phase === 'Pending HOD') return mappedCount > 0 ? 'Review Workflow' : 'Set Parameters';
            if (phase === 'Awaiting Lead Refinement' || phase === 'Awaiting Centre Head Approval') return 'Continue Workflow';
            if (phase === 'Verified') return 'Go Live';
            if (phase === 'Live') return 'Open Project';
            return 'Manage Workflow';
        }

        function coordinationTargetTab(project) {
            const phase = normalizedProjectStatus(project?.coordination_status || 'Draft');
            if (phase === 'Draft' || phase === 'Pending HOD' || phase === 'Awaiting Lead Refinement' || phase === 'Awaiting Centre Head Approval') {
                return 'setup';
            }
            return 'coordination';
        }

        function statusBadgeClass(phase) {
            if (phase === 'Live') return 'bg-green-100 text-green-700';
            if (phase === 'Verified') return 'bg-emerald-100 text-emerald-700';
            if (phase === 'Pending HOD') return 'bg-amber-100 text-amber-700';
            if (phase === 'Awaiting Lead Refinement') return 'bg-blue-100 text-blue-700';
            if (phase === 'Awaiting Centre Head Approval') return 'bg-violet-100 text-violet-700';
            return 'bg-slate-100 text-slate-500';
        }

        function updateWorkflowBar(status) {
            const normalized = normalizedProjectStatus(status);
            const steps = workflowPhases();
            const curIdx = Math.max(0, steps.indexOf(normalized));
            const progress = (curIdx / Math.max(1, (steps.length - 1))) * 100;

            const fill = document.getElementById('status-progress-fill');
            if (fill) fill.style.width = `${progress}%`;

            const badge = document.getElementById('lifecycle-badge');
            if (badge) {
                badge.textContent = normalized;
                badge.className = `px-2 py-0.5 rounded text-[9px] font-black uppercase ${normalized === 'Live' ? 'bg-green-100 text-green-600' : 'bg-blue-100 text-blue-600'}`;
            }

            document.querySelectorAll('.workflow-step').forEach((el, idx) => {
                el.classList.remove('active', 'completed');
                if (idx < curIdx) el.classList.add('completed');
                if (idx === curIdx) el.classList.add('active');
            });
        }

        async function selectProject(id, targetTab = 'coordination') {
            state.activeProjectId = id;
            state.activeProject = state.projects.find(p => p.ProjectID == id);
            if (!state.activeProject) return;

            state.activeProject.coordination_status = normalizedProjectStatus(state.activeProject.coordination_status);
            document.getElementById('workflow-nav')?.classList.remove('hidden');
            document.getElementById('project-selector-container')?.classList.remove('hidden');
            const gps = document.getElementById('global-project-select');
            if (gps) gps.value = id;
            updateWorkflowBar(state.activeProject.coordination_status);

            if (targetTab === 'coordination') {
                document.getElementById('coord-listing')?.classList.add('hidden');
                document.getElementById('coord-active')?.classList.remove('hidden');
                document.getElementById('active-coord-title').textContent = state.activeProject.ProjectName;
            } else if (targetTab === 'setup') {
                selectedDiscoveryKeys = new Set();
                setupDiscoveryFilter = 'all';
                setupDiscoverySearch = '';
                selectedDiscoveryTargetBucket = 1;
                document.getElementById('setup-listing')?.classList.add('hidden');
                document.getElementById('hod-setup-active')?.classList.remove('hidden');
                document.getElementById('active-setup-title').textContent = state.activeProject.ProjectName;
                const filterSelect = document.getElementById('setup-discovery-category-filter');
                const searchInput = document.getElementById('setup-discovery-search');
                const discoveryTargetBucket = document.getElementById('discovery-target-bucket');
                if (filterSelect) filterSelect.value = 'all';
                if (searchInput) searchInput.value = '';
                if (discoveryTargetBucket) discoveryTargetBucket.value = '1';
                loadHODMappedFields();
            }

            const csb = document.getElementById('coord-status-badge');
            if (csb) csb.textContent = state.activeProject.coordination_status || 'Draft';

            const isAssignedHOD = state.activeProject.assigned_hod_id == state.userId;
            const isLead = state.activeProject.lead_id == state.userId;
            const status = normalizedProjectStatus(state.activeProject.coordination_status).toUpperCase();

            const setupTabBtn = document.getElementById('tab-btn-setup');
            if (setupTabBtn) {
                const showSetup = state.isIT || state.isCH || isAssignedHOD || isLead;
                setupTabBtn.classList.toggle('hidden', !showSetup);
            }

            const hab = document.getElementById('hod-assigned-box');
            const hsg = document.getElementById('hod-selector-group');
            if (state.activeProject.assigned_hod_id && state.activeProject.assigned_hod_id != "0") {
                if (hab) {
                    hab.classList.remove('hidden');
                    document.getElementById('hod-assigned-name').textContent = state.activeProject.hod_name || 'Assigned HOD';
                }
                if (hsg) hsg.classList.add('hidden');
            } else {
                if (hab) hab.classList.add('hidden');
                if (hsg) hsg.classList.remove('hidden');
            }

            document.getElementById('card-init-hod')?.classList.toggle('hidden', status !== 'DRAFT');
            document.getElementById('card-approve')?.classList.toggle('hidden', !(state.isCH || state.isIT) || status !== 'AWAITING CENTRE HEAD APPROVAL');
            document.getElementById('card-verified-tools')?.classList.toggle('hidden', !(state.isCH || state.isIT) || status !== 'VERIFIED');
            // Only the Lead should see the registration-link distribution tools.
            document.getElementById('card-live-tools')?.classList.toggle('hidden', status !== 'LIVE' || !isLead);
            if (status === 'LIVE' && isLead) updateLiveProjectUI();

            switchTab(targetTab);
            loadRegistrations(id);
        }

        function renderCoordinationListing() {
            const body = document.getElementById('coord-listing-body');
            if (!body) return;
            document.getElementById('coord-listing').classList.remove('hidden');
            document.getElementById('coord-active').classList.add('hidden');
            document.getElementById('coord-status-badge').textContent = 'Project Registry';
            const filtered = visibleProjectsForCurrentView().filter(p =>
                Number(p.assigned_hod_id || 0) > 0 && Number(p.lead_id || 0) > 0
            );
            if (!filtered.length) {
                body.innerHTML = '<tr><td colspan="5" class="p-12 text-center text-slate-400 font-bold italic">No projects available for coordination.</td></tr>';
                return;
            }
            body.innerHTML = filtered.map(p => {
                const phase = normalizedProjectStatus(p.coordination_status || 'Draft');
                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded text-[10px] font-black uppercase tracking-wider ${statusBadgeClass(phase)}">${phase}</span></td>
                        <td class="px-6 py-4">
                            <div class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold text-slate-600">HOD: ${p.hod_name || 'Unassigned'}</span>
                                <span class="text-[10px] font-semibold text-slate-600">Lead: ${p.lead_name || 'Unassigned'}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase ${p.status === 'Published' ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-50 text-slate-400'}">${p.status}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <button onclick="selectProject(${p.ProjectID}, '${coordinationTargetTab(p)}')" class="px-3 py-1.5 rounded-lg bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest hover:bg-slate-800 transition-all">${coordinationActionLabel(p)}</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderSetupListing() {
            const body = document.getElementById('setup-listing-body');
            if (!body) return;
            document.getElementById('setup-listing').classList.remove('hidden');
            document.getElementById('hod-setup-active').classList.add('hidden');
            const filtered = visibleProjectsForCurrentView().filter(p => {
                if (!isCentreHeadCreatedProject(p) || Number(p.assigned_hod_id || 0) <= 0) return false;
                if (state.isCH || state.isIT) return true;
                return p.assigned_hod_id == state.userId || p.lead_id == state.userId;
            });
            if (!filtered.length) {
                body.innerHTML = '<tr><td colspan="4" class="p-12 text-center text-slate-400 font-bold italic">No centre-head-assigned projects are ready for parameter setup.</td></tr>';
                return;
            }
            body.innerHTML = filtered.map(p => {
                const phase = normalizedProjectStatus(p.coordination_status || 'Draft');
                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${p.Category} • ${p.legacy_result_count || 0} legacy rows</span>
                            </div>
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded text-[10px] font-black uppercase tracking-wider ${statusBadgeClass(phase)}">${phase}</span></td>
                        <td class="px-6 py-4">
                             <div class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold text-slate-600">HOD: ${p.hod_name || 'Unassigned'}</span>
                                <span class="text-[10px] font-semibold text-slate-600">Lead: ${p.lead_name || 'Unassigned'}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <button onclick="selectProject(${p.ProjectID}, 'setup')" class="px-3 py-1.5 rounded-lg bg-amber-500 text-white text-[10px] font-black uppercase tracking-widest hover:bg-amber-600 transition-all">${setupActionLabel(p)}</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        let hodMappedFields = [];
        let latestDiscoveries = [];
        let latestDiscoveryScope = 'project';
        let setupDiscoveryFilter = 'all';
        let setupDiscoverySearch = '';
        let selectedDiscoveryKeys = new Set();
        let selectedDiscoveryTargetBucket = 1;
        let selectedDictionaryParam = null;
        let schemaPersistTimer = null;
        let schemaPersistInFlight = null;

        function currentWorkflowStatus() {
            return normalizedProjectStatus(state.activeProject?.coordination_status || 'Draft');
        }

        function canEditProjectSchema() {
            const status = currentWorkflowStatus();
            // Centre Head review stage must be view-only.
            if (state.isCH && !state.isIT && (status === 'Awaiting Centre Head Approval' || status === 'Verified')) {
                return false;
            }

            // Prefer server-driven permission when Parameter Setup is active.
            if (state.setupCanEdit === true) return true;
            if (state.setupCanEdit === false && state.activeProjectId) return false;
            const isAssignedHOD = state.activeProject?.assigned_hod_id == state.userId;
            const isLead = state.activeProject?.lead_id == state.userId;
            if (state.isCH && !state.isIT) return false;
            if (state.isIT) return status !== 'Live';
            if (status === 'Live') return false;
            return Boolean((state.isHOD && isAssignedHOD) || isLead);
        }

        function setupSubmitLabel() {
            const status = currentWorkflowStatus();
            if (status === 'Awaiting Lead Refinement') return 'Send To Centre Head';
            if (status === 'Awaiting Centre Head Approval') return state.isCH && !state.isIT ? 'Approve' : 'Save Changes';
            if (status === 'Live') return 'Live Schema';
            return 'Send To Lead';
        }

        async function searchDict(q) {
            const resBox = document.getElementById('dict-results');
            if (q.length < 2) {
                resBox.classList.add('hidden');
                selectedDictionaryParam = null;
                return;
            }
            const r = await fetch('api_dynamic_handler.php?action=search_parameters_dict&q=' + encodeURIComponent(q));
            const d = await r.json();
            if (d.ok && d.results.length > 0) {
                resBox.classList.remove('hidden');
                resBox.innerHTML = d.results.map(p => `
                    <div onclick="selectDictionaryParam(${p.id}, '${String(p.name).replace(/'/g, "\\'")}', '${String(p.Category || '').replace(/'/g, "\\'")}')" class="px-4 py-2 hover:bg-blue-50 cursor-pointer flex justify-between items-center group">
                        <span class="text-xs font-bold text-slate-700">${p.name}</span>
                        <span class="text-[9px] font-black uppercase text-slate-400 group-hover:text-blue-500">${p.Category}</span>
                    </div>
                `).join('');
            } else {
                resBox.classList.add('hidden');
                selectedDictionaryParam = null;
            }
        }

        function selectDictionaryParam(parameterId, name, category = '') {
            selectedDictionaryParam = { parameterId: Number(parameterId || 0), name: String(name || ''), category: String(category || '') };
            const input = document.getElementById('dict-search-input');
            const resBox = document.getElementById('dict-results');
            if (input) input.value = selectedDictionaryParam.name;
            if (resBox) resBox.classList.add('hidden');
        }

        async function persistEntireMapping() {
            const fd = new FormData();
            fd.append('action', 'save_project_form_fields_bulk');
            fd.append('projectId', state.activeProjectId);
            fd.append('fields_json', JSON.stringify(hodMappedFields.map((f, idx) => ({
                mapping_id: f.mapping_id || 0,
                ParameterID: f.ParameterID || 0,
                field_label: f.field_label || f.label || '',
                type: f.field_type || f.type || 'text',
                is_mandatory: Number(f.is_mandatory) ? 1 : 0,
                field_category: Number(f.field_category ?? (f.is_demographic ? 0 : 1)),
                source_key: f.source_key || f.field_label || f.label || '',
                source_origin: f.source_origin || 'workflow',
                sort_order: idx
            }))));
            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
            return r.json();
        }

        function queueSchemaPersist() {
            if (schemaPersistTimer) clearTimeout(schemaPersistTimer);
            schemaPersistTimer = setTimeout(() => {
                schemaPersistTimer = null;
                schemaPersistInFlight = persistEntireMapping()
                    .then((resp) => {
                        if (!resp.ok) {
                            throw new Error(resp.message || 'Failed to save schema changes');
                        }
                        return resp;
                    })
                    .catch((err) => {
                        console.error('Schema autosave failed', err);
                        showToast(err.message || 'Failed to save schema changes.');
                    })
                    .finally(() => {
                        schemaPersistInFlight = null;
                    });
            }, 250);
        }

        async function flushSchemaPersist() {
            if (schemaPersistTimer) {
                clearTimeout(schemaPersistTimer);
                schemaPersistTimer = null;
                const resp = await persistEntireMapping();
                if (!resp.ok) {
                    throw new Error(resp.message || 'Failed to save schema changes');
                }
                return resp;
            }
            if (schemaPersistInFlight) {
                return schemaPersistInFlight;
            }
            const resp = await persistEntireMapping();
            if (!resp.ok) {
                throw new Error(resp.message || 'Failed to save schema changes');
            }
            return resp;
        }

        async function addParamToMap(parameterId, name) {
            return addParamToMapWithBucket(parameterId, name, 1);
        }

        async function addParamToMapWithBucket(parameterId, name, categoryValue = 1) {
            const resBox = document.getElementById('dict-results');
            const input = document.getElementById('dict-search-input');
            if (resBox) resBox.classList.add('hidden');
            if (input) input.value = '';
            selectedDictionaryParam = null;
            if (!name || hodMappedFields.some(f => (f.field_label || f.label) === name)) {
                showToast('This parameter is already added.');
                return;
            }
            hodMappedFields.push({
                ParameterID: parameterId || 0,
                field_label: name,
                field_type: 'text',
                is_mandatory: 0,
                field_category: Number(categoryValue),
                source_key: name,
                source_origin: 'manual'
            });
            const saveResp = await persistEntireMapping();
            if (!saveResp.ok) {
                hodMappedFields.pop();
                throw new Error(saveResp.message || 'Failed to add parameter');
            }
            await loadHODMappedFields();
            showToast('Parameter added.');
        }

        async function addSelectedDictionaryParam() {
            if (!selectedDictionaryParam || !selectedDictionaryParam.name) {
                showToast('Select a dictionary parameter first.');
                return;
            }
            const bucketSelect = document.getElementById('dict-target-bucket');
            const categoryValue = Number(bucketSelect?.value ?? 1);
            try {
                await addParamToMapWithBucket(selectedDictionaryParam.parameterId, selectedDictionaryParam.name, categoryValue);
            } catch (e) {
                alert(e.message || 'Failed to add parameter');
            }
        }

        async function addCustomFieldToBucket(categoryValue) {
            if (!canEditProjectSchema()) {
                showToast('You cannot add fields for this project right now.');
                return;
            }
            const bucketName = Number(categoryValue) === 0 ? 'Demographics' : 'Testing';
            const bucketCount = hodMappedFields.filter(f => Number(f.field_category ?? (f.is_demographic ? 0 : 1)) === Number(categoryValue)).length + 1;
            const fieldLabel = Number(categoryValue) === 0
                ? `New demographic field ${bucketCount}`
                : `New testing field ${bucketCount}`;
            hodMappedFields.push({
                ParameterID: 0,
                field_label: fieldLabel,
                field_type: 'text',
                is_mandatory: 0,
                field_category: Number(categoryValue),
                source_key: `${bucketName.toLowerCase()}_${Date.now()}_${bucketCount}`,
                source_origin: 'manual'
            });
            const saveResp = await persistEntireMapping();
            if (!saveResp.ok) {
                hodMappedFields.pop();
                alert(saveResp.message || 'Failed to add field');
                return;
            }
            await loadHODMappedFields();
            showToast(`${bucketName} field added. You can rename and edit it now.`);
        }

        function discoveredBucketLabel(item) {
            return Number(item?.field_category ?? 1) === 0 ? 'Demographics' : 'Testing';
        }

        function discoveryCategoryLabel(item) {
            const raw = String(item?.dictionary_category || item?.Category || '').trim().toLowerCase();
            if (raw.includes('cog')) return 'Cognitive';
            if (raw.includes('nutri')) return 'Nutrition';
            if (raw.includes('physical') || raw.includes('phys')) return 'Physical';
            return 'Physical';
        }

        function filteredDiscoveries() {
            return latestDiscoveries.filter(item => {
                const category = discoveryCategoryLabel(item);
                const matchesCategory = setupDiscoveryFilter === 'all' || category === setupDiscoveryFilter;
                const haystack = `${item.field_label || ''} ${item.source_key || ''} ${item.dictionary_category || ''} ${category}`.toLowerCase();
                const matchesSearch = !setupDiscoverySearch || haystack.includes(setupDiscoverySearch.toLowerCase());
                return matchesCategory && matchesSearch;
            });
        }

        function setDiscoveryCategoryFilter(value) {
            setupDiscoveryFilter = value || 'all';
            updateDiscoverySummary(latestDiscoveries);
        }

        function setDiscoverySearch(value) {
            setupDiscoverySearch = String(value || '').trim();
            updateDiscoverySummary(latestDiscoveries);
        }

        function toggleDiscoverySelection(sourceKey) {
            const key = String(sourceKey || '');
            if (!key) return;
            if (selectedDiscoveryKeys.has(key)) selectedDiscoveryKeys.delete(key);
            else selectedDiscoveryKeys.add(key);
            updateDiscoverySummary(latestDiscoveries);
        }

        function toggleAllDisplayedDiscoveries() {
            const visible = filteredDiscoveries();
            const allSelected = visible.length > 0 && visible.every(item => selectedDiscoveryKeys.has(String(item.source_key || '')));
            visible.forEach(item => {
                const key = String(item.source_key || '');
                if (!key) return;
                if (allSelected) selectedDiscoveryKeys.delete(key);
                else selectedDiscoveryKeys.add(key);
            });
            updateDiscoverySummary(latestDiscoveries);
        }

        async function addSelectedDiscoveries() {
            const selectedItems = latestDiscoveries.filter(item => selectedDiscoveryKeys.has(String(item.source_key || '')));
            if (!selectedItems.length) {
                showToast('Select at least one discovered parameter first.');
                return;
            }
            const targetBucketSelect = document.getElementById('discovery-target-bucket');
            const targetBucket = Number(targetBucketSelect?.value ?? selectedDiscoveryTargetBucket ?? 1);
            let changed = false;
            selectedItems.forEach(item => {
                const sourceKey = String(item.source_key || item.field_label || '');
                const exists = hodMappedFields.some(f => {
                    const existingSource = String(f.source_key || f.field_label || f.label || '');
                    const existingLabel = String(f.field_label || f.label || '');
                    return existingSource === sourceKey || existingLabel === String(item.field_label || '');
                });
                if (exists) return;
                hodMappedFields.push({
                    ParameterID: item.ParameterID || 0,
                    field_label: item.field_label || sourceKey,
                    field_type: item.field_type || 'text',
                    is_mandatory: 0,
                    field_category: targetBucket,
                    source_key: sourceKey,
                    source_origin: item.source_origin || 'legacy'
                });
                changed = true;
            });
            if (!changed) {
                showToast('Selected parameters are already in this project.');
                return;
            }
            await persistEntireMapping();
            selectedDiscoveryKeys = new Set();
            await loadHODMappedFields();
        }

        function updateDiscoverySummary(discoveries = []) {
            const pill = document.getElementById('legacy-discovery-pill');
            const list = document.getElementById('legacy-discovery-list');
            const discoveryTargetControls = document.getElementById('discovery-target-controls');
            const discoveryTargetBucket = document.getElementById('discovery-target-bucket');
            const selectedPill = document.getElementById('setup-selected-pill');
            const setupProjectName = document.getElementById('setup-project-name-display');
            const setupProjectCategory = document.getElementById('setup-project-category-display');
            latestDiscoveries = discoveries;
            if (setupProjectName) setupProjectName.textContent = state.activeProject?.ProjectName || 'Awaiting project';
            if (setupProjectCategory) setupProjectCategory.textContent = state.activeProject?.Category || 'General';
            if (pill) pill.textContent = discoveries.length ? `${discoveries.length} Keys Found` : 'No Legacy Keys';
            if (selectedPill) selectedPill.textContent = `${hodMappedFields.length} Selected`;
            if (discoveryTargetBucket) discoveryTargetBucket.value = String(selectedDiscoveryTargetBucket);
            if (discoveryTargetControls) {
                const selectedCount = latestDiscoveries.filter(item => selectedDiscoveryKeys.has(String(item.source_key || ''))).length;
                discoveryTargetControls.classList.toggle('hidden', selectedCount === 0);
            }
            if (list) {
                const visible = filteredDiscoveries();
                if (!visible.length) {
                    list.innerHTML = '<span class="text-xs font-semibold text-slate-400">No discovered parameters yet.</span>';
                    return;
                }
                list.innerHTML = visible.map(item => {
                    const sourceKey = String(item.source_key || '');
                    const checked = selectedDiscoveryKeys.has(sourceKey);
                    const category = discoveryCategoryLabel(item);
                    return `
                        <label class="flex items-start gap-3 p-3 rounded-xl border ${checked ? 'border-blue-300 bg-blue-50/70' : 'border-slate-200 bg-white'} cursor-pointer shadow-sm">
                            <input type="checkbox" ${checked ? 'checked' : ''} onchange="toggleDiscoverySelection('${sourceKey.replace(/'/g, "\\'")}')" class="mt-1 w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <p class="text-sm font-bold text-slate-800">${item.field_label}</p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="px-2 py-1 rounded-full bg-slate-100 text-[9px] font-black uppercase tracking-widest text-slate-500">${category}</span>
                                    </div>
                                </div>
                                <p class="text-[10px] text-slate-500 mt-1">Source key: ${item.source_key || item.field_label}</p>
                            </div>
                        </label>
                    `;
                }).join('');
            }
        }

        async function openProjectLibraryProject(projectId) {
            const detail = document.getElementById('project-library-detail');
            if (!detail) return;
            detail.innerHTML = '<div class="text-center text-slate-400 py-12 text-sm font-bold">Loading project library detail...</div>';
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_library_detail&projectId=${projectId}`);
                const d = await r.json();
                if (!d.ok) throw new Error(d.message || 'Failed to load project library detail');

                const filesHtml = (d.files || []).length
                    ? d.files.map(file => `
                        <div class="p-3 rounded-xl border border-slate-200 bg-white">
                            <p class="text-xs font-bold text-slate-800">${file.FileName}</p>
                            <p class="text-[10px] text-slate-500 mt-1">${displayProjectCategory(file)} • ${file.UploadedAt}</p>
                        </div>
                    `).join('')
                    : '<div class="p-4 text-center border border-dashed border-slate-200 rounded-xl text-slate-400 text-xs font-bold italic">No imported files yet.</div>';

                const fallbackRowColumns = Array.from(new Set((d.rows || []).flatMap(row => Object.keys(row.Metrics || {})))).slice(0, 8);
                const previewColumns = ((d.fields && d.fields.length) ? d.fields : (d.discoveries || []))
                    .slice(0, 8)
                    .map(item => item.field_label || item.source_key)
                    .filter(Boolean);
                const dataColumns = previewColumns.length ? previewColumns : fallbackRowColumns;
                const metricsHtml = (d.rows || []).length
                    ? `
                        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                            <table class="min-w-full text-xs">
                                <thead class="bg-slate-50 text-slate-400 uppercase tracking-widest">
                                    <tr>
                                        <th class="px-3 py-3 text-left">Result</th>
                                        <th class="px-3 py-3 text-left">Testee</th>
                                        ${dataColumns.map(label => `<th class="px-3 py-3 text-left">${label}</th>`).join('')}
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    ${d.rows.slice(0, 8).map(row => {
                                        const cleanMap = {};
                                        Object.entries(row.Metrics || {}).forEach(([key, value]) => {
                                            cleanMap[normalizeMetricLookupKey(key)] = value;
                                        });
                                        return `
                                            <tr class="align-top">
                                                <td class="px-3 py-3">
                                                    <p class="font-bold text-slate-800">#${row.ResultID}</p>
                                                    <p class="text-[10px] text-slate-500 mt-1">${row.DateRecorded || 'No date'}</p>
                                                </td>
                                                <td class="px-3 py-3 text-slate-600 font-semibold">${row.system_athlete_ref || '-'}</td>
                                                ${dataColumns.map(label => {
                                                    const key = normalizeMetricLookupKey(label);
                                                    let val = Object.prototype.hasOwnProperty.call(cleanMap, key) ? cleanMap[key] : undefined;
                                                    if (val === undefined) {
                                                        const fallbackEntry = Object.entries(row.Metrics || {}).find(([rawKey]) => {
                                                            const rawNorm = normalizeMetricLookupKey(rawKey);
                                                            return rawNorm === key || rawNorm.includes(key) || key.includes(rawNorm);
                                                        });
                                                        val = fallbackEntry ? fallbackEntry[1] : '-';
                                                    }
                                                    return `<td class="px-3 py-3 text-slate-700 font-medium">${String(val ?? '-')}</td>`;
                                                }).join('')}
                                            </tr>
                                        `;
                                    }).join('')}
                                </tbody>
                            </table>
                        </div>
                    `
                    : '<div class="p-4 text-center border border-dashed border-slate-200 rounded-xl text-slate-400 text-xs font-bold italic">No project data captured yet.</div>';

                const parameterSource = (d.fields || []).length ? d.fields : (d.discoveries || []);
                const parametersByCategory = parameterSource.reduce((acc, item) => {
                    const bucket = Number(item.field_category ?? 1) === 0 ? 'Demographics' : 'Testing';
                    if (!acc[bucket]) acc[bucket] = [];
                    acc[bucket].push(item);
                    return acc;
                }, {});
                const parametersHtml = Object.keys(parametersByCategory).length
                    ? Object.entries(parametersByCategory).map(([bucket, items]) => `
                        <div class="rounded-xl border border-slate-200 bg-white p-3">
                            <div class="flex items-center justify-between gap-3 mb-3">
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">${bucket}</p>
                                <span class="px-2 py-1 rounded-full bg-slate-100 text-slate-600 text-[10px] font-black uppercase">${items.length}</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                ${items.slice(0, 16).map(item => `<span class="px-2.5 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-[11px] font-semibold text-slate-700">${item.field_label || item.source_key}</span>`).join('')}
                            </div>
                        </div>
                    `).join('')
                    : '<div class="p-4 text-center border border-dashed border-slate-200 rounded-xl text-slate-400 text-xs font-bold italic">No parameters found yet.</div>';

                const statsHtml = `
                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-center">
                            <p class="text-[9px] font-black uppercase tracking-widest text-slate-400">Files</p>
                            <p class="mt-1 text-lg font-black text-slate-800">${Number(d.summary?.file_count || 0)}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-center">
                            <p class="text-[9px] font-black uppercase tracking-widest text-slate-400">Data Rows</p>
                            <p class="mt-1 text-lg font-black text-slate-800">${Number(d.summary?.legacy_result_count || 0)}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-center">
                            <p class="text-[9px] font-black uppercase tracking-widest text-slate-400">Parameters</p>
                            <p class="mt-1 text-lg font-black text-slate-800">${Number(d.summary?.mapped_field_count || d.summary?.discovery_count || 0)}</p>
                        </div>
                    </div>
                `;

                const detailActionHtml = isCentreHeadCreatedProject(d.project)
                    ? `<button onclick="selectProject(${projectId}, 'setup')" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all">${setupActionLabel({ ...d.project, mapped_field_count: d.summary?.mapped_field_count || 0 })}</button>`
                    : `<span class="px-3 py-1 rounded-full bg-slate-100 text-slate-500 text-[10px] font-black uppercase tracking-widest">Uploaded Data Source</span>`;

                detail.innerHTML = `
                    <div class="space-y-6">
                        <div>
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">Library Project</p>
                                    <h3 class="text-lg font-black text-slate-800 mt-1">${d.project.ProjectName}</h3>
                                    <p class="text-[11px] text-slate-500 mt-1">${displayProjectCategory(d.project)} • ${normalizedProjectStatus(d.project.coordination_status)}</p>
                                </div>
                                ${detailActionHtml}
                            </div>
                        </div>
                        ${statsHtml}
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-3">Parameter Categories</p>
                            <div class="space-y-3">${parametersHtml}</div>
                        </div>
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-3">Imported Files</p>
                            <div class="space-y-2 max-h-48 overflow-y-auto">${filesHtml}</div>
                        </div>
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-3">Existing Data</p>
                            <div class="max-h-[22rem] overflow-y-auto">${metricsHtml}</div>
                        </div>
                    </div>
                `;
            } catch (e) {
                detail.innerHTML = `<div class="text-center text-red-500 py-12 text-sm font-bold">${e.message || 'Failed to load project library detail.'}</div>`;
            }
        }

        function updateDiscoverySummary(discoveries = []) {
            const summary = document.getElementById('legacy-discovery-summary');
            const pill = document.getElementById('legacy-discovery-pill');
            const list = document.getElementById('legacy-discovery-list');
            const discoveryTargetControls = document.getElementById('discovery-target-controls');
            const discoveryTargetBucket = document.getElementById('discovery-target-bucket');
            const selectedPill = document.getElementById('setup-selected-pill');
            const setupProjectName = document.getElementById('setup-project-name-display');
            const setupProjectCategory = document.getElementById('setup-project-category-display');
            latestDiscoveries = discoveries;

            if (setupProjectName) setupProjectName.textContent = state.activeProject?.ProjectName || 'Awaiting project';
            if (setupProjectCategory) setupProjectCategory.textContent = displayProjectCategory(state.activeProject);
            if (summary) summary.textContent = discoveries.length
                ? `${discoveries.length} metrics found${latestDiscoveryScope === 'library' ? ' from uploaded project library' : ''}.`
                : 'No metrics found from uploaded data yet.';
            if (pill) pill.textContent = discoveries.length
                ? `${discoveries.length} ${latestDiscoveryScope === 'library' ? 'Library Metrics' : 'Found'}`
                : 'No Data Yet';
            if (selectedPill) selectedPill.textContent = `${hodMappedFields.length} Selected`;
            if (discoveryTargetBucket) discoveryTargetBucket.value = String(selectedDiscoveryTargetBucket);
            if (discoveryTargetControls) {
                const selectedCount = latestDiscoveries.filter(item => selectedDiscoveryKeys.has(String(item.source_key || item.field_label || ''))).length;
                discoveryTargetControls.classList.toggle('hidden', selectedCount === 0);
            }

            const rulesCardTitle = Array.from(document.querySelectorAll('p')).find(el => el.textContent.trim() === 'Workflow Rules');
            if (rulesCardTitle) {
                const card = rulesCardTitle.closest('.p-4');
                if (card) card.classList.add('hidden');
            }

            if (!list) return;
            const visible = filteredDiscoveries();
            if (!visible.length) {
                list.innerHTML = '<div class="rounded-xl border border-dashed border-slate-200 bg-white p-4 text-xs font-semibold text-slate-400">No discovered parameters for this project yet.</div>';
                return;
            }

            list.innerHTML = visible.map(item => {
                const sourceKey = String(item.source_key || item.field_label || '');
                const checked = selectedDiscoveryKeys.has(sourceKey);
                return `
                    <label class="flex items-center gap-3 p-3 rounded-xl border ${checked ? 'border-blue-300 bg-blue-50' : 'border-slate-200 bg-slate-50/50'} cursor-pointer">
                        <input type="checkbox" ${checked ? 'checked' : ''} onchange="toggleDiscoverySelection('${sourceKey.replace(/'/g, "\\'")}')" class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-slate-800">${item.field_label || sourceKey}</p>
                            <p class="text-[10px] text-slate-500 mt-1">${item.dictionary_category || 'Metric'}</p>
                        </div>
                    </label>
                `;
            }).join('');
        }

        function renderBucketFields(bucketId, categoryValue) {
            const container = document.getElementById(bucketId);
            if (!container) return;
            const editable = canEditProjectSchema();
            const rows = hodMappedFields.filter(f => Number(f.field_category ?? (f.is_demographic ? 0 : 1)) === categoryValue);
            if (!rows.length) {
                container.innerHTML = '<div class="p-4 text-center border border-dashed border-slate-200 rounded-xl text-slate-400 text-xs font-bold italic">No parameters in this bucket.</div>';
                return;
            }
            container.innerHTML = rows.map((f) => {
                const absoluteIndex = hodMappedFields.indexOf(f);
                const label = f.field_label || f.label || 'Untitled';
                const fieldType = f.field_type || f.type || 'text';
                const bucketValue = Number(f.field_category ?? (f.is_demographic ? 0 : 1));
                return `
                    <div data-field-index="${absoluteIndex}" class="p-4 bg-white border border-slate-200 rounded-xl shadow-sm space-y-3 overflow-visible">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex-1">
                                <p class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1">Parameter</p>
                                ${editable ? `<input type="text" value="${label}" oninput="updateMappedField(${absoluteIndex}, 'field_label', this.value)" onclick="event.stopPropagation()" onmousedown="event.stopPropagation()" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-bold outline-none focus:ring-2 focus:ring-blue-500 relative z-10">` : `<p class="text-xs font-bold text-slate-800">${label}</p>`}
                            </div>
                            <div class="flex gap-2">
                                <button type="button" onclick="viewMappedField(${absoluteIndex})" class="px-2 py-1 rounded-lg bg-slate-100 text-slate-600 text-[10px] font-black uppercase">View</button>
                                ${editable ? `<button type="button" onclick="focusMappedField(${absoluteIndex})" class="px-2 py-1 rounded-lg bg-amber-50 text-amber-700 text-[10px] font-black uppercase">Edit</button>` : ''}
                                ${editable ? `<button type="button" onclick="removeMappedField(${absoluteIndex})" class="px-2 py-1 rounded-lg bg-red-50 text-red-600 text-[10px] font-black uppercase">Remove</button>` : ''}
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <label class="block text-[10px] font-black uppercase text-slate-500 tracking-widest">Type
                                <select onchange="updateMappedField(${absoluteIndex}, 'field_type', this.value)" onclick="event.stopPropagation()" onmousedown="event.stopPropagation()" ${editable ? '' : 'disabled'} class="mt-1 w-full min-h-[42px] px-3 py-2 bg-white border border-slate-300 rounded-lg text-[12px] font-bold text-slate-700 shadow-sm outline-none focus:ring-2 focus:ring-blue-500 relative z-20 ${editable ? '' : 'opacity-60'}">
                                    <option value="text" ${fieldType === 'text' ? 'selected' : ''}>Text</option>
                                    <option value="number" ${fieldType === 'number' ? 'selected' : ''}>Number</option>
                                    <option value="date" ${fieldType === 'date' ? 'selected' : ''}>Date</option>
                                    <option value="email" ${fieldType === 'email' ? 'selected' : ''}>Email</option>
                                </select>
                            </label>
                            <label class="block text-[10px] font-black uppercase text-slate-500 tracking-widest">Required
                                <select onchange="updateMappedField(${absoluteIndex}, 'is_mandatory', Number(this.value))" onclick="event.stopPropagation()" onmousedown="event.stopPropagation()" ${editable ? '' : 'disabled'} class="mt-1 w-full min-h-[42px] px-3 py-2 bg-white border border-slate-300 rounded-lg text-[12px] font-bold text-slate-700 shadow-sm outline-none focus:ring-2 focus:ring-blue-500 relative z-20 ${editable ? '' : 'opacity-60'}">
                                    <option value="0" ${Number(f.is_mandatory) ? '' : 'selected'}>Optional</option>
                                    <option value="1" ${Number(f.is_mandatory) ? 'selected' : ''}>Required</option>
                                </select>
                            </label>
                            <label class="block text-[10px] font-black uppercase text-slate-500 tracking-widest">Bucket
                                <select onchange="moveMappedField(${absoluteIndex}, Number(this.value))" onclick="event.stopPropagation()" onmousedown="event.stopPropagation()" ${editable ? '' : 'disabled'} class="mt-1 w-full min-h-[42px] px-3 py-2 bg-white border border-slate-300 rounded-lg text-[12px] font-bold text-slate-700 shadow-sm outline-none focus:ring-2 focus:ring-blue-500 relative z-20 ${editable ? '' : 'opacity-60'}">
                                    <option value="0" ${bucketValue === 0 ? 'selected' : ''}>Demographics</option>
                                    <option value="1" ${bucketValue === 1 ? 'selected' : ''}>Testing</option>
                                </select>
                            </label>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function renderHODFields(discoveries = []) {
            const editable = canEditProjectSchema();
            updateDiscoverySummary(discoveries);
            renderBucketFields('bucket-demo-fields', 0);
            renderBucketFields('bucket-testing-fields', 1);
            document.querySelectorAll('[onclick^="addCustomFieldToBucket"]').forEach((btn) => {
                btn.classList.toggle('hidden', !editable);
            });
            ['setup-discovery-category-filter', 'setup-discovery-search', 'discovery-target-bucket', 'dict-search-input', 'dict-target-bucket'].forEach((id) => {
                const el = document.getElementById(id);
                if (el) el.disabled = !editable;
            });
            document.querySelectorAll('[onclick="toggleAllDisplayedDiscoveries()"], [onclick="addSelectedDiscoveries()"], [onclick="addSelectedDictionaryParam()"]').forEach((btn) => {
                btn.disabled = !editable;
                btn.classList.toggle('opacity-60', !editable);
                btn.classList.toggle('cursor-not-allowed', !editable);
            });
            const submitBtn = document.getElementById('setup-submit-btn');
            if (submitBtn) {
                submitBtn.textContent = setupSubmitLabel();
                const status = currentWorkflowStatus();
                const isCentreHeadApproveStage = state.isCH && !state.isIT && status === 'Awaiting Centre Head Approval';
                // Centre Head should be able to click "Approve" even though fields are read-only.
                const allowSubmitWhenReadOnly = isCentreHeadApproveStage;
                const needsFields = !isCentreHeadApproveStage;
                submitBtn.disabled = (!allowSubmitWhenReadOnly ? !editable : false) || (needsFields && !hodMappedFields.length);
                submitBtn.classList.toggle('opacity-60', submitBtn.disabled);
            }
        }

        async function updateMappedField(index, key, value) {
            if (!hodMappedFields[index]) return;
            hodMappedFields[index][key] = value;
            if (key === 'field_type') hodMappedFields[index].type = value;
            if (key === 'field_category') hodMappedFields[index].is_demographic = Number(value) === 0 ? 1 : 0;
            queueSchemaPersist();
        }

        async function moveMappedField(index, categoryValue) {
            if (!hodMappedFields[index]) return;
            hodMappedFields[index].field_category = Number(categoryValue);
            hodMappedFields[index].is_demographic = Number(categoryValue) === 0 ? 1 : 0;
            renderHODFields(latestDiscoveries);
            queueSchemaPersist();
        }

        function focusMappedField(index) {
            const card = document.querySelector(`[data-field-index="${index}"]`);
            const input = card?.querySelector('input[type="text"]');
            if (!input) return;
            input.focus();
            if (typeof input.select === 'function') input.select();
        }

        function viewMappedField(index) {
            const f = hodMappedFields[index];
            alert(`Field: ${f.field_label || f.label}\nType: ${f.field_type || f.type || 'text'}\nBucket: ${Number(f.field_category ?? 1) === 0 ? 'Demographics' : 'Testing'}`);
        }

        async function removeMappedField(index) {
            const f = hodMappedFields[index];
            if (!confirm(`Remove "${f.field_label || f.label}" from this project?`)) return;
            hodMappedFields.splice(index, 1);
            renderHODFields(latestDiscoveries);
            await flushSchemaPersist();
        }

        async function actionSaveHODParams() {
            const btn = document.getElementById('setup-submit-btn');
            if (!btn || btn.disabled) return;
            if (!hodMappedFields.length) {
                const status = currentWorkflowStatus();
                const isCentreHeadApproveStage = state.isCH && !state.isIT && status === 'Awaiting Centre Head Approval';
                if (!isCentreHeadApproveStage) return alert('Add at least one parameter');
            }
            btn.disabled = true;
            btn.textContent = 'Saving...';
            try {
                const status = currentWorkflowStatus();
                const isCentreHeadApproveStage = state.isCH && !state.isIT && status === 'Awaiting Centre Head Approval';
                if (isCentreHeadApproveStage) {
                    // Centre Head review: read-only inputs, but "Approve" should move the project to Verified.
                    const r = await fetch('api_dynamic_handler.php', {
                        method: 'POST',
                        body: new URLSearchParams({ action: 'centre_head_approve_parameters', projectId: state.activeProjectId })
                    });
                    const d = await r.json();
                    alert(d.message || 'Approval failed');
                    if (d.ok) {
                        await loadProjects();
                        await selectProject(state.activeProjectId, 'coordination');
                    }
                    return;
                }

                const saveResp = await flushSchemaPersist();
                if (!saveResp.ok) throw new Error(saveResp.message || 'Save failed');
                let d = { ok: true, message: 'Project schema saved.' };
                if (status === 'Awaiting Lead Refinement') {
                    const r = await fetch('api_dynamic_handler.php', {
                        method: 'POST',
                        body: new URLSearchParams({ action: 'submit_lead_refinement', projectId: state.activeProjectId })
                    });
                    d = await r.json();
                } else if (status !== 'Awaiting Centre Head Approval' && status !== 'Live') {
                    const r = await fetch('api_dynamic_handler.php', {
                        method: 'POST',
                        body: new URLSearchParams({ action: 'submit_hod_params', projectId: state.activeProjectId })
                    });
                    d = await r.json();
                }
                alert(d.message || 'Project schema submitted.');
                await loadProjects();
                await selectProject(state.activeProjectId, 'setup');
            } catch (e) {
                alert(e.message || 'Save failed');
            } finally {
                btn.disabled = false;
                btn.textContent = setupSubmitLabel();
            }
        }

        async function loadHODMappedFields() {
            const requestedProjectId = Number(state.activeProjectId || 0);
            if (!requestedProjectId) return;
            // Prevent showing stale fields while the new project's mapping is loading.
            hodMappedFields = [];
            latestDiscoveries = [];
            latestDiscoveryScope = 'project';
            state.setupCanEdit = false;
            renderHODFields();
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_parameter_mapping&projectId=${requestedProjectId}`);
                const d = await r.json();
                if (d.ok) {
                    // If the user switched projects while this request was in-flight, ignore it.
                    if (Number(state.activeProjectId || 0) !== requestedProjectId) return;
                    state.setupCanEdit = Boolean(d.permissions?.can_manage);
                    latestDiscoveryScope = d.discovery_scope || 'project';
                    hodMappedFields = d.fields || [];
                    latestDiscoveries = (d.discoveries && d.discoveries.length)
                        ? d.discoveries
                        : hodMappedFields.map(field => ({
                            source_key: field.source_key || field.field_label || field.label || '',
                            field_label: field.field_label || field.label || '',
                            field_type: field.field_type || field.type || 'text',
                            ParameterID: field.ParameterID || 0,
                            dictionary_category: field.dictionary_category || '',
                            visibility_level: Number(field.field_category ?? (field.is_demographic ? 0 : 1)) === 0 ? 'Public' : 'Specialist',
                            field_category: Number(field.field_category ?? (field.is_demographic ? 0 : 1)),
                            source_origin: field.source_origin || 'existing',
                            discovery_count: 1
                        }));
                    renderHODFields(latestDiscoveries);
                }
            } catch (e) {
                console.error('Failed to load fields', e);
                latestDiscoveryScope = 'project';
                latestDiscoveries = [];
                hodMappedFields = [];
                renderHODFields();
            }
        }

        async function actionApproveProject() {
            const status = currentWorkflowStatus();
            const actionName = (status === 'Verified')
                ? 'centre_head_go_live_without_publish'
                : 'approve_project_workflow';
            const formData = new FormData();
            formData.append('action', actionName);
            formData.append('projectId', state.activeProjectId);
            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: formData });
            const d = await r.json();
            alert(d.message);
            if (d.ok) {
                await loadProjects();
                await selectProject(state.activeProjectId);
            }
        }

        function toggleDemographicEdit() {
            showToast('Demographic data is read-only during testing.');
        }

        function renderBridgeUI() {
            const demoContainer = document.getElementById('bridge-demographic-container');
            const testForm = document.getElementById('bridge-testing-form');
            const editBtn = document.getElementById('btn-edit-demo');
            if (editBtn) editBtn.classList.add('hidden');
            demoContainer.innerHTML = Object.keys(bridgeState.activeDemo || {}).map(key => `
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">${key}</label>
                    <p class="text-sm font-bold text-slate-700 break-words">${bridgeState.activeDemo[key] || '—'}</p>
                </div>
            `).join('');
            testForm.innerHTML = (bridgeState.testingFields || []).map(f => `
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700">${f.field_label}${f.is_mandatory ? ' *' : ''}</label>
                    <input type="${f.field_type === 'number' ? 'number' : 'text'}"
                           name="field_${f.id}"
                           data-label="${f.field_label}"
                           class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all text-sm font-semibold"
                           ${f.is_mandatory ? 'required' : ''}>
                </div>
            `).join('');
        }

        let explorerInitialized = false;
        let currentProjectResults = null;
        let currentProjectParams = null;
        let currentExplorerFilteredResults = [];
        let explorerCurrentPage = 1;
        const EXPLORER_PAGE_SIZE = 100;
        const EXPLORER_COLUMN_SCAN_LIMIT = 250;

        async function openProjectLibraryProject(projectId) {
            switchTab('explorer');
            await loadExplorer();
            const projectSelect = document.getElementById('explorer-project-select');
            if (projectSelect) {
                projectSelect.value = String(projectId || '');
                loadExplorerFiles();
                loadExplorerKPIs();
            }
        }

        async function loadExplorer() {
            if (!explorerInitialized) {
                explorerInitialized = true;
            }
            syncExplorerProjectOptions();
            syncTesteeProjectOptions();
            const projectSelect = document.getElementById('explorer-project-select');
            if (projectSelect && !projectSelect.value) {
                const preferred = preferredExplorerProjectId();
                if (preferred) projectSelect.value = preferred;
            }
            if (projectSelect && projectSelect.value) {
                loadExplorerFiles();
            } else {
                loadExplorerKPIs();
            }
        }

        function projectHasExplorerData(project) {
            return Number(project?.file_count || 0) > 0 || Number(project?.legacy_result_count || 0) > 0;
        }

        function explorerEligibleProjects() {
            const seen = new Set();
            return visibleProjectsForCurrentView().filter(project => {
                if (!projectHasExplorerData(project)) return false;
                const projectId = String(project?.ProjectID || '');
                if (!projectId || seen.has(projectId)) return false;
                seen.add(projectId);
                return true;
            });
        }

        function preferredExplorerProjectId() {
            const projects = explorerEligibleProjects();
            if (!projects.length) return '';

            const activeProjectId = String(state.activeProjectId || '');
            if (activeProjectId && projects.some(project => String(project.ProjectID || '') === activeProjectId)) {
                return activeProjectId;
            }

            const christProject = projects.find(project => String(project.ProjectName || '').toLowerCase().includes('christ'));
            if (christProject) return String(christProject.ProjectID || '');

            return String(projects[0].ProjectID || '');
        }

        function registrationLinkProjects() {
            const seen = new Set();
            return visibleProjectsForCurrentView().filter(project => {
                const projectId = String(project?.ProjectID || '');
                if (!projectId || seen.has(projectId)) return false;
                const hasRegistrationLink = String(project?.slug || '').trim() !== '';
                const isPublished = String(project?.status || '').trim().toLowerCase() === 'published';
                const hasRegistrations = Number(project?.testee_count || 0) > 0;
                if (!hasRegistrationLink && !isPublished && !hasRegistrations) return false;
                seen.add(projectId);
                return true;
            });
        }

        function registrationProjectOptionLabel(project) {
            const name = project?.ProjectName || 'Project';
            const registrations = Number(project?.testee_count || 0);
            return registrations > 0 ? `${name} (${registrations} submissions)` : name;
        }

        function preferredTesteeProjectId() {
            const projects = registrationLinkProjects();
            if (!projects.length) return '';

            const activeProjectId = String(state.activeProjectId || '');
            if (activeProjectId && projects.some(project => String(project.ProjectID || '') === activeProjectId)) {
                return activeProjectId;
            }

            const withRegistrations = projects.find(project => Number(project?.testee_count || 0) > 0);
            if (withRegistrations) return String(withRegistrations.ProjectID || '');

            return String(projects[0].ProjectID || '');
        }

        function preferredEntryProjectId() {
            const projects = visibleProjectsForCurrentView();
            if (!projects.length) return '';
            const activeProjectId = String(state.activeProjectId || '');
            if (activeProjectId && projects.some(project => String(project.ProjectID || '') === activeProjectId)) {
                return activeProjectId;
            }
            return String(projects[0].ProjectID || '');
        }

        function explorerProjectOptionLabel(project) {
            const name = project?.ProjectName || 'Project';
            const files = Number(project?.file_count || 0);
            const rows = Number(project?.legacy_result_count || 0);
            const parts = [];
            if (files > 0) parts.push(`${files} file${files === 1 ? '' : 's'}`);
            if (rows > 0) parts.push(`${rows} row${rows === 1 ? '' : 's'}`);
            return parts.length ? `${name} • ${parts.join(' • ')}` : name;
        }

        function syncExplorerProjectOptions() {
            const select = document.getElementById('explorer-project-select');
            if (!select) return;
            const current = select.value;
            select.innerHTML = '<option value="">-- Choose a Project --</option>';
            explorerEligibleProjects().forEach(p => {
                const option = document.createElement('option');
                option.value = String(p.ProjectID || '');
                option.textContent = explorerProjectOptionLabel(p);
                select.appendChild(option);
            });
            if (current && Array.from(select.options).some(opt => opt.value === current)) {
                select.value = current;
            } else {
                const preferred = preferredExplorerProjectId();
                if (preferred && Array.from(select.options).some(opt => opt.value === preferred)) {
                    select.value = preferred;
                }
            }
        }

        function syncTesteeProjectOptions() {
            const select = document.getElementById('it-testee-project-select');
            if (!select) return;
            const current = select.value;
            select.innerHTML = '<option value="">-- Select Project --</option>';
            registrationLinkProjects().forEach(p => {
                const option = document.createElement('option');
                option.value = String(p.ProjectID || '');
                option.textContent = registrationProjectOptionLabel(p);
                select.appendChild(option);
            });
            if (current && Array.from(select.options).some(opt => opt.value === current)) {
                select.value = current;
            } else {
                const preferred = preferredTesteeProjectId();
                if (preferred && Array.from(select.options).some(opt => opt.value === preferred)) {
                    select.value = preferred;
                }
            }
        }

        function syncEntryProjectOptions() {
            const entrySelect = document.getElementById('entry-project-select');
            const testerSelect = document.getElementById('tester-project-select');
            const entryCurrent = entrySelect?.value || '';
            const testerCurrent = testerSelect?.value || '';

            if (entrySelect) {
                entrySelect.innerHTML = '<option value="">-- Choose a Project --</option>';
                const candidates = visibleProjectsForCurrentView().filter(project => {
                    if (!state.isSpecialist) return true;
                    return String(project.status || '').toLowerCase() === 'published';
                });
                candidates.forEach(project => {
                    const option = document.createElement('option');
                    option.value = String(project.ProjectID || '');
                    option.textContent = project.ProjectName || 'Project';
                    entrySelect.appendChild(option);
                });
                if (entryCurrent && Array.from(entrySelect.options).some(opt => opt.value === entryCurrent)) {
                    entrySelect.value = entryCurrent;
                } else {
                    const preferred = preferredEntryProjectId();
                    if (preferred && Array.from(entrySelect.options).some(opt => opt.value === preferred)) {
                        entrySelect.value = preferred;
                    }
                }
            }

            if (testerSelect) {
                testerSelect.innerHTML = '<option value="">-- Choose Project --</option>';
                registrationLinkProjects().forEach(project => {
                    const option = document.createElement('option');
                    option.value = String(project.ProjectID || '');
                    option.textContent = registrationProjectOptionLabel(project);
                    testerSelect.appendChild(option);
                });
                if (testerCurrent && Array.from(testerSelect.options).some(opt => opt.value === testerCurrent)) {
                    testerSelect.value = testerCurrent;
                } else {
                    const preferred = preferredTesteeProjectId();
                    if (preferred && Array.from(testerSelect.options).some(opt => opt.value === preferred)) {
                        testerSelect.value = preferred;
                    }
                }
            }
        }

        function loadAthletes() {
            fetch('api_dynamic_handler.php?action=get_athletes')
                .then(r => r.json())
                .then(data => {
                    const select = document.getElementById('entry-athlete-select');
                    if (!select) return;
                    select.innerHTML = '<option value="">-- Choose Athlete --</option>';
                    if (!data.ok || !Array.isArray(data.athletes)) return;
                    data.athletes.forEach(athlete => {
                        const option = document.createElement('option');
                        option.value = athlete.AthleteID;
                        option.textContent = athlete.AthleteName + (athlete.AthleteEmail ? ` (${athlete.AthleteEmail})` : '');
                        select.appendChild(option);
                    });
                })
                .catch(err => console.error('Athletes load failed', err));
        }

        function loadProjectForm() {
            const projectId = (document.getElementById('entry-project-select') || {}).value || '';
            const container = document.getElementById('dynamic-form-container');
            const label = document.getElementById('current-project-label');
            const categorySelect = document.getElementById('entry-category-select');

            if (!projectId) {
                currentEntryParams = [];
                if (container) container.classList.add('hidden');
                return;
            }

            fetch(`api_dynamic_handler.php?action=get_project_params&projectId=${encodeURIComponent(projectId)}`)
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) throw new Error(data.message || 'Failed to load project parameters.');
                    currentEntryParams = Array.isArray(data.parameters) ? data.parameters : [];
                    if (label) {
                        const selectedOption = document.querySelector(`#entry-project-select option[value="${projectId}"]`);
                        label.textContent = selectedOption ? selectedOption.textContent : 'Selected Project';
                    }
                    if (categorySelect) categorySelect.value = '';
                    renderEntryForm();
                    if (container) container.classList.remove('hidden');
                })
                .catch(err => {
                    console.error('Project form load failed', err);
                    currentEntryParams = [];
                    if (container) container.classList.add('hidden');
                });
        }

        function renderEntryForm() {
            const form = document.getElementById('manual-entry-form');
            const categorySelect = document.getElementById('entry-category-select');
            if (!form) return;
            const selectedCategory = String(categorySelect?.value || '').toLowerCase();
            form.innerHTML = '';

            const filteredParams = currentEntryParams.filter(param => {
                if (!selectedCategory) return true;
                const category = String(param.Category || 'Physical').toLowerCase();
                return category === selectedCategory;
            });

            if (!filteredParams.length) {
                form.innerHTML = '<p class="col-span-full py-4 text-center text-slate-400 font-medium tracking-wide">No metrics map to this context.</p>';
                return;
            }

            filteredParams.forEach(param => {
                const field = document.createElement('div');
                field.innerHTML = `
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">${param.ParameterName}</label>
                    <input type="number" step="any" data-pname="${param.ParameterName}" class="metric-input w-full px-4 py-2 bg-white border border-slate-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none shadow-sm transition-all duration-200">
                `;
                form.appendChild(field);
            });
        }

        function saveManualResult() {
            const projectId = (document.getElementById('entry-project-select') || {}).value || '';
            const athleteId = (document.getElementById('entry-athlete-select') || {}).value || '';
            const fileId = (document.getElementById('entry-file-select') || {}).value || '';

            if (!projectId || !athleteId) {
                alert('Select Project and Athlete.');
                return;
            }

            const metrics = {};
            document.querySelectorAll('.metric-input').forEach(input => {
                metrics[input.dataset.pname] = input.value;
            });

            const formData = new FormData();
            formData.append('action', 'save_manual_result');
            formData.append('projectId', projectId);
            formData.append('athleteId', athleteId);
            if (fileId) formData.append('fileId', fileId);
            Object.entries(metrics).forEach(([key, value]) => {
                formData.append(`metrics[${key}]`, value);
            });

            fetch('api_dynamic_handler.php', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) throw new Error(data.message || 'Failed to save test results.');
                    alert('Data saved successfully!');
                    document.getElementById('manual-entry-form')?.reset();
                })
                .catch(err => alert(err.message || 'Could not save test results.'));
        }

        function onTesterProjectChange() {
            const projectId = String((document.getElementById('tester-project-select') || {}).value || '');
            const testeeSelect = document.getElementById('tester-testee-select');
            const form = document.getElementById('tester-entry-form');
            const exportBtn = document.getElementById('tester-export-btn');
            const searchInput = document.getElementById('tester-testee-id-search');

            testerFields = [];
            testerResultsCache = [];
            testerTesteesCache = [];
            testerSelectedTestee = null;
            testerDemographicFields = [];

            if (exportBtn) exportBtn.disabled = true;
            if (searchInput) searchInput.value = '';
            if (testeeSelect) testeeSelect.innerHTML = '<option value="">-- Choose Testee --</option>';
            if (form) form.innerHTML = '';
            renderTesterDemographics(null);

            if (!projectId) {
                renderTesterResults([], []);
                return;
            }

            fetch(`api_dynamic_handler.php?action=get_project_testees&projectId=${encodeURIComponent(projectId)}`)
                .then(r => r.json())
                .then(data => {
                    if (!testeeSelect || !data.ok || !Array.isArray(data.rows)) return;
                    testerTesteesCache = data.rows;
                    testerDemographicFields = Array.isArray(data.demographic_fields) ? data.demographic_fields : [];
                    data.rows.forEach(testee => {
                        const option = document.createElement('option');
                        option.value = testee.id;
                        option.textContent = (testee.unique_testee_id || '-') + ' · ' + (testee.full_name || '');
                        testeeSelect.appendChild(option);
                    });
                });

            fetch(`api_dynamic_handler.php?action=get_project_testing_fields&projectId=${encodeURIComponent(projectId)}`)
                .then(r => r.json())
                .then(data => {
                    testerFields = (data.ok && Array.isArray(data.fields)) ? data.fields : [];
                    renderTesterFormFields();
                    loadTesterResultsForProject(projectId);
                })
                .catch(() => {
                    testerFields = [];
                    renderTesterFormFields();
                    renderTesterResults([], []);
                });
        }

        function onTesterTesteeChange() {
            const select = document.getElementById('tester-testee-select');
            const registrationId = Number((select || {}).value || 0);
            if (!registrationId) {
                testerSelectedTestee = null;
                renderTesterDemographics(null);
                return;
            }
            const row = testerTesteesCache.find(testee => Number(testee.id) === registrationId) || null;
            testerSelectedTestee = row;
            renderTesterDemographics(row);
        }

        function searchTesterByUniqueId() {
            const input = document.getElementById('tester-testee-id-search');
            const select = document.getElementById('tester-testee-select');
            const value = String((input || {}).value || '').trim().toLowerCase();
            if (!value) {
                alert('Enter Testee ID to search.');
                return;
            }
            const found = testerTesteesCache.find(testee => String(testee.unique_testee_id || '').toLowerCase() === value);
            if (!found || !select) {
                alert('No testee found for this ID in selected project.');
                return;
            }
            select.value = String(found.id);
            testerSelectedTestee = found;
            onTesterTesteeChange();
        }

        function renderTesterDemographics(testeeRow) {
            const panel = document.getElementById('tester-demographics-panel');
            const body = document.getElementById('tester-demographics-body');
            if (!panel || !body) return;
            body.innerHTML = '';
            if (!testeeRow) {
                panel.classList.add('hidden');
                return;
            }

            const escapeHtml = (value) => String(value == null ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
            const demographics = testeeRow.project_demographics && typeof testeeRow.project_demographics === 'object'
                ? testeeRow.project_demographics
                : {};
            const configuredFields = Array.isArray(testerDemographicFields) ? testerDemographicFields : [];
            const demographicValueForField = (label) => {
                const exactValue = demographics[label];
                if (exactValue != null) return exactValue;
                const normalized = String(label || '').trim().toLowerCase();
                if (normalized === 'name') return testeeRow.full_name || '';
                if (normalized === 'phone') return testeeRow.phone || '';
                if (normalized === 'email') return testeeRow.email || '';
                if (normalized === 'unique id') return testeeRow.unique_testee_id || '';

                const matchingKey = Object.keys(demographics).find((key) => String(key || '').trim().toLowerCase() === normalized);
                return matchingKey ? demographics[matchingKey] : '';
            };

            configuredFields.forEach((fieldLabel) => {
                const normalized = String(fieldLabel || '').trim().toLowerCase();
                if (!normalized) return;
                const isUniqueId = normalized === 'unique id';
                const card = document.createElement('div');
                card.className = 'bg-white border border-emerald-100 rounded-lg p-3';
                card.innerHTML = `
                    <p class="text-[10px] uppercase tracking-wider font-bold text-emerald-700">${escapeHtml(fieldLabel)}</p>
                    <input type="text" class="tester-demographic-input" data-key="${escapeHtml(fieldLabel)}" value="${escapeHtml(demographicValueForField(fieldLabel))}" ${isUniqueId ? 'readonly style="background:#f8fafc;"' : ''}>
                `;
                body.appendChild(card);
            });

            panel.classList.remove('hidden');
        }

        function renderTesterFormFields() {
            const form = document.getElementById('tester-entry-form');
            if (!form) return;
            form.innerHTML = '';
            if (!testerFields.length) {
                form.innerHTML = '<p class="text-slate-400 text-sm col-span-full">No testing parameters configured. Mark project fields as non-demographic in Parameter Setup.</p>';
                return;
            }

            testerFields.forEach(field => {
                const wrap = document.createElement('div');
                const fieldType = String(field.field_type || 'text').toLowerCase();
                const inputType = ['number', 'date', 'email', 'tel', 'text'].includes(fieldType) ? fieldType : 'text';
                wrap.innerHTML = `
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">${field.field_label}${Number(field.is_mandatory) ? ' *' : ''}</label>
                    <input type="${inputType}" data-field-id="${field.id}" data-field-label="${String(field.field_label || '').replace(/"/g, '&quot;')}" class="tester-metric-input w-full px-4 py-2 bg-white border border-slate-200 rounded-lg focus:ring-2 focus:ring-emerald-500 outline-none" ${Number(field.is_mandatory) ? 'required' : ''}>
                `;
                form.appendChild(wrap);
            });
        }

        function saveTesterDataEntry() {
            const projectId = String((document.getElementById('tester-project-select') || {}).value || '');
            const registrationId = String((document.getElementById('tester-testee-select') || {}).value || '');
            if (!projectId || !registrationId) {
                alert('Select project and testee.');
                return;
            }

            const metrics = {};
            let missing = '';
            document.querySelectorAll('.tester-metric-input').forEach(input => {
                const label = input.getAttribute('data-field-label') || '';
                const value = String(input.value || '').trim();
                if (input.hasAttribute('required') && value === '' && !missing) {
                    missing = label || 'Required field';
                }
                metrics[label || ('field_' + (input.getAttribute('data-field-id') || ''))] = value;
            });
            if (missing) {
                alert('Please fill mandatory field: ' + missing);
                return;
            }

            const demographics = {};
            let fullName = '';
            let phone = '';
            let email = '';
            document.querySelectorAll('.tester-demographic-input').forEach(input => {
                const key = String(input.getAttribute('data-key') || '').trim();
                const value = String(input.value || '').trim();
                if (!key || key === 'Unique ID') return;
                if (key === 'Name') fullName = value;
                if (key === 'Phone') phone = value;
                if (key === 'Email') email = value;
                demographics[key] = value;
            });

            const demographicsRequest = new FormData();
            demographicsRequest.append('action', 'update_project_testee_demographics');
            demographicsRequest.append('projectId', projectId);
            demographicsRequest.append('registrationId', registrationId);
            demographicsRequest.append('full_name', fullName);
            demographicsRequest.append('phone', phone);
            demographicsRequest.append('email', email);
            demographicsRequest.append('demographics_json', JSON.stringify(demographics));

            const metricsRequest = new FormData();
            metricsRequest.append('action', 'save_project_testee_result');
            metricsRequest.append('projectId', projectId);
            metricsRequest.append('registrationId', registrationId);
            metricsRequest.append('metrics_json', JSON.stringify(metrics));

            fetch('api_dynamic_handler.php', { method: 'POST', body: demographicsRequest })
                .then(r => r.json())
                .then(demoResult => {
                    if (!demoResult.ok) throw new Error(demoResult.message || 'Failed to save demographics.');
                    return fetch('api_dynamic_handler.php', { method: 'POST', body: metricsRequest });
                })
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) throw new Error(data.message || 'Failed to save metrics.');
                    alert('This testee entry was saved successfully.');
                    document.querySelectorAll('.tester-metric-input').forEach(input => input.value = '');
                    const registrationIdNum = Number(registrationId);
                    const row = testerTesteesCache.find(testee => Number(testee.id) === registrationIdNum);
                    if (row) {
                        row.full_name = fullName || row.full_name;
                        row.phone = phone || row.phone;
                        row.email = email || row.email;
                        row.project_demographics = demographics;
                        testerSelectedTestee = row;
                        renderTesterDemographics(row);
                        const dropdown = document.getElementById('tester-testee-select');
                        if (dropdown) {
                            const option = Array.from(dropdown.options).find(opt => Number(opt.value) === registrationIdNum);
                            if (option) option.textContent = (row.unique_testee_id || '-') + ' · ' + (row.full_name || '');
                        }
                    }
                    loadTesterResultsForProject(projectId);
                })
                .catch(err => alert(err.message || 'Could not save complete form.'));
        }

        function finalizeTesterEntries() {
            const projectId = String((document.getElementById('tester-project-select') || {}).value || '');
            if (!projectId) {
                alert('Select a project first.');
                return;
            }
            if (!testerResultsCache.length) {
                alert('Save at least one testee entry first.');
                return;
            }

            const explorerProjectSelect = document.getElementById('explorer-project-select');
            if (explorerProjectSelect) {
                explorerProjectSelect.value = projectId;
            }
            switchTab('explorer');

            setTimeout(() => {
                loadExplorerFiles();
                loadExplorerKPIs();
                const fileSelect = document.getElementById('explorer-file-select');
                if (fileSelect) {
                    fileSelect.value = 'all';
                }
                loadProjectData();
            }, 0);
        }

        function loadTesterResultsForProject(projectId) {
            fetch(`api_dynamic_handler.php?action=get_project_testee_results&projectId=${encodeURIComponent(projectId)}`)
                .then(r => r.json())
                .then(data => {
                    testerResultsCache = (data.ok && Array.isArray(data.rows)) ? data.rows : [];
                    if (Array.isArray(data.demographic_fields)) {
                        testerDemographicFields = data.demographic_fields;
                    }
                    renderTesterResults(testerResultsCache, testerFields);
                    const exportBtn = document.getElementById('tester-export-btn');
                    if (exportBtn) exportBtn.disabled = testerResultsCache.length === 0;
                })
                .catch(() => {
                    testerResultsCache = [];
                    renderTesterResults([], testerFields);
                    const exportBtn = document.getElementById('tester-export-btn');
                    if (exportBtn) exportBtn.disabled = true;
                });
        }

        function renderTesterResults(rows, fields) {
            const thead = document.getElementById('tester-results-thead');
            const tbody = document.getElementById('tester-results-tbody');
            if (!thead || !tbody) return;
            const demographicHeaders = (testerDemographicFields || []).filter(Boolean);
            const metricHeaders = (fields || []).map(field => field.field_label || 'Metric');
            const headers = ['Unique ID'].concat(demographicHeaders, ['Entered At'], metricHeaders);
            thead.innerHTML = '<tr>' + headers.map(header => `<th class="p-3">${header}</th>`).join('') + '</tr>';
            if (!rows || !rows.length) {
                tbody.innerHTML = `<tr><td class="p-4 text-slate-400" colspan="${headers.length}">No tester entries yet.</td></tr>`;
                return;
            }

            tbody.innerHTML = '';
            rows.forEach(row => {
                const tr = document.createElement('tr');
                const demographics = row.project_demographics && typeof row.project_demographics === 'object'
                    ? row.project_demographics
                    : {};
                const demographicValues = demographicHeaders.map((header) => {
                    const direct = demographics[header];
                    if (direct != null && direct !== '') return direct;
                    const normalized = String(header || '').trim().toLowerCase();
                    if (normalized === 'name') return row.full_name || '-';
                    if (normalized === 'phone') return row.phone || '-';
                    if (normalized === 'email') return row.email || '-';
                    if (normalized === 'unique id') return row.testee_unique_id || '-';
                    const matchKey = Object.keys(demographics).find((key) => String(key || '').trim().toLowerCase() === normalized);
                    return matchKey && demographics[matchKey] !== '' ? demographics[matchKey] : '-';
                });
                const columns = [row.testee_unique_id || '-'].concat(demographicValues, [row.created_at || '-']);
                (fields || []).forEach(field => {
                    const key = field.field_label || '';
                    const value = (row.metrics && Object.prototype.hasOwnProperty.call(row.metrics, key)) ? row.metrics[key] : '-';
                    columns.push(value === '' ? '-' : value);
                });
                tr.innerHTML = columns.map(value => `<td class="p-3 text-slate-600">${String(value)}</td>`).join('');
                tbody.appendChild(tr);
            });
        }

        function exportTesterDataEntry() {
            if (!testerResultsCache.length) {
                alert('No rows to export.');
                return;
            }
            const projectSelect = document.getElementById('tester-project-select');
            const projectName = (projectSelect && projectSelect.options[projectSelect.selectedIndex])
                ? projectSelect.options[projectSelect.selectedIndex].textContent
                : 'project';
            const demographicHeaders = (testerDemographicFields || []).filter(Boolean);
            const labels = (testerFields || []).map(field => field.field_label || 'Metric');
            const header = ['Unique ID'].concat(demographicHeaders, ['Entered At'], labels);
            const escapeCsv = (value) => `"${String(value == null ? '' : value).replace(/"/g, '""')}"`;
            const lines = [header.map(escapeCsv).join(',')];
            testerResultsCache.forEach(row => {
                const demographics = row.project_demographics && typeof row.project_demographics === 'object'
                    ? row.project_demographics
                    : {};
                const demoValues = demographicHeaders.map((headerLabel) => {
                    const direct = demographics[headerLabel];
                    if (direct != null && direct !== '') return direct;
                    const normalized = String(headerLabel || '').trim().toLowerCase();
                    if (normalized === 'name') return row.full_name || '';
                    if (normalized === 'phone') return row.phone || '';
                    if (normalized === 'email') return row.email || '';
                    if (normalized === 'unique id') return row.testee_unique_id || '';
                    const matchKey = Object.keys(demographics).find((key) => String(key || '').trim().toLowerCase() === normalized);
                    return matchKey ? demographics[matchKey] : '';
                });
                const values = [row.testee_unique_id || ''].concat(demoValues, [row.created_at || '']);
                labels.forEach(label => values.push((row.metrics && row.metrics[label] != null) ? row.metrics[label] : ''));
                lines.push(values.map(escapeCsv).join(','));
            });
            const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `tester_results_${String(projectName || 'project').toLowerCase().replace(/[^a-z0-9]+/g, '_')}_${new Date().toISOString().slice(0, 10)}.csv`;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        function loadEntryFiles() {
            const projectId = (document.getElementById('entry-project-select') || {}).value || '';
            const select = document.getElementById('entry-file-select');
            if (!select) return;
            select.innerHTML = '<option value="">-- Manual Entry (No File) --</option>';
            if (!projectId) return;

            fetch(`api_dynamic_handler.php?action=get_project_files&projectId=${encodeURIComponent(projectId)}`)
                .then(r => r.json())
                .then(data => {
                    if (!data.ok || !Array.isArray(data.files)) return;
                    data.files.forEach(file => {
                        const option = document.createElement('option');
                        option.value = file.FileID;
                        option.textContent = file.FileName;
                        select.appendChild(option);
                    });
                })
                .catch(err => console.error('Entry files load failed', err));
        }

        function loadExplorerFiles() {
            const projectId = (document.getElementById('explorer-project-select') || {}).value || '';
            const category = (document.getElementById('explorer-category-select') || {}).value || '';
            const select = document.getElementById('explorer-file-select');
            const container = document.getElementById('explorer-table-container');
            const empty = document.getElementById('explorer-empty');
            if (!select) return;

            const current = select.value;
            select.innerHTML = '<option value="">-- Select File to View Data --</option><option value="all">All Files</option>';
            if (container) container.classList.add('hidden');
            if (empty) empty.classList.add('hidden');

            if (!projectId) {
                select.disabled = true;
                select.innerHTML = '<option value="">-- Choose Project First --</option>';
                return;
            }

            select.disabled = false;
            fetch(`api_dynamic_handler.php?action=get_project_files&projectId=${encodeURIComponent(projectId)}&category=${encodeURIComponent(category)}`)
                .then(r => r.json())
                .then(data => {
                    if (!data.ok || !Array.isArray(data.files)) return;
                    data.files.forEach(file => {
                        const option = document.createElement('option');
                        option.value = String(file.FileID || '');
                        option.textContent = file.FileName || `File ${file.FileID}`;
                        select.appendChild(option);
                    });
                    if (current && Array.from(select.options).some(opt => opt.value === current)) {
                        select.value = current;
                    } else if (data.files.length) {
                        select.value = String(data.files[0].FileID || '');
                    } else {
                        select.value = 'all';
                    }
                    if (select.value) {
                        loadProjectData();
                        loadExplorerKPIs();
                    }
                })
                .catch(err => console.error('Explorer files load failed', err));
        }

        function clearExplorer() {
            const projectSelect = document.getElementById('explorer-project-select');
            const categorySelect = document.getElementById('explorer-category-select');
            const fileSelect = document.getElementById('explorer-file-select');
            const searchInput = document.getElementById('explorer-search');
            const container = document.getElementById('explorer-table-container');
            const empty = document.getElementById('explorer-empty');
            if (projectSelect) projectSelect.value = '';
            if (categorySelect) categorySelect.value = '';
            if (fileSelect) {
                fileSelect.innerHTML = '<option value="">-- Choose Project First --</option>';
                fileSelect.disabled = true;
            }
            if (searchInput) searchInput.value = '';
            if (container) container.classList.add('hidden');
            if (empty) empty.classList.add('hidden');
            currentProjectResults = null;
            currentProjectParams = null;
            currentExplorerFilteredResults = [];
            explorerCurrentPage = 1;
            updateExplorerToolbar();
            loadExplorerKPIs();
        }

        function loadExplorerKPIs() {
            const projectId = (document.getElementById('explorer-project-select') || {}).value || '';
            const categoryId = (document.getElementById('explorer-category-select') || {}).value || '';
            const fileId = (document.getElementById('explorer-file-select') || {}).value || '';
            let url = 'api_dynamic_handler.php?action=get_explorer_kpis';
            if (projectId) url += `&projectId=${encodeURIComponent(projectId)}`;
            if (categoryId) url += `&categoryId=${encodeURIComponent(categoryId)}`;
            if (fileId && fileId !== 'all') url += `&fileId=${encodeURIComponent(fileId)}`;
            fetch(url)
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) return;
                    const athletes = document.getElementById('kpi-athletes');
                    const files = document.getElementById('kpi-files');
                    const rows = document.getElementById('kpi-rows');
                    if (athletes) athletes.textContent = data.athletes || 0;
                    if (files) files.textContent = data.files || 0;
                    if (rows) rows.textContent = data.rows || 0;
                })
                .catch(err => console.error('Explorer KPI load failed', err));
        }

        function loadProjectData() {
            const projectId = (document.getElementById('explorer-project-select') || {}).value || '';
            const fileId = (document.getElementById('explorer-file-select') || {}).value || '';
            const categoryId = (document.getElementById('explorer-category-select') || {}).value || '';
            const container = document.getElementById('explorer-table-container');
            const empty = document.getElementById('explorer-empty');
            const thead = document.getElementById('explorer-thead');
            const tbody = document.getElementById('explorer-tbody');

            if (!projectId || fileId === '') {
                if (container) container.classList.add('hidden');
                if (empty) empty.classList.add('hidden');
                return;
            }

            currentProjectResults = null;
            currentProjectParams = null;
            currentExplorerFilteredResults = [];
            explorerCurrentPage = 1;
            if (thead) thead.innerHTML = '';
            if (tbody) tbody.innerHTML = '';
            updateExplorerToolbar();

            let paramsUrl = `api_dynamic_handler.php?action=get_project_params&projectId=${encodeURIComponent(projectId)}`;
            if (categoryId) paramsUrl += `&category=${encodeURIComponent(categoryId)}`;
            fetch(paramsUrl)
                .then(r => r.json())
                .then(paramData => {
                    if (!paramData.ok) throw new Error(paramData.message || 'Failed to load params');
                    currentProjectParams = Array.isArray(paramData.parameters) ? paramData.parameters : [];
                    return fetch(`api_dynamic_handler.php?action=get_project_results&projectId=${encodeURIComponent(projectId)}&fileId=${encodeURIComponent(fileId)}`);
                })
                .then(r => r.json())
                .then(data => {
                    if (data.ok && Array.isArray(data.results) && data.results.length > 0) {
                        currentProjectResults = data.results;
                        currentExplorerFilteredResults = data.results.slice();
                        explorerCurrentPage = 1;
                        renderExplorerTable(currentExplorerFilteredResults, currentProjectParams);
                        if (container) container.classList.remove('hidden');
                        if (empty) empty.classList.add('hidden');
                    } else {
                        currentProjectResults = [];
                        currentExplorerFilteredResults = [];
                        explorerCurrentPage = 1;
                        updateExplorerToolbar();
                        if (container) container.classList.add('hidden');
                        if (empty) empty.classList.remove('hidden');
                    }
                })
                .catch(err => {
                    console.error('Explorer data load failed', err);
                    currentProjectResults = [];
                    currentExplorerFilteredResults = [];
                    explorerCurrentPage = 1;
                    updateExplorerToolbar();
                    if (container) container.classList.add('hidden');
                    if (empty) empty.classList.remove('hidden');
                });
        }

        function formatIntegerishDisplay(val) {
            if (val === null || val === undefined || val === '') return val;
            if (typeof val === 'number' && Number.isFinite(val) && Math.round(val) === val) return String(Math.round(val));
            return val;
        }

        function explorerRowSystemKey(r) {
            const ref = r.system_athlete_ref;
            if (ref !== null && ref !== undefined && String(ref).trim() !== '') return String(ref).trim();
            if (r.ResultID != null && r.ResultID !== undefined) return 'legacy_row_' + r.ResultID;
            return '';
        }

        function normalizedMetricLookupMap(metrics) {
            const cleanMetricsMap = {};
            Object.keys(metrics || {}).forEach(key => {
                cleanMetricsMap[String(key).trim().toLowerCase().replace(/[^a-z0-9]/g, '')] = key;
            });
            return cleanMetricsMap;
        }

        function updateExplorerToolbar(totalRows = 0, visibleRows = 0) {
            const toolbar = document.getElementById('explorer-toolbar');
            const summary = document.getElementById('explorer-summary');
            const indicator = document.getElementById('explorer-page-indicator');
            const prevBtn = document.getElementById('explorer-prev-btn');
            const nextBtn = document.getElementById('explorer-next-btn');
            const totalPages = Math.max(1, Math.ceil((totalRows || 0) / EXPLORER_PAGE_SIZE));

            if (toolbar) toolbar.classList.toggle('hidden', totalRows <= 0);
            if (summary) {
                if (totalRows > 0) {
                    const startRow = ((explorerCurrentPage - 1) * EXPLORER_PAGE_SIZE) + 1;
                    const endRow = Math.min(totalRows, ((explorerCurrentPage - 1) * EXPLORER_PAGE_SIZE) + visibleRows);
                    summary.textContent = `Showing ${startRow}-${endRow} of ${totalRows} rows`;
                } else {
                    summary.textContent = '';
                }
            }
            if (indicator) indicator.textContent = `Page ${totalRows > 0 ? explorerCurrentPage : 1} of ${totalRows > 0 ? totalPages : 1}`;
            if (prevBtn) prevBtn.disabled = totalRows <= 0 || explorerCurrentPage <= 1;
            if (nextBtn) nextBtn.disabled = totalRows <= 0 || explorerCurrentPage >= totalPages;
        }

        function changeExplorerPage(direction) {
            const totalRows = Array.isArray(currentExplorerFilteredResults) ? currentExplorerFilteredResults.length : 0;
            if (!totalRows) return;
            const totalPages = Math.max(1, Math.ceil(totalRows / EXPLORER_PAGE_SIZE));
            const nextPage = Math.min(totalPages, Math.max(1, explorerCurrentPage + Number(direction || 0)));
            if (nextPage === explorerCurrentPage) return;
            explorerCurrentPage = nextPage;
            renderExplorerTable(currentExplorerFilteredResults, currentProjectParams);
        }

        function renderExplorerTable(results, params) {
            const thead = document.getElementById('explorer-thead');
            const tbody = document.getElementById('explorer-tbody');
            if (!thead || !tbody) return;

            const uniqueAthletes = new Set(results.map(explorerRowSystemKey).filter(Boolean)).size;
            const kpiAthletes = document.getElementById('kpi-athletes');
            if (kpiAthletes) kpiAthletes.textContent = uniqueAthletes;

            const totalRows = Array.isArray(results) ? results.length : 0;
            const totalPages = Math.max(1, Math.ceil(Math.max(0, totalRows) / EXPLORER_PAGE_SIZE));
            if (explorerCurrentPage > totalPages) explorerCurrentPage = totalPages;
            if (explorerCurrentPage < 1) explorerCurrentPage = 1;
            const startIndex = (explorerCurrentPage - 1) * EXPLORER_PAGE_SIZE;
            const pageResults = results.slice(startIndex, startIndex + EXPLORER_PAGE_SIZE);
            const columnScanRows = results.slice(0, Math.min(results.length, EXPLORER_COLUMN_SCAN_LIMIT));

            const activeParams = (Array.isArray(params) ? params : []).filter(p => {
                const paramName = String(p.ParameterName || '').trim();
                if (!paramName) return false;
                const cleanParam = paramName.toLowerCase().replace(/[^a-z0-9]/g, '');
                return columnScanRows.some(res => {
                    if (!res || !res.Metrics || typeof res.Metrics !== 'object') return false;
                    if (res.Metrics[paramName] !== undefined && String(res.Metrics[paramName]).trim() !== '') return true;
                    return Object.keys(res.Metrics).some(key => {
                        const cleanKey = String(key).trim().toLowerCase().replace(/[^a-z0-9]/g, '');
                        if (cleanKey !== cleanParam) return false;
                        const value = res.Metrics[key];
                        return value !== undefined && value !== null && String(value).trim() !== '';
                    });
                });
            });

            let headHtml = '<tr><th class="p-4">Athlete ID</th><th class="p-4">Athlete Name</th><th class="p-4">System ID</th>';
            activeParams.forEach(p => { headHtml += `<th class="p-4">${p.ParameterName}</th>`; });
            headHtml += '</tr>';
            thead.innerHTML = headHtml;

            tbody.innerHTML = pageResults.map(res => {
                const cleanMetricsMap = normalizedMetricLookupMap(res.Metrics || {});
                const rawAthleteId = cleanMetricsMap['athleteid'] ? res.Metrics[cleanMetricsMap['athleteid']] : '';
                const rawAthleteName = cleanMetricsMap['athletename'] ? res.Metrics[cleanMetricsMap['athletename']] : '';
                const athleteIdDisplay = (rawAthleteId !== undefined && rawAthleteId !== null && String(rawAthleteId).trim() !== '')
                    ? formatIntegerishDisplay(rawAthleteId)
                    : (res.AthleteID != null && res.AthleteID !== '' ? formatIntegerishDisplay(res.AthleteID) : '—');
                const athleteNameDisplay = (rawAthleteName !== undefined && rawAthleteName !== null && String(rawAthleteName).trim() !== '')
                    ? rawAthleteName
                    : (res.AthleteName || '—');
                const sysId = (res.system_athlete_ref && String(res.system_athlete_ref).trim() !== '')
                    ? res.system_athlete_ref
                    : (res.Metrics && res.Metrics.system_id != null && String(res.Metrics.system_id).trim() !== '')
                        ? res.Metrics.system_id
                        : (explorerRowSystemKey(res) || '—');
                const metricCells = activeParams.map(p => {
                    const paramKeyClean = String(p.ParameterName || '').trim().toLowerCase().replace(/[^a-z0-9]/g, '');
                    let metricsKey = null;
                    if (res.Metrics && res.Metrics[p.ParameterName] !== undefined) metricsKey = p.ParameterName;
                    else if (cleanMetricsMap[paramKeyClean]) metricsKey = cleanMetricsMap[paramKeyClean];
                    const val = (metricsKey && res.Metrics[metricsKey] !== undefined && res.Metrics[metricsKey] !== '') ? res.Metrics[metricsKey] : '—';
                    return `<td class="p-4 font-medium text-slate-600">${val}</td>`;
                }).join('');
                return `<tr class="hover:bg-slate-50 transition-colors"><td class="p-4 font-semibold text-slate-700">${athleteIdDisplay}</td><td class="p-4 font-semibold text-slate-700">${athleteNameDisplay}</td><td class="p-4 font-mono text-xs text-slate-600">${sysId}</td>${metricCells}</tr>`;
            }).join('');
            updateExplorerToolbar(totalRows, pageResults.length);
        }

        function filterExplorerTable() {
            const query = String((document.getElementById('explorer-search') || {}).value || '').toLowerCase().trim();
            if (!Array.isArray(currentProjectResults)) return;
            const filtered = currentProjectResults.filter(r => {
                const metricsMap = normalizedMetricLookupMap(r.Metrics || {});
                const nameStr = String(r.AthleteName || '').toLowerCase();
                const metricAthId = metricsMap['athleteid'] && r.Metrics && r.Metrics[metricsMap['athleteid']] !== undefined && r.Metrics[metricsMap['athleteid']] !== null
                    ? String(r.Metrics[metricsMap['athleteid']]).toLowerCase()
                    : '';
                const metricAthleteName = metricsMap['athletename'] && r.Metrics && r.Metrics[metricsMap['athletename']] !== undefined && r.Metrics[metricsMap['athletename']] !== null
                    ? String(r.Metrics[metricsMap['athletename']]).toLowerCase()
                    : '';
                const athId = metricAthId || String(r.AthleteID || '').toLowerCase();
                return !query || nameStr.includes(query) || metricAthleteName.includes(query) || athId.includes(query);
            });
            currentExplorerFilteredResults = filtered;
            explorerCurrentPage = 1;
            renderExplorerTable(currentExplorerFilteredResults, currentProjectParams);
            const container = document.getElementById('explorer-table-container');
            const empty = document.getElementById('explorer-empty');
            if (filtered.length > 0) {
                if (container) container.classList.remove('hidden');
                if (empty) empty.classList.add('hidden');
            } else {
                if (container) container.classList.add('hidden');
                if (empty) empty.classList.remove('hidden');
                updateExplorerToolbar();
            }
        }

        function loadTesteeSubmissions() {
            const projectId = (document.getElementById('it-testee-project-select') || {}).value || '';
            const body = document.getElementById('it-testee-submissions-body');
            const summary = document.getElementById('it-testee-summary');
            const exportBtn = document.getElementById('it-export-testees-btn');
            if (!body) return;
            if (!projectId) {
                body.innerHTML = '<tr><td colspan="5" class="p-4 text-slate-400">Select a project first.</td></tr>';
                if (summary) summary.textContent = '';
                if (exportBtn) exportBtn.disabled = true;
                return;
            }
            body.innerHTML = '<tr><td colspan="5" class="p-4 text-slate-400">Loading...</td></tr>';
            fetch(`api_dynamic_handler.php?action=get_project_registrations&projectId=${encodeURIComponent(projectId)}`)
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) throw new Error(data.message || 'Failed');
                    const rows = Array.isArray(data.rows) ? data.rows : [];
                    if (summary) summary.textContent = `Total submissions: ${rows.length}`;
                    if (exportBtn) exportBtn.disabled = !rows.length;
                    body.innerHTML = rows.length
                        ? rows.map(r => `<tr><td class="p-3 font-mono text-xs text-slate-700">${r.unique_testee_id || '—'}</td><td class="p-3 text-slate-700">${r.full_name || '—'}</td><td class="p-3 text-slate-600">${r.phone || '—'}</td><td class="p-3 text-slate-600">${r.email || '—'}</td><td class="p-3 text-slate-500">${r.reg_date || '—'}</td></tr>`).join('')
                        : '<tr><td colspan="5" class="p-4 text-slate-400">No submissions yet.</td></tr>';
                })
                .catch(() => {
                    body.innerHTML = '<tr><td colspan="5" class="p-4 text-red-500">Could not load submissions.</td></tr>';
                    if (summary) summary.textContent = '';
                    if (exportBtn) exportBtn.disabled = true;
                });
        }

        function exportTesteeSubmissions() {
            const projectId = (document.getElementById('it-testee-project-select') || {}).value || '';
            if (!projectId) {
                alert('Select a project first.');
                return;
            }
            window.location.href = `export_project_testees.php?projectId=${encodeURIComponent(projectId)}`;
        }
        
        function showToast(msg) {
            const old = document.getElementById('custom-toast');
            if (old) old.remove();
            
            const t = document.createElement('div');
            t.id = 'custom-toast';
            t.className = 'fixed bottom-8 left-1/2 -translate-x-1/2 px-6 py-3 bg-slate-800 text-white text-xs font-bold rounded-full shadow-2xl z-[9999] transition-all transform';
            t.style.animation = 'slideUp 0.3s ease-out';
            t.textContent = msg;
            document.body.appendChild(t);
            setTimeout(() => {
                t.style.opacity = '0';
                t.style.transform = 'translate(-50%, 20px)';
                setTimeout(() => t.remove(), 500);
            }, 3000);
        }
    </script>
</body>

</html>
