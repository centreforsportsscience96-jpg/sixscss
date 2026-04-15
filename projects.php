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

<body class="flex h-screen overflow-hidden">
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
            class="p-6 md:p-8 flex items-center justify-between border-b border-slate-200 bg-white/50 backdrop-blur-md sticky top-0 z-10">
            <div>
                <h1 class="text-2xl font-black text-slate-800 tracking-tight">Project Coordination</h1>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mt-1">Multi-Stage Workflow
                    Management</p>
            </div>
            <div class="flex items-center gap-4">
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
                        <div class="workflow-step" data-status="Live">
                            <div class="workflow-step-icon">5</div>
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
                    class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all <?php echo ($is_hod || $is_it_support || $is_centre_head) ? '' : 'hidden'; ?>">Parameter
                    Setup</button>

                <button onclick="switchTab('entry')" id="tab-btn-entry"
                    class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">Data
                    Entry</button>
                <button onclick="switchTab('explorer')" id="tab-btn-explorer"
                    class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">Data
                    Explorer</button>

                <button onclick="switchTab('live-registry')" id="tab-btn-live-registry"
                    class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">Live Registry</button>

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

                <!-- Tab: CSV Importer (Centre Head / Lead) -->
                <div id="content-importer" class="tab-content">
                    <div class="max-w-2xl mx-auto glass-card p-8 shadow-md border border-slate-200">
                        <div class="mb-8">
                            <h2 class="text-2xl font-black text-slate-800 leading-tight">🚀 Ingestion Guard</h2>
                            <p class="text-sm text-slate-500 mt-1">Upload CSV data safely. Metadata creation is
                                restricted to Centre Heads.</p>
                        </div>
                        <form id="importer-form" class="space-y-6">
                            <input type="hidden" name="action" value="upload_csv">
                            <div class="space-y-2">
                                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider">Project
                                    Type</label>
                                <div class="grid grid-cols-2 gap-4">
                                    <button type="button" onclick="setImporterType('new')" id="btn-import-new"
                                        class="py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all">New
                                        Project</button>
                                    <button type="button" onclick="setImporterType('existing')" id="btn-import-exist"
                                        class="py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all">Append
                                        Existing</button>
                                </div>
                            </div>
                            <div id="import-new-fields" class="space-y-4">
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-1">Project Name</label>
                                    <input type="text" name="project_name"
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                </div>
                            </div>
                            <div id="import-exist-fields" class="space-y-4 hidden">
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-1">Select Project</label>
                                    <select name="project_id" id="importer-project-select"
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                        <option value="">-- Choose Project --</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-slate-700 mb-1">Attach CSV</label>
                                <div class="relative">
                                    <input type="file" name="csv_file" accept=".csv" class="hidden" id="csv-input">
                                    <label for="csv-input"
                                        class="flex flex-col items-center justify-center p-8 border-2 border-dashed border-slate-200 bg-slate-50 rounded-2xl cursor-pointer hover:bg-slate-100 transition-all group">
                                        <span class="text-3xl mb-2 group-hover:scale-110 transition-transform">📄</span>
                                        <span id="csv-filename" class="text-sm font-bold text-slate-600">Click to Browse
                                            or Drag file</span>
                                        <span
                                            class="text-[10px] text-slate-400 mt-1 uppercase font-black tracking-widest">CSV
                                            format only</span>
                                    </label>
                                </div>
                            </div>
                            <button type="submit"
                                class="w-full py-4 btn-premium text-white font-black rounded-xl uppercase tracking-widest text-sm">Start
                                Safe Ingestion</button>
                        </form>
                    </div>
                </div>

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
                                        <button onclick="actionApproveProject()"
                                            class="w-full py-2.5 bg-green-600 text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-green-700 transition-all">Grant
                                            LIVE Approval</button>
                                        <?php if ($is_it_support || $is_centre_head): ?>
                                            <button onclick="actionITForceLive()"
                                                class="w-full py-2 bg-blue-50 text-blue-600 text-[10px] font-black uppercase tracking-widest rounded-lg border border-blue-100 hover:bg-blue-100 transition-all">⚡
                                                Force Go-Live (Admin)</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div id="card-live-tools"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow hidden">
                                    <span class="text-2xl block mb-4">🔗</span>
                                    <h3 class="font-bold text-slate-800">Operational Tools</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-4 leading-relaxed">This project is LIVE.
                                        You can now distribute the public registration link to athletes.</p>
                                    
                                    <div id="live-tools-link-display" class="mb-4"></div>

                                    <button onclick="copyRegistrationLink()"
                                        class="w-full py-2.5 bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-blue-700 transition-all">Copy
                                        Registration Link</button>
                                    <div id="link-copy-success"
                                        class="text-[9px] font-bold text-green-600 mt-2 hidden text-center">✓ Link
                                        copied to clipboard</div>
                                </div>
                                <div id="card-assign-lead"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow hidden">
                                    <span class="text-2xl block mb-4">👑</span>
                                    <h3 class="font-bold text-slate-800">Lead Assignment</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-6 leading-relaxed">Assign or toggle a
                                        Specialist as the Project Lead for this specific initiative.</p>
                                    <select id="assign-spec-select"
                                        class="w-full mb-3 px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">-- Choose Specialist --</option>
                                    </select>
                                    <button onclick="actionAssignLead()"
                                        class="w-full py-2.5 bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-blue-700 transition-all">Assign
                                        Lead</button>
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
                                                    <th class="px-6 py-4 text-right">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody id="project-library-uploaded-body" class="divide-y divide-slate-50 text-sm">
                                                <tr>
                                                    <td colspan="4" class="px-6 py-12 text-center text-slate-400 italic font-bold">Loading uploaded projects...</td>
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

                            <div id="project-library-detail" class="rounded-2xl border border-slate-200 bg-slate-50/80 p-6 min-h-[420px]">
                                <div class="text-center text-slate-400 py-12">
                                    <p class="text-sm font-bold">Select a project from either side</p>
                                    <p class="text-xs mt-2">Imported files, recent data, and linked testing context will appear here.</p>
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
                                                <p class="text-xs font-semibold text-slate-600 mt-1">Selected metrics for this project.</p>
                                            </div>
                                            <div id="setup-selected-pill" class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-black uppercase tracking-widest">0 Selected</div>
                                        </div>
                                        <div id="setup-selected-summary" class="mt-3 text-[11px] text-slate-500">Pick metrics on the right, then edit them here.</div>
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
                                                <option value="Demographics">Demographics</option>
                                                <option value="Testing">Testing</option>
                                            </select>
                                        </div>
                                        <div>
                                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Search Metrics</p>
                                            <input type="text" id="setup-discovery-search" oninput="setDiscoverySearch(this.value)" placeholder="Search discovered metrics..." class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-bold shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <button type="button" onclick="toggleAllDisplayedDiscoveries()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 text-[10px] font-black uppercase tracking-widest hover:bg-slate-200 transition-all">Select All</button>
                                        <button type="button" onclick="addSelectedDiscoveries()" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all">Add Selected</button>
                                        <span id="legacy-discovery-pill" class="px-3 py-1 rounded-full bg-blue-100 text-blue-700 text-[10px] font-black uppercase tracking-widest">Awaiting Project</span>
                                    </div>
                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Discovered Parameters</p>
                                        <p class="text-xs font-semibold text-slate-600 mt-1">Detected from uploaded project data.</p>
                                        <div id="legacy-discovery-summary" class="mt-3 text-[11px] text-slate-500"></div>
                                    </div>
                                    <div id="legacy-discovery-list" class="space-y-3 max-h-[30rem] overflow-y-auto pr-1"></div>
                                    <div class="relative">
                                        <input type="text" id="dict-search-input" oninput="searchDict(this.value)"
                                            placeholder="Add parameter from dictionary..."
                                            class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-bold shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                        <div id="dict-results"
                                            class="absolute left-0 right-0 mt-2 bg-white border border-slate-200 rounded-xl shadow-xl z-20 hidden overflow-hidden divide-y divide-slate-50">
                                            <!-- Results via JS -->
                                        </div>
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

                <!-- Tab: Data Entry (Specialist / Lead) -->
                <div id="content-entry" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <h2 class="text-xl font-bold mb-4">📝 Data Collection</h2>
                        <div id="entry-live-placeholder"
                            class="text-center py-20 bg-slate-50 rounded-2xl border border-slate-100">
                            <span class="text-4xl block mb-4">🔒</span>
                            <p class="text-slate-500 font-bold">Data entry is only available for LIVE projects.</p>
                        </div>
                        <div id="entry-active" class="hidden">
                            <!-- Reuse existing dynamic form logic -->
                            <div id="dynamic-form-container"></div>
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
            importerType: 'new'
        };

        // Initialize UI
        document.addEventListener('DOMContentLoaded', () => {
            loadProjects();
            loadDepartments();
            loadSpecialists();

            // Set initial tab based on role
            if (state.isCH || state.isIT) switchTab('manage');
            else if (state.isHOD || state.isSpecialist) switchTab('coordination');
            else switchTab('entry');

            // Form listeners
            document.getElementById('importer-form').onsubmit = handleUpload;
            document.getElementById('csv-input').onchange = (e) => {
                document.getElementById('csv-filename').textContent = e.target.files[0]?.name || 'Click to Browse';
                document.getElementById('csv-filename').classList.add('text-blue-600');
            };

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
            if (tabId === 'setup') {
                if (!state.activeProjectId) {
                    renderSetupListing();
                }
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

            if (!data || data.length === 0) {
                registry.innerHTML = '<tr><td colspan="6" class="p-8 text-center text-slate-400 font-bold italic">No projects found. Use "+ Create New Project" to begin.</td></tr>';
                return;
            }

            registry.innerHTML = data.map(p => {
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
            renderSetupListing();

            // Hide secondary UI markers
            document.getElementById('workflow-nav')?.classList.add('hidden');
            document.getElementById('project-selector-container')?.classList.add('hidden');
        }

        function updateProjectDropdowns() {
            const selects = ['importer-project-select', 'global-project-select'];
            selects.forEach(id => {
                const s = document.getElementById(id);
                if (!s) return;
                const val = s.value;
                s.innerHTML = '<option value="">-- Choose Project --</option>' +
                    state.projects.map(p => `<option value="${p.ProjectID}" ${p.ProjectID == val ? 'selected' : ''}>${p.ProjectName}</option>`).join('');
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
                if (!state.isIT && !isRelevantHOD) setupTabBtn.classList.add('hidden');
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
            const cLead = document.getElementById('card-assign-lead');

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

            // Allow Lead Assignment for CH/IT always
            if (cLead) {
                cLead.classList.toggle('hidden', !isCH_or_IT);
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
                                    ${reg.is_completed_test ? 'Completed' : 'Pending Test'}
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
            formData.append('action', 'approve_project_workflow');
            formData.append('projectId', state.activeProjectId);

            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: formData });
            const d = await r.json();
            alert(d.message);
            if (d.ok) loadProjects().then(() => selectProject(state.activeProjectId));
        }

        function setImporterType(type) {
            state.importerType = type;
            document.getElementById('import-new-fields').classList.toggle('hidden', type !== 'new');
            document.getElementById('import-exist-fields').classList.toggle('hidden', type !== 'existing');

            document.getElementById('btn-import-new').className = type === 'new' ? 'py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all' : 'py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all';
            document.getElementById('btn-import-exist').className = type === 'existing' ? 'py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all' : 'py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all';
        }

        async function handleUpload(e) {
            e.preventDefault();
            const btn = e.target.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.textContent = 'Ingesting Data...';

            try {
                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: new FormData(e.target) });
                const d = await r.json();
                if (d.ok) {
                    alert('Ingestion Complete! Check Management Registry.');
                    loadProjects();
                    if (d.projectId) selectProject(d.projectId);
                } else {
                    alert('Error: ' + d.message);
                }
            } catch (err) { alert('Network error'); }
            finally {
                btn.disabled = false;
                btn.textContent = 'Start Safe Ingestion';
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
                const d = await r.json();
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
            const link = `https://ilitmysport.com/register.php?project=${encodeURIComponent(state.activeProject.slug || '')}`;
            container.innerHTML = `
                <div class="p-4 bg-blue-50 rounded-2xl border border-blue-100 flex items-center justify-between">
                    <div class="flex-1 min-w-0 pr-4">
                        <p class="text-[9px] font-black uppercase text-blue-400 tracking-widest mb-1">Direct Registration URL</p>
                        <p class="text-xs font-bold text-blue-800 truncate">${link}</p>
                    </div>
                </div>
            `;
        }

        function renderLiveRegistry() {
            const body = document.getElementById('live-registry-body');
            if (!body) return;

            const filtered = state.projects.filter(p => (p.coordination_status || '').toLowerCase() === 'live');

            if (filtered.length === 0) {
                body.innerHTML = '<tr><td colspan="4" class="px-6 py-12 text-center text-slate-400 italic font-bold">No live projects currently assigned to you.</td></tr>';
                return;
            }

            body.innerHTML = filtered.map(p => {
                const link = `https://ilitmysport.com/register.php?project=${encodeURIComponent(p.slug || '')}`;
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
                            <span class="text-xs font-medium text-slate-500 truncate block max-w-xs cursor-pointer hover:text-blue-600" onclick="copyValueToClipboard('${link}')">${link}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <button onclick="copyValueToClipboard('${link}')" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-[9px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all shadow-sm">Copy URL</button>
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

            const uploadedProjects = state.projects.filter(isUploadedDataProject);
            const workflowProjects = state.projects.filter(isCentreHeadCreatedProject);

            if (!uploadedProjects.length) {
                uploadedBody.innerHTML = '<tr><td colspan="4" class="px-6 py-12 text-center text-slate-400 italic font-bold">No uploaded-data projects available yet.</td></tr>';
            } else {
                uploadedBody.innerHTML = uploadedProjects.map(p => `
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <button type="button" onclick="openProjectLibraryProject(${p.ProjectID})" class="text-left text-sm font-bold text-slate-800 hover:text-blue-600 transition-colors">${p.ProjectName}</button>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-slate-100 text-slate-700 text-[10px] font-black uppercase">${p.file_count || 0}</span></td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-blue-50 text-blue-700 text-[10px] font-black uppercase">${p.legacy_result_count || 0}</span></td>
                        <td class="px-6 py-4 text-right">
                            <button onclick="openProjectLibraryProject(${p.ProjectID})" class="px-3 py-1.5 rounded-lg bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest hover:bg-slate-800 transition-all">View Data</button>
                        </td>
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
                            <button type="button" onclick="openProjectLibraryProject(${p.ProjectID})" class="text-left text-sm font-bold text-slate-800 hover:text-blue-600 transition-colors">${p.ProjectName}</button>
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
            return ['Draft', 'Pending HOD', 'Awaiting Lead Refinement', 'Awaiting Centre Head Approval', 'Live'];
        }

        function normalizedProjectStatus(status) {
            const raw = String(status || 'Draft').trim();
            if (raw === 'Pending PM') return 'Awaiting Centre Head Approval';
            return raw;
        }

        function isCentreHeadCreatedProject(project) {
            return Number(project?.is_centre_head_created || 0) === 1
                || Number(project?.created_by || 0) > 0
                || Number(project?.assigned_hod_id || 0) > 0
                || Number(project?.lead_id || 0) > 0
                || normalizedProjectStatus(project?.coordination_status || 'Draft') !== 'Draft';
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
            if (phase === 'Live') return 'Open Project';
            return 'Manage Workflow';
        }

        function statusBadgeClass(phase) {
            if (phase === 'Live') return 'bg-green-100 text-green-700';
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
                document.getElementById('setup-listing')?.classList.add('hidden');
                document.getElementById('hod-setup-active')?.classList.remove('hidden');
                document.getElementById('active-setup-title').textContent = state.activeProject.ProjectName;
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
            document.getElementById('card-live-tools')?.classList.toggle('hidden', status !== 'LIVE');
            document.getElementById('card-assign-lead')?.classList.toggle('hidden', !(state.isCH || state.isIT));
            if (status === 'LIVE') updateLiveProjectUI();

            switchTab(targetTab);
            loadRegistrations(id);
        }

        function renderCoordinationListing() {
            const body = document.getElementById('coord-listing-body');
            if (!body) return;
            document.getElementById('coord-listing').classList.remove('hidden');
            document.getElementById('coord-active').classList.add('hidden');
            document.getElementById('coord-status-badge').textContent = 'Project Registry';
            const filtered = state.projects.filter(isCentreHeadCreatedProject);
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
                            <button onclick="selectProject(${p.ProjectID}, '${coordinationActionLabel(p) === 'Set Parameters' ? 'setup' : 'coordination'}')" class="px-3 py-1.5 rounded-lg bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest hover:bg-slate-800 transition-all">${coordinationActionLabel(p)}</button>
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
            const filtered = state.projects.filter(p => {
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

        function currentWorkflowStatus() {
            return normalizedProjectStatus(state.activeProject?.coordination_status || 'Draft');
        }

        function canEditProjectSchema() {
            const status = currentWorkflowStatus();
            const isAssignedHOD = state.activeProject?.assigned_hod_id == state.userId;
            const isLead = state.activeProject?.lead_id == state.userId;
            if (state.isCH || state.isIT) return true;
            if (status === 'Live') return false;
            return Boolean((state.isHOD && isAssignedHOD) || isLead);
        }

        function setupSubmitLabel() {
            const status = currentWorkflowStatus();
            if (status === 'Awaiting Lead Refinement') return 'Send To Centre Head';
            if (status === 'Awaiting Centre Head Approval') return 'Save Changes';
            if (status === 'Live') return 'Live Schema';
            return 'Send To Lead';
        }

        async function searchDict(q) {
            const resBox = document.getElementById('dict-results');
            if (q.length < 2) { resBox.classList.add('hidden'); return; }
            const r = await fetch('api_dynamic_handler.php?action=search_parameters_dict&q=' + encodeURIComponent(q));
            const d = await r.json();
            if (d.ok && d.results.length > 0) {
                resBox.classList.remove('hidden');
                resBox.innerHTML = d.results.map(p => `
                    <div onclick="addParamToMap(${p.id}, '${String(p.name).replace(/'/g, "\\'")}')" class="px-4 py-2 hover:bg-blue-50 cursor-pointer flex justify-between items-center group">
                        <span class="text-xs font-bold text-slate-700">${p.name}</span>
                        <span class="text-[9px] font-black uppercase text-slate-400 group-hover:text-blue-500">${p.Category}</span>
                    </div>
                `).join('');
            } else {
                resBox.classList.add('hidden');
            }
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

        async function addParamToMap(parameterId, name) {
            document.getElementById('dict-results').classList.add('hidden');
            document.getElementById('dict-search-input').value = '';
            if (hodMappedFields.some(f => (f.field_label || f.label) === name)) return;
            hodMappedFields.push({ ParameterID: parameterId || 0, field_label: name, field_type: 'text', is_mandatory: 0, field_category: 1, source_key: name, source_origin: 'manual' });
            await persistEntireMapping();
            await loadHODMappedFields();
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
            await persistEntireMapping();
            await loadHODMappedFields();
            showToast(`${bucketName} field added. You can rename and edit it now.`);
        }

        function discoveredBucketLabel(item) {
            return Number(item?.field_category ?? 1) === 0 ? 'Demographics' : 'Testing';
        }

        function filteredDiscoveries() {
            return latestDiscoveries.filter(item => {
                const bucket = discoveredBucketLabel(item);
                const matchesCategory = setupDiscoveryFilter === 'all' || bucket === setupDiscoveryFilter;
                const haystack = `${item.field_label || ''} ${item.source_key || ''} ${item.dictionary_category || ''}`.toLowerCase();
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
                    field_category: Number(item.field_category ?? 1),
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
            await loadHODMappedFields();
        }

        function updateDiscoverySummary(discoveries = []) {
            const summary = document.getElementById('legacy-discovery-summary');
            const pill = document.getElementById('legacy-discovery-pill');
            const list = document.getElementById('legacy-discovery-list');
            const selectedPill = document.getElementById('setup-selected-pill');
            const selectedSummary = document.getElementById('setup-selected-summary');
            const setupProjectName = document.getElementById('setup-project-name-display');
            const setupProjectCategory = document.getElementById('setup-project-category-display');
            latestDiscoveries = discoveries;
            if (setupProjectName) setupProjectName.textContent = state.activeProject?.ProjectName || 'Awaiting project';
            if (setupProjectCategory) setupProjectCategory.textContent = state.activeProject?.Category || 'General';
            if (summary) summary.textContent = discoveries.length ? `${discoveries.length} unique legacy keys discovered for this project.` : 'No legacy metrics detected yet for this project.';
            if (pill) pill.textContent = discoveries.length ? `${discoveries.length} Keys Found` : 'No Legacy Keys';
            if (selectedPill) selectedPill.textContent = `${hodMappedFields.length} Selected`;
            if (selectedSummary) selectedSummary.textContent = hodMappedFields.length
                ? `${hodMappedFields.length} parameters currently mapped. You can edit labels, types, and move them between categories.`
                : 'Select parameters from the available metrics panel.';
            if (list) {
                const visible = filteredDiscoveries();
                if (!visible.length) {
                    list.innerHTML = '<span class="text-xs font-semibold text-slate-400">No discovered parameters yet.</span>';
                    return;
                }
                const grouped = visible.reduce((acc, item) => {
                    const bucket = Number(item.field_category ?? 1) === 0 ? 'Demographics' : 'Testing';
                    if (!acc[bucket]) acc[bucket] = [];
                    acc[bucket].push(item);
                    return acc;
                }, {});
                list.innerHTML = Object.entries(grouped).map(([bucket, items]) => `
                    <div class="w-full rounded-xl border border-slate-200 bg-white p-3">
                        <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">${bucket}</p>
                        <div class="space-y-2">
                            ${items.map(item => {
                                const sourceKey = String(item.source_key || '');
                                const checked = selectedDiscoveryKeys.has(sourceKey);
                                return `
                                    <label class="flex items-start gap-3 p-3 rounded-xl border ${checked ? 'border-blue-300 bg-blue-50/70' : 'border-slate-200 bg-slate-50/50'} cursor-pointer">
                                        <input type="checkbox" ${checked ? 'checked' : ''} onchange="toggleDiscoverySelection('${sourceKey.replace(/'/g, "\\'")}')" class="mt-1 w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-3">
                                                <p class="text-sm font-bold text-slate-800">${item.field_label}</p>
                                                <span class="text-[9px] font-black uppercase tracking-widest text-slate-400">${item.dictionary_category || bucket}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 mt-1">Source key: ${item.source_key || item.field_label}</p>
                                        </div>
                                    </label>
                                `;
                            }).join('')}
                        </div>
                    </div>
                `).join('');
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
            const selectedPill = document.getElementById('setup-selected-pill');
            const selectedSummary = document.getElementById('setup-selected-summary');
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
            if (selectedSummary) {
                selectedSummary.textContent = hodMappedFields.length
                    ? `${hodMappedFields.length} parameter${hodMappedFields.length === 1 ? '' : 's'} ready to edit.`
                    : 'Pick metrics on the right, then edit them here.';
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

            const grouped = visible.reduce((acc, item) => {
                const bucket = Number(item.field_category ?? 1) === 0 ? 'Demographics' : 'Testing';
                if (!acc[bucket]) acc[bucket] = [];
                acc[bucket].push(item);
                return acc;
            }, {});

            list.innerHTML = Object.entries(grouped).map(([bucket, items]) => `
                <div class="rounded-xl border border-slate-200 bg-white p-3">
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">${bucket}</p>
                        <span class="px-2 py-1 rounded-full bg-slate-100 text-slate-600 text-[10px] font-black uppercase">${items.length}</span>
                    </div>
                    <div class="space-y-2">
                        ${items.map(item => {
                            const sourceKey = String(item.source_key || item.field_label || '');
                            const checked = selectedDiscoveryKeys.has(sourceKey);
                            return `
                                <label class="flex items-center gap-3 p-3 rounded-xl border ${checked ? 'border-blue-300 bg-blue-50' : 'border-slate-200 bg-slate-50/50'} cursor-pointer">
                                    <input type="checkbox" ${checked ? 'checked' : ''} onchange="toggleDiscoverySelection('${sourceKey.replace(/'/g, "\\'")}')" class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-bold text-slate-800">${item.field_label || sourceKey}</p>
                                        <p class="text-[10px] text-slate-500 mt-1">${item.dictionary_category || bucket}</p>
                                    </div>
                                </label>
                            `;
                        }).join('')}
                    </div>
                </div>
            `).join('');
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
                    <div class="p-4 bg-white border border-slate-200 rounded-xl shadow-sm space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex-1">
                                <p class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1">Parameter</p>
                                ${editable ? `<input type="text" value="${label}" onchange="updateMappedField(${absoluteIndex}, 'field_label', this.value)" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-bold outline-none focus:ring-2 focus:ring-blue-500">` : `<p class="text-xs font-bold text-slate-800">${label}</p>`}
                            </div>
                            <div class="flex gap-2">
                                <button type="button" onclick="viewMappedField(${absoluteIndex})" class="px-2 py-1 rounded-lg bg-slate-100 text-slate-600 text-[10px] font-black uppercase">View</button>
                                ${editable ? `<button type="button" onclick="moveMappedField(${absoluteIndex}, ${bucketValue === 0 ? 1 : 0})" class="px-2 py-1 rounded-lg bg-amber-50 text-amber-700 text-[10px] font-black uppercase">Edit</button>` : ''}
                                ${editable ? `<button type="button" onclick="removeMappedField(${absoluteIndex})" class="px-2 py-1 rounded-lg bg-red-50 text-red-600 text-[10px] font-black uppercase">Remove</button>` : ''}
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <label class="text-[10px] font-black uppercase text-slate-400">Type
                                <select onchange="updateMappedField(${absoluteIndex}, 'field_type', this.value)" ${editable ? '' : 'disabled'} class="mt-1 w-full px-2 py-2 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-bold ${editable ? '' : 'opacity-60'}">
                                    <option value="text" ${fieldType === 'text' ? 'selected' : ''}>Text</option>
                                    <option value="number" ${fieldType === 'number' ? 'selected' : ''}>Number</option>
                                    <option value="date" ${fieldType === 'date' ? 'selected' : ''}>Date</option>
                                    <option value="email" ${fieldType === 'email' ? 'selected' : ''}>Email</option>
                                </select>
                            </label>
                            <label class="text-[10px] font-black uppercase text-slate-400">Required
                                <select onchange="updateMappedField(${absoluteIndex}, 'is_mandatory', Number(this.value))" ${editable ? '' : 'disabled'} class="mt-1 w-full px-2 py-2 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-bold ${editable ? '' : 'opacity-60'}">
                                    <option value="0" ${Number(f.is_mandatory) ? '' : 'selected'}>Optional</option>
                                    <option value="1" ${Number(f.is_mandatory) ? 'selected' : ''}>Required</option>
                                </select>
                            </label>
                            <label class="text-[10px] font-black uppercase text-slate-400">Bucket
                                <select onchange="moveMappedField(${absoluteIndex}, Number(this.value))" ${editable ? '' : 'disabled'} class="mt-1 w-full px-2 py-2 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-bold ${editable ? '' : 'opacity-60'}">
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
            updateDiscoverySummary(discoveries);
            renderBucketFields('bucket-demo-fields', 0);
            renderBucketFields('bucket-testing-fields', 1);
            const submitBtn = document.getElementById('setup-submit-btn');
            if (submitBtn) {
                submitBtn.textContent = setupSubmitLabel();
                submitBtn.disabled = !canEditProjectSchema() || !hodMappedFields.length;
                submitBtn.classList.toggle('opacity-60', submitBtn.disabled);
            }
        }

        async function updateMappedField(index, key, value) {
            hodMappedFields[index][key] = value;
            if (key === 'field_type') hodMappedFields[index].type = value;
            if (key === 'field_category') hodMappedFields[index].is_demographic = Number(value) === 0 ? 1 : 0;
            await persistEntireMapping();
            await loadHODMappedFields();
        }

        async function moveMappedField(index, categoryValue) {
            hodMappedFields[index].field_category = Number(categoryValue);
            hodMappedFields[index].is_demographic = Number(categoryValue) === 0 ? 1 : 0;
            await persistEntireMapping();
            await loadHODMappedFields();
        }

        function viewMappedField(index) {
            const f = hodMappedFields[index];
            alert(`Field: ${f.field_label || f.label}\nType: ${f.field_type || f.type || 'text'}\nBucket: ${Number(f.field_category ?? 1) === 0 ? 'Demographics' : 'Testing'}`);
        }

        async function removeMappedField(index) {
            const f = hodMappedFields[index];
            if (!confirm(`Remove "${f.field_label || f.label}" from this project?`)) return;
            hodMappedFields.splice(index, 1);
            await persistEntireMapping();
            await loadHODMappedFields();
        }

        async function actionSaveHODParams() {
            if (!hodMappedFields.length) return alert('Add at least one parameter');
            const btn = document.getElementById('setup-submit-btn');
            if (!btn || btn.disabled) return;
            btn.disabled = true;
            btn.textContent = 'Saving...';
            try {
                const saveResp = await persistEntireMapping();
                if (!saveResp.ok) throw new Error(saveResp.message || 'Save failed');
                const status = currentWorkflowStatus();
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
            if (!state.activeProjectId) return;
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_parameter_mapping&projectId=${state.activeProjectId}`);
                const d = await r.json();
                if (d.ok) {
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
            const formData = new FormData();
            formData.append('action', 'approve_project_workflow');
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
