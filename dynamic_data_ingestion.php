<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

$it_nav_active = 'dynamic_ingestion';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dynamic Project & Data Ingestion - IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        ::-webkit-scrollbar {
            height: 6px;
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <?php include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Dynamic Ingestion Engine';
        $it_header_subtitle = 'Metadata-driven CSV imports and dynamic entry forms';
        $it_header_extra = <<<HTML
            <button onclick="resetSetupMode(); switchTab('setup');" id="btn-setup"
                class="tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-slate-500 border border-slate-200 hover:bg-slate-50 transition-colors">Project Setup</button>
            <button onclick="switchTab('entry')" id="btn-entry"
                class="tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-slate-500 border border-slate-200 hover:bg-slate-50 transition-colors">Data Entry</button>
            <button onclick="switchTab('explorer')" id="btn-explorer"
                class="tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-slate-500 border border-slate-200 hover:bg-slate-50 transition-colors">Data Explorer</button>
            <button onclick="switchTab('manage')" id="btn-manage"
                class="tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-slate-500 border border-slate-200 hover:bg-slate-50 transition-colors">Manage Projects</button>
            <button onclick="switchTab('importer')" id="btn-importer"
                class="tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-[#0a192f] text-white shadow-sm transition-colors">CSV Importer</button>
HTML;
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 space-y-6">

            <!-- Importer Tab -->
            <div id="tab-importer" class="tab-content active">
                <div class="max-w-2xl bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8">
                    <h2 class="text-xl font-bold mb-4">🚀 CSV Learning Engine</h2>
                    <p class="text-slate-500 text-sm mb-6">Upload a CSV file. The system will automatically learn new
                        metrics from the headers and create a new project with all rows.</p>

                    <form id="csv-upload-form" class="space-y-4">
                        <input type="hidden" name="action" value="upload_csv">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="md:col-span-2 mb-2 flex gap-4">
                                <button type="button" onclick="toggleProjectType('new')" id="btn-new-project" class="flex-1 py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all">Create New Project</button>
                                <button type="button" onclick="toggleProjectType('existing')" id="btn-existing-project" class="flex-1 py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all">Use Existing Project</button>
                            </div>
                            
                            <div id="container-new-project" class="md:col-span-2">
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Create New Project Name</label>
                                <input type="text" name="project_name" id="importer-project-name" placeholder="Enter new project name..."
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-colors duration-200">
                            </div>

                             <div id="container-existing-project" class="md:col-span-2 hidden">
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select Existing Project</label>
                                <select name="project_id" id="importer-project-select" onchange="loadImporterExistingFiles()" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-colors duration-200">
                                    <option value="">-- Select Project --</option>
                                </select>
                                <div id="importer-existing-files-container" class="mt-3 hidden p-4 bg-slate-50 border border-slate-200 rounded-xl">
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Existing Files in Project</label>
                                    <ul id="importer-existing-files-list" class="space-y-1.5 text-xs text-slate-600 max-h-40 overflow-y-auto"></ul>
                                </div>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Parameter Category (For ANY new CSV headers)</label>
                                <select name="parameter_category" id="importer-category-select" onchange="toggleNewCategoryInput()" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-colors duration-200">
                                    <option value="Physical">Physical</option>
                                    <option value="Cognitive">Cognitive</option>
                                    <option value="Nutritional">Nutritional</option>
                                </select>
                            </div>
                            <div class="md:col-span-2 hidden" id="new-category-container">
                                <label class="block text-sm font-semibold text-slate-700 mb-1">New Category Name</label>
                                <input type="text" name="new_parameter_category" id="new-category-input" placeholder="Type new category..."
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-colors duration-200">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-semibold text-slate-700 mb-1">File Name / Session Name (Optional)</label>
                                <input type="text" name="file_custom_name" placeholder="e.g., Week 1 Post-Game, Pre-Season Testing..."
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-colors duration-200">
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Select CSV File</label>
                            <input type="file" name="csv_file" accept=".csv" required
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>
                        <button type="submit" id="upload-btn"
                            class="w-full py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-lg transition-all">Start
                            Ingestion</button>
                    </form>
                    <div id="upload-status" class="mt-4 text-sm font-medium hidden"></div>
                </div>
            </div>

            <!-- Project Setup Tab -->
            <div id="tab-setup" class="tab-content">
                <div class="max-w-4xl bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8">
                    <h2 class="text-xl font-bold mb-4">⚙️ Manual Project Setup</h2>
                    <p class="text-slate-500 text-sm mb-6">Select from the dictionary of known parameters to create a
                        custom testing project.</p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">New Project Name</label>
                                <input type="text" id="manual-project-name"
                                    placeholder="e.g. Vertical Jump Specialist Test"
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 transition-colors disabled:opacity-50 disabled:cursor-not-allowed outline-none">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Project Category</label>
                                <select id="manual-project-category" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="General">General</option>
                                    <option value="Physical">Physical</option>
                                    <option value="Cognitive">Cognitive</option>
                                    <option value="Nutritional">Nutritional</option>
                                </select>
                            </div>
                            <button id="btn-create-manual" onclick="createManualProject()"
                                class="w-full py-3 bg-[#0a192f] text-white font-bold rounded-xl shadow-lg hover:bg-slate-800 transition-all">Create
                                Project with Selection</button>
                        </div>
                        <div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Filter by Category</label>
                                <select id="setup-category-select" onchange="loadParameters()" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-colors duration-200">
                                    <option value="">All Categories</option>
                                </select>
                            </div>

                            <div class="flex justify-between items-center mb-2">
                                <label class="block text-sm font-semibold text-slate-700 flex items-center gap-2">
                                    Available Metrics
                                    <span class="bg-blue-100 text-blue-600 px-2 py-0.5 rounded-[4px] text-[10px] tracking-wider uppercase font-black">Auto-Discovered</span>
                                </label>
                                <div class="flex items-center gap-2">
                                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-600 bg-white border border-slate-200 rounded-lg px-3 py-1.5">
                                        <input type="checkbox" id="setup-select-all" onchange="toggleSelectAllMetrics(this.checked)">
                                        Select all
                                    </label>
                                    <button onclick="deleteDisplayedParameters()" class="text-xs font-bold text-red-500 bg-red-50 px-3 py-1.5 rounded-lg hover:bg-red-100 transition-colors flex items-center gap-1 border border-red-200 shadow-sm">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                        Delete Displayed
                                    </button>
                                </div>
                            </div>
                            <div id="parameters-list"
                                class="space-y-2 max-h-[400px] overflow-y-auto p-4 bg-slate-50 rounded-xl border border-slate-200 shadow-inner">
                                <!-- Parameters will be loaded here -->
                                <p class="text-slate-400 text-center py-4">Loading dictionary...</p>
                            </div>
                        </div>
                    </div>
                    <div id="form-designer-panel" class="mt-8 hidden border-t border-slate-100 pt-8">
                        <h3 class="text-lg font-bold text-[#0a192f] mb-2">Form Designer</h3>
                        <p class="text-sm text-slate-500 mb-4">Mark which fields are Demographic (public testee form) vs Testing Parameters (specialist entry later).</p>
                        <div class="overflow-x-auto border border-slate-200 rounded-xl">
                            <table class="w-full text-sm">
                                <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider">
                                    <tr>
                                        <th class="p-3 text-left">Field Label</th>
                                        <th class="p-3 text-left">Type</th>
                                        <th class="p-3 text-left">Mandatory</th>
                                        <th class="p-3 text-left">Demographic</th>
                                    </tr>
                                </thead>
                                <tbody id="form-designer-body" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                        <div class="mt-4 flex flex-wrap gap-3">
                            <button type="button" onclick="addDesignerFieldRow('', 'text', false, true)" class="px-4 py-2 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold text-xs">+ Add Field</button>
                            <button type="button" onclick="saveFormDesignerDraft()" class="px-4 py-2 rounded-lg bg-slate-700 hover:bg-slate-800 text-white font-semibold text-xs">Save Draft</button>
                            <button type="button" onclick="publishFormDesigner()" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs">Publish</button>
                            <span id="form-designer-publish-link" class="text-xs text-emerald-700 font-semibold"></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Data Entry Tab -->
            <div id="tab-entry" class="tab-content">
                <div class="max-w-4xl bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8">
                    <h2 class="text-xl font-bold mb-4">✍️ Dynamic Data Entry</h2>
                    <p class="text-slate-500 text-sm mb-6">Select a project to generate its specific entry form.</p>

                    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Select Project</label>
                            <select id="entry-project-select" onchange="loadProjectForm(); loadEntryFiles();"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="">-- Choose a Project --</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Select File / Session</label>
                            <select id="entry-file-select"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="">-- Manual Entry (No File) --</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Select Athlete</label>
                            <select id="entry-athlete-select"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="">-- Choose Athlete --</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Filter parameters</label>
                            <select id="entry-category-select" onchange="renderEntryForm()"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="">-- All Categories --</option>
                            </select>
                        </div>
                    </div>

                    <div id="dynamic-form-container" class="hidden border-t border-slate-100 pt-8">
                        <h3 class="font-bold text-lg mb-6 flex items-center gap-2">
                            <span class="p-2 bg-blue-100 text-blue-600 rounded-lg">📋</span>
                            Test Metrics for <span id="current-project-label" class="text-blue-600">...</span>
                        </h3>
                        <form id="manual-entry-form" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            <!-- Dynamic inputs will go here -->
                        </form>
                        <div class="mt-8 flex justify-end">
                            <button onclick="saveManualResult()"
                                class="px-8 py-3 bg-green-600 hover:bg-green-700 text-white font-bold rounded-xl shadow-lg transition-all">Save
                                Test Results</button>
                        </div>
                    </div>

                    <div id="tester-entry-container" class="mt-10 border-t border-slate-100 pt-8">
                        <h3 class="font-bold text-lg mb-4 flex items-center gap-2"><span class="p-2 bg-emerald-100 text-emerald-700 rounded-lg">🧪</span> Tester Data Entry (Project Testees)</h3>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-5">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Project</label>
                                <select id="tester-project-select" onchange="onTesterProjectChange()" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 outline-none">
                                    <option value="">-- Choose Project --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Testee</label>
                                <select id="tester-testee-select" onchange="onTesterTesteeChange()" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 outline-none">
                                    <option value="">-- Choose Testee --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Search by Testee ID</label>
                                <div class="flex gap-2">
                                    <input type="text" id="tester-testee-id-search" placeholder="e.g. PROJ-2026-002" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 outline-none">
                                    <button type="button" onclick="searchTesterByUniqueId()" class="px-4 py-3 bg-slate-700 hover:bg-slate-800 text-white rounded-xl text-xs font-bold">Search</button>
                                </div>
                            </div>
                            <div class="flex items-end gap-2">
                                <button type="button" onclick="saveTesterDataEntry()" class="px-5 py-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-sm font-bold">Save Complete Form</button>
                                <button type="button" id="tester-export-btn" onclick="exportTesterDataEntry()" class="px-5 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-sm font-bold disabled:opacity-50" disabled>Export</button>
                            </div>
                        </div>
                        <div id="tester-demographics-panel" class="mb-6 p-4 rounded-xl border border-emerald-200 bg-emerald-50/40 hidden">
                            <h4 class="text-sm font-bold text-emerald-800 mb-2">Testee Demographics</h4>
                            <div id="tester-demographics-body" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3"></div>
                        </div>
                        <form id="tester-entry-form" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-6"></form>
                        <div class="overflow-x-auto border border-slate-100 rounded-xl">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead id="tester-results-thead" class="bg-slate-50 text-slate-600 uppercase tracking-wider text-[10px] font-black"></thead>
                                <tbody id="tester-results-tbody" class="divide-y divide-slate-100">
                                    <tr><td class="p-4 text-slate-400">Select project to view tester results.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Data Explorer Tab -->
            <div id="tab-explorer" class="tab-content">
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8">
                    <h2 class="text-xl font-bold mb-4">🔍 Project Data Explorer</h2>
                    <p class="text-slate-500 text-sm mb-6">Select a project to view all ingested and recorded data.</p>

                    <div class="mb-8 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Select Project</label>
                            <select id="explorer-project-select" onchange="loadExplorerFiles(); loadExplorerKPIs();"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="">-- Choose a Project --</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Select Category</label>
                            <select id="explorer-category-select" onchange="loadExplorerFiles(); loadProjectData(); loadExplorerKPIs();"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                <option value="">-- All Categories --</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Select File</label>
                            <select id="explorer-file-select" onchange="loadProjectData(); loadExplorerKPIs();" disabled
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none disabled:opacity-50">
                                <option value="">-- Choose Project First --</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Search Athlete (Name or ID)</label>
                            <div class="relative">
                                <span class="absolute left-4 top-1/2 -translate-y-1/2 text-slate-400">🔍</span>
                                <input type="text" id="explorer-search" oninput="filterExplorerTable()"
                                    placeholder="e.g. Name/ ID"
                                    class="w-full pl-10 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>
                        </div>
                    </div>
                    
                    <!-- KPI Dashboard -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
                        <div class="bg-blue-50/50 border border-blue-100 rounded-xl p-5 flex items-center justify-between shadow-sm">
                            <div>
                                <p class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-1">Total Athletes</p>
                                <p id="kpi-athletes" class="text-3xl font-black text-slate-800">0</p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center text-blue-600 text-xl">🏃</div>
                        </div>
                        <div class="bg-purple-50/50 border border-purple-100 rounded-xl p-5 flex items-center justify-between shadow-sm">
                            <div>
                                <p class="text-xs font-bold text-purple-600 uppercase tracking-wider mb-1">Total Sessions</p>
                                <p id="kpi-files" class="text-3xl font-black text-slate-800">0</p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-purple-100 flex items-center justify-center text-purple-600 text-xl">📁</div>
                        </div>
                        <div class="bg-emerald-50/50 border border-emerald-100 rounded-xl p-5 flex items-center justify-between shadow-sm">
                            <div>
                                <p class="text-xs font-bold text-emerald-600 uppercase tracking-wider mb-1">Total Data Points</p>
                                <p id="kpi-rows" class="text-3xl font-black text-slate-800">0</p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600 text-xl">📊</div>
                        </div>
                    </div>

                    <div class="mb-4 flex justify-end">
                        <button onclick="clearExplorer()" class="text-xs font-bold text-red-500 bg-red-50 px-3 py-1.5 rounded-lg hover:bg-red-100 transition-colors flex items-center gap-1 border border-red-200 shadow-sm">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"></path></svg>
                            Close / Reset Viewer
                        </button>
                    </div>

                    <div id="explorer-table-container"
                        class="overflow-x-auto border border-slate-100 rounded-xl hidden">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead id="explorer-thead"
                                class="bg-slate-50 text-slate-600 uppercase tracking-wider text-[10px] font-black">
                                <!-- Headers will be dynamic -->
                            </thead>
                            <tbody id="explorer-tbody" class="divide-y divide-slate-100">
                                <!-- Data will be loaded here -->
                            </tbody>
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
                                <tbody id="it-testee-submissions-body" class="divide-y divide-slate-100">
                                    <tr><td colspan="5" class="p-4 text-slate-400">Select a project to view submissions.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Manage Projects Tab -->
            <div id="tab-manage" class="tab-content">
                <div class="max-w-4xl bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8">
                    <h2 class="text-xl font-bold mb-4">🗑️ Manage Projects & Data</h2>
                    <p class="text-slate-500 text-sm mb-6">Select a project to clear its imported data or delete it
                        entirely.</p>

                    <div class="mb-8 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Select Project</label>
                            <div class="flex gap-2">
                                <select id="manage-project-select" onchange="loadManageFiles()"
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- Choose a Project --</option>
                                </select>
                                <button onclick="editProjectTemplate()" id="btn-edit-template" disabled
                                    class="whitespace-nowrap px-4 py-3 bg-slate-100 text-slate-600 font-bold rounded-xl border border-slate-200 hover:bg-slate-200 transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                                    ✏️ Edit Template
                                </button>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Select File / Session</label>
                            <select id="manage-file-select" onchange="toggleFileDeleteBtn()" disabled
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none disabled:opacity-50">
                                <option value="">-- Choose Project First --</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-8">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-base font-bold text-[#0a192f]">Public Registration Projects</h3>
                            <div class="flex gap-2">
                                <button type="button" onclick="openBulkMoveModal()" id="btn-reorganize-projects"
                                    class="px-4 py-2 rounded-xl bg-[#0a192f] hover:bg-slate-800 text-white font-bold text-xs shadow-lg transition-all disabled:opacity-50"
                                    disabled>Rename & Push Selected</button>
                                <button type="button" onclick="deleteSelectedManagedProjects()" id="btn-delete-selected-projects"
                                    class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white font-bold text-xs disabled:opacity-50"
                                    disabled>Delete Selected</button>
                            </div>
                        </div>
                        <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white">
                            <table class="w-full text-sm">
                                <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider">
                                    <tr>
                                        <th class="p-3 text-left w-10">
                                            <input type="checkbox" id="manage-projects-select-all" onchange="toggleManageProjectsSelectAll(this.checked)">
                                        </th>
                                        <th class="p-3 text-left">Project</th>
                                        <th class="p-3 text-left">Category</th>
                                        <th class="p-3 text-left">Status</th>
                                        <th class="p-3 text-left">Testee Count</th>
                                        <th class="p-3 text-left">Link</th>
                                        <th class="p-3 text-left">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="manage-public-projects-body" class="divide-y divide-slate-100">
                                    <tr><td colspan="6" class="p-4 text-slate-400">Loading...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="mb-8 rounded-2xl border border-slate-200 bg-slate-50/80 p-6">
                        <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4 mb-5">
                            <div>
                                <h3 class="text-base font-bold text-[#0a192f]">Delete Categories</h3>
                                <p class="text-sm text-slate-500 mt-1">Remove CSV-imported categories safely. If files or other records still use a category, move them first and the old category will disappear once empty.</p>
                            </div>
                            <div id="manage-category-usage-summary" class="text-xs font-semibold text-slate-500 bg-white border border-slate-200 rounded-xl px-3 py-2">
                                Select a category to inspect usage.
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Category to Delete</label>
                                <select id="manage-category-delete-select" onchange="refreshManageCategoryUsage()"
                                    class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- Choose Category --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Move Linked Items To</label>
                                <select id="manage-category-move-select" onchange="toggleManageNewCategoryInput()"
                                    class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- Only needed if category is in use --</option>
                                </select>
                            </div>
                            <div id="manage-category-new-wrap" class="hidden">
                                <label class="block text-sm font-semibold text-slate-700 mb-1">New Category Name</label>
                                <input type="text" id="manage-category-new-input" placeholder="Type new category..."
                                    class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>
                        </div>
                        <label class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-slate-700">
                            <input type="checkbox" id="manage-category-delete-params" onchange="refreshManageCategoryUsage()">
                            Delete parameters in this category instead of moving them
                        </label>
                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <div id="manage-category-usage-pills" class="flex flex-wrap gap-2 text-xs font-bold text-slate-600"></div>
                            <button type="button" onclick="deleteManageCategory()" id="btn-delete-category"
                                class="ml-auto px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white font-bold text-xs shadow-sm transition-all">
                                Delete Category
                            </button>
                        </div>
                    </div>
                    <div class="flex flex-col md:flex-row gap-4 border-t border-slate-100 pt-8">
                        <div class="flex-1 bg-blue-50 rounded-xl p-6 border border-blue-200 flex flex-col justify-between">
                            <div>
                                <h3 class="font-bold text-blue-800 mb-2">Delete Selected File</h3>
                                <p class="text-sm text-blue-700 mb-4">Deletes all test results associated ONLY with the selected file. Other data remains intact.</p>
                            </div>
                            <button onclick="deleteProjectFile()" id="btn-delete-file" disabled
                                class="w-full mt-auto py-3 bg-white text-blue-600 border border-blue-300 hover:bg-blue-100 font-bold rounded-xl shadow-sm transition-all disabled:opacity-50 disabled:cursor-not-allowed">Delete
                                File Data</button>
                        </div>
                        <div class="flex-1 bg-amber-50 rounded-xl p-6 border border-amber-200 flex flex-col justify-between">
                            <div>
                                <h3 class="font-bold text-amber-800 mb-2">Clear Project Data</h3>
                                <p class="text-sm text-amber-700 mb-4">Deletes all imported test results and metrics for
                                    this project. Athletes and the project itself will remain.</p>
                            </div>
                            <button onclick="clearProjectData()"
                                class="w-full mt-auto py-3 bg-white text-amber-600 border border-amber-300 hover:bg-amber-100 font-bold rounded-xl shadow-sm transition-all shadow-lg">Clear
                                All Data</button>
                        </div>
                        <div class="flex-1 bg-red-50 rounded-xl p-6 border border-red-200 flex flex-col justify-between">
                            <div>
                                <h3 class="font-bold text-red-800 mb-2">Delete Entire Project</h3>
                                <p class="text-sm text-red-700 mb-4">Action cannot be undone. Completely removes the
                                    project, all its linked parameters, and all test results.</p>
                            </div>
                            <button onclick="deleteProject()"
                                class="w-full mt-auto py-3 bg-red-600 hover:bg-red-700 text-white font-bold rounded-xl shadow-lg transition-all">Delete
                                Project</button>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- Project Management Modal -->
    <div id="project-manage-modal" class="fixed inset-0 z-[100] hidden">
        <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="closeProjectModal()"></div>
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-lg bg-white shadow-2xl rounded-3xl overflow-hidden border border-white/20">
            <div class="p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                <h3 class="text-xl font-bold text-[#0a192f] flex items-center gap-2">
                    <span class="p-2 bg-blue-100 text-blue-600 rounded-xl">🛠️</span>
                    Manage Project
                </h3>
                <button onclick="closeProjectModal()" class="p-2 hover:bg-slate-200 rounded-full transition-colors text-slate-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            
            <div class="p-8 space-y-6">
                <!-- Project Details -->
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Project Name</label>
                        <input type="text" id="modal-project-name" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Move to Category</label>
                            <select id="modal-project-category" onchange="toggleModalNewCategory()" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                                <!-- Loaded via JS -->
                            </select>
                        </div>
                        <div id="modal-new-category-wrap" class="hidden">
                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">New Category</label>
                            <input type="text" id="modal-new-category" placeholder="Type name..." class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                        </div>
                    </div>
                    
                    <button onclick="saveProjectDetails()" id="btn-save-project" class="w-full py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-2xl shadow-lg shadow-blue-500/20 transition-all">Save Changes</button>
                </div>

                <div class="relative py-2 flex items-center">
                    <div class="flex-grow border-t border-slate-100"></div>
                    <span class="flex-shrink mx-4 text-[10px] font-black uppercase tracking-widest text-slate-300">Quick Add CSV Data</span>
                    <div class="flex-grow border-t border-slate-100"></div>
                </div>

                <!-- Add Files Section -->
                <form id="modal-file-form" class="space-y-4">
                    <input type="hidden" name="action" value="upload_csv">
                    <input type="hidden" name="project_id" id="modal-project-id">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Select CSV File</label>
                        <input type="file" name="csv_file" accept=".csv" class="w-full px-4 py-2 text-sm bg-slate-50 border border-slate-200 rounded-2xl file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-black file:bg-blue-600 file:text-white hover:file:bg-blue-700">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Session Name (Optional)</label>
                        <input type="text" name="file_custom_name" placeholder="e.g. Phase 2 Testing" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl focus:ring-2 focus:ring-blue-500 outline-none transition-all text-sm">
                    </div>
                    <button type="submit" id="btn-modal-upload" class="w-full py-3 bg-[#0a192f] hover:bg-slate-800 text-white font-bold rounded-2xl shadow-lg transition-all text-sm">Upload & Process</button>
                </form>
                <div id="modal-upload-status" class="text-center text-xs font-bold hidden"></div>
            </div>
        </div>
    </div>

    <script>
        // Tab Switching
        function switchTab(tab) {
            loadCategories();
            document.querySelectorAll('.tab-btn').forEach(b => {
                b.classList.remove('bg-[#0a192f]', 'text-white', 'shadow-lg');
                b.classList.add('bg-white', 'text-slate-500', 'border', 'border-slate-200');
            });
            document.getElementById('btn-' + tab).classList.remove('bg-white', 'text-slate-500', 'border', 'border-slate-200');
            document.getElementById('btn-' + tab).classList.add('bg-[#0a192f]', 'text-white', 'shadow-lg');

            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            document.getElementById('tab-' + tab).classList.add('active');

            if (tab === 'importer') loadImporterProjects(); // Added
            if (tab === 'setup') loadParameters();
            if (tab === 'entry') {
                loadProjects();
                loadAthletes();
            }
            if (tab === 'explorer') {
                loadExplorerProjects();
                loadExplorerKPIs();
                loadManageProjectRegistry();
            }
            if (tab === 'manage') {
                loadManageProjects();
            }
        }

        // Dynamic category cache for all dropdowns
        let dynamicCategories = [];

        function toggleNewCategoryInput() {
            const select = document.getElementById('importer-category-select');
            const wrap = document.getElementById('new-category-container');
            const input = document.getElementById('new-category-input');
            if (!select || !wrap || !input) return;
            const isNew = select.value === '__new__';
            wrap.classList.toggle('hidden', !isNew);
            if (!isNew) input.value = '';
        }

        function setSelectOptions(selectEl, options, selectedValue = '') {
            if (!selectEl) return;
            const current = selectedValue || selectEl.value || '';
            selectEl.innerHTML = '';
            options.forEach(opt => {
                const node = document.createElement('option');
                node.value = opt.value;
                node.textContent = opt.label;
                selectEl.appendChild(node);
            });
            if (Array.from(selectEl.options).some(o => o.value === current)) {
                selectEl.value = current;
            }
        }

        function populateCategoryDropdowns() {
            const cats = Array.isArray(dynamicCategories) ? dynamicCategories : [];

            const importerSelect = document.getElementById('importer-category-select');
            if (importerSelect) {
                const importerOptions = cats.map(c => ({ value: c, label: c }));
                importerOptions.push({ value: '__new__', label: '+ Add New Category' });
                if (importerOptions.length === 1) {
                    importerOptions.unshift({ value: 'Physical', label: 'Physical' });
                }
                setSelectOptions(importerSelect, importerOptions, importerSelect.value || importerOptions[0].value);
                toggleNewCategoryInput();
            }

            const setupSelect = document.getElementById('setup-category-select');
            if (setupSelect) {
                const setupOptions = [{ value: '', label: 'All Categories' }, ...cats.map(c => ({ value: c, label: c }))];
                setSelectOptions(setupSelect, setupOptions, setupSelect.value);
            }

            const entrySelect = document.getElementById('entry-category-select');
            if (entrySelect) {
                const entryOptions = [{ value: '', label: '-- All Categories --' }, ...cats.map(c => ({ value: c, label: c }))];
                setSelectOptions(entrySelect, entryOptions, entrySelect.value);
            }

            const explorerSelect = document.getElementById('explorer-category-select');
            if (explorerSelect) {
                const explorerOptions = [{ value: '', label: '-- All Categories --' }, ...cats.map(c => ({ value: c, label: c }))];
                setSelectOptions(explorerSelect, explorerOptions, explorerSelect.value);
            }
        }

        function loadCategories() {
            return fetch('api_dynamic_handler.php?action=get_categories')
                .then(r => r.json())
                .then(data => {
                    if (data.ok && Array.isArray(data.categories) && data.categories.length > 0) {
                        dynamicCategories = data.categories;
                    } else {
                        dynamicCategories = ['Physical', 'Cognitive', 'Nutritional'];
                    }
                    populateCategoryDropdowns();
                })
                .catch(() => {
                    dynamicCategories = ['Physical', 'Cognitive', 'Nutritional'];
                    populateCategoryDropdowns();
                });
        }

        // Initial load for active tab
        document.addEventListener('DOMContentLoaded', () => {
            loadImporterProjects();
            loadCategories();
        });

        function toggleProjectType(type) {
            const containerExisting = document.getElementById('container-existing-project');
            const containerNew = document.getElementById('container-new-project');
            const btnExisting = document.getElementById('btn-existing-project');
            const btnNew = document.getElementById('btn-new-project');
            const projectSelect = document.getElementById('importer-project-select');
            const newProjectInput = document.getElementById('importer-project-name');

            if (type === 'existing') {
                containerExisting.classList.remove('hidden');
                containerNew.classList.add('hidden');
                
                btnExisting.classList.replace('bg-slate-100', 'bg-blue-600');
                btnExisting.classList.replace('text-slate-600', 'text-white');
                btnExisting.classList.add('shadow-md');
                
                btnNew.classList.replace('bg-blue-600', 'bg-slate-100');
                btnNew.classList.replace('text-white', 'text-slate-600');
                btnNew.classList.remove('shadow-md');
                
                newProjectInput.value = ''; // clear hidden field
            } else {
                containerExisting.classList.add('hidden');
                containerNew.classList.remove('hidden');
                
                btnNew.classList.replace('bg-slate-100', 'bg-blue-600');
                btnNew.classList.replace('text-slate-600', 'text-white');
                btnNew.classList.add('shadow-md');
                
                btnExisting.classList.replace('bg-blue-600', 'bg-slate-100');
                btnExisting.classList.replace('text-white', 'text-slate-600');
                btnExisting.classList.remove('shadow-md');
                
                projectSelect.value = ''; // clear hidden field
            }
        }

        function loadImporterProjects() {
            fetch('api_dynamic_handler.php?action=get_projects')
                .then(r => r.json())
                .then(data => {
                    const sel = document.getElementById('importer-project-select');
                    sel.innerHTML = '<option value="">-- Select Project --</option>';
                    if (data.ok) {
                        data.projects.forEach(p => {
                            const opt = document.createElement('option');
                            opt.value = p.ProjectID;
                            opt.textContent = p.ProjectName;
                            sel.appendChild(opt);
                        });
                    }
                });
        }

        // Load Projects for Explorer
        function loadExplorerProjects() {
            fetch('api_dynamic_handler.php?action=get_projects')
                .then(r => r.json())
                .then(data => {
                    const sel = document.getElementById('explorer-project-select');
                    sel.innerHTML = '<option value="">-- Choose a Project --</option>';
                    if (data.ok) {
                        data.projects.forEach(p => {
                            const opt = document.createElement('option');
                            opt.value = p.ProjectID;
                            opt.textContent = p.ProjectName;
                            sel.appendChild(opt);
                        });
                    }
                });
        }

        // CSV Upload
        document.getElementById('csv-upload-form').onsubmit = function (e) {
            e.preventDefault();
            const catSelect = document.getElementById('importer-category-select');
            const newCatInput = document.getElementById('new-category-input');
            if (catSelect && catSelect.value === '__new__' && (!newCatInput || !newCatInput.value.trim())) {
                alert('Please type a new category name.');
                return;
            }
            const btn = document.getElementById('upload-btn');
            const status = document.getElementById('upload-status');
            btn.disabled = true;
            btn.textContent = 'Processing...';
            status.classList.remove('hidden', 'text-red-600', 'text-green-600');
            status.textContent = 'Uploading and processing CSV...';

            fetch('api_dynamic_handler.php', {
                method: 'POST',
                body: new FormData(this)
            })
                .then(r => r.json())
                .then(data => {
                    btn.disabled = false;
                    btn.textContent = 'Start Ingestion';
                    if (data.ok) {
                        status.classList.add('text-green-600');
                        status.textContent = data.message;
                        this.reset();
                        loadCategories();
                        toggleNewCategoryInput();
                    } else {
                        status.classList.add('text-red-600');
                        status.textContent = data.message;
                    }
                })
                .catch(() => {
                    btn.disabled = false;
                    btn.textContent = 'Start Ingestion';
                    status.classList.add('text-red-600');
                    status.textContent = 'Network or server error.';
                });
        };

        // Load Parameters for Setup
        function loadParameters() {
            const list = document.getElementById('parameters-list');
            const catSelect = document.getElementById('setup-category-select');
            
            // Show loading state
            list.innerHTML = `
                <div class="flex flex-col items-center justify-center py-12 gap-3">
                    <div class="w-8 h-8 border-4 border-blue-600 border-t-transparent rounded-full animate-spin"></div>
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-widest">Filtering Dictionary...</p>
                </div>
            `;

            let query = 'api_dynamic_handler.php?action=get_all_parameters';
            if (catSelect && catSelect.value) {
                query += '&category=' + encodeURIComponent(catSelect.value);
            }

            fetch(query)
                .then(r => r.json())
                .then(data => {
                    list.innerHTML = '';
                    if (data.ok && data.parameters.length > 0) {
                        data.parameters.forEach(p => {
                            const div = document.createElement('label');
                            div.className = 'group flex items-center justify-between p-4 bg-white rounded-2xl border border-slate-100 hover:border-blue-500 hover:shadow-md hover:shadow-blue-500/5 cursor-pointer transition-all duration-300';
                            
                            // Color coding categories
                            let catColor = 'bg-slate-100 text-slate-500';
                            if (p.Category === 'Physical') catColor = 'bg-emerald-100 text-emerald-600';
                            if (p.Category === 'Cognitive') catColor = 'bg-purple-100 text-purple-600';
                            if (p.Category === 'Nutritional') catColor = 'bg-amber-100 text-amber-600';

                            div.innerHTML = `
                                <div class="flex items-center gap-4">
                                    <div class="relative flex items-center justify-center">
                                        <input type="checkbox" name="param_check" value="${p.ParameterID}" class="w-5 h-5 rounded-lg border-2 border-slate-200 text-blue-600 focus:ring-blue-500 transition-all cursor-pointer">
                                    </div>
                                    <div>
                                        <p class="text-sm font-bold text-slate-800 group-hover:text-blue-600 transition-colors">${p.ParameterName}</p>
                                        <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mt-0.5">${p.Category || 'Physical'}</p>
                                    </div>
                                </div>
                                <div class="opacity-0 group-hover:opacity-100 transition-opacity">
                                    <span class="px-2 py-0.5 rounded-[4px] text-[9px] font-black uppercase tracking-widest ${catColor}">Select</span>
                                </div>
                            `;
                            list.appendChild(div);
                        });
                        bindMetricCheckboxEvents();
                    } else {
                        const selectAll = document.getElementById('setup-select-all');
                        if (selectAll) selectAll.checked = false;
                        list.innerHTML = `
                            <div class="text-center py-20 bg-slate-50/50 rounded-2xl border-2 border-dashed border-slate-100">
                                <p class="text-slate-400 font-bold text-sm">No metrics found for this category.</p>
                                <p class="text-slate-300 text-xs mt-1 lowercase">Try uploading a CSV to auto-discover more.</p>
                            </div>
                        `;
                    }
                    
                    if (editModeProjectId) {
                        setupEditModeUI();
                    }
                })
                .catch(err => {
                    console.error('Fetch error:', err);
                    list.innerHTML = '<p class="text-red-500 text-center py-4 font-bold">Failed to load dictionary.</p>';
                });
        }

        function bindMetricCheckboxEvents() {
            const selectAll = document.getElementById('setup-select-all');
            const checks = Array.from(document.querySelectorAll('input[name="param_check"]'));
            if (!selectAll) return;
            selectAll.checked = checks.length > 0 && checks.every(c => c.checked);
            checks.forEach(c => c.addEventListener('change', () => {
                const current = Array.from(document.querySelectorAll('input[name="param_check"]'));
                selectAll.checked = current.length > 0 && current.every(x => x.checked);
            }));
        }

        function toggleSelectAllMetrics(checked) {
            document.querySelectorAll('input[name="param_check"]').forEach(c => {
                c.checked = !!checked;
            });
        }

        let editModeProjectId = null;
        let formDesignerProjectId = 0;
        let testerFields = [];
        let testerResultsCache = [];
        let testerTesteesCache = [];
        let testerSelectedTestee = null;
        let manageCategoryUsage = [];

        function resetSetupMode() {
            editModeProjectId = null;
            document.getElementById('manual-project-name').value = '';
            document.getElementById('manual-project-name').disabled = false; 
            
            const btn = document.getElementById('btn-create-manual');
            if (btn) {
                btn.textContent = 'Create Project with Selection';
                btn.setAttribute('onclick', `createManualProject()`);
                btn.classList.add('bg-[#0a192f]', 'hover:bg-slate-800');
                btn.classList.remove('bg-blue-600', 'hover:bg-blue-700');
            }
        }

        function setupEditModeUI() {
            const projectId = editModeProjectId;
            const selectEl = document.getElementById('manage-project-select');
            const projectName = selectEl.options[selectEl.selectedIndex].text;

            document.getElementById('manual-project-name').value = projectName;
            document.getElementById('manual-project-name').disabled = true; 
            
            const btn = document.getElementById('btn-create-manual');
            btn.textContent = 'Update Project Schema';
            btn.setAttribute('onclick', `updateManualProject(${projectId})`);
            btn.classList.add('bg-blue-600', 'hover:bg-blue-700');
            btn.classList.remove('bg-[#0a192f]', 'hover:bg-slate-800');

            fetch(`api_dynamic_handler.php?action=get_project_params&projectId=${projectId}`)
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        const paramIds = data.parameters.map(p => p.ParameterID.toString());
                        document.querySelectorAll('input[name="param_check"]').forEach(c => {
                            if (paramIds.includes(c.value.toString())) {
                                c.checked = true;
                            }
                        });
                    }
                });
        }

        // Create Manual Project
        function createManualProject() {
            const name = document.getElementById('manual-project-name').value;
            const category = document.getElementById('manual-project-category').value;
            const checks = document.querySelectorAll('input[name="param_check"]:checked');
            const params = Array.from(checks).map(c => c.value);

            if (!name || params.length === 0) {
                alert('Please provide a project name and select at least one parameter.');
                return;
            }

            const fd = new FormData();
            fd.append('action', 'create_manual_project');
            fd.append('project_name', name);
            fd.append('category', category);
            params.forEach(p => fd.append('params[]', p));

            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        formDesignerProjectId = Number(data.projectId || 0);
                        if (!formDesignerProjectId) {
                            alert('Project created but form designer could not open.');
                            return;
                        }
                        openFormDesigner(formDesignerProjectId);
                    } else {
                        alert(data.message);
                    }
                });
        }

        function openFormDesigner(projectId) {
            formDesignerProjectId = Number(projectId || 0);
            const panel = document.getElementById('form-designer-panel');
            const body = document.getElementById('form-designer-body');
            const link = document.getElementById('form-designer-publish-link');
            if (!panel || !body) return;
            panel.classList.remove('hidden');
            body.innerHTML = '<tr><td colspan="4" class="p-3 text-slate-400">Loading fields...</td></tr>';
            if (link) link.textContent = '';

            fetch(`api_dynamic_handler.php?action=get_project_params&projectId=${formDesignerProjectId}`)
                .then(r => r.json())
                .then(pData => {
                    const params = (pData && pData.ok && Array.isArray(pData.parameters)) ? pData.parameters : [];
                    return fetch(`api_dynamic_handler.php?action=get_project_form_fields&projectId=${formDesignerProjectId}`)
                        .then(r => r.json())
                        .then(fData => ({ params, fields: (fData && fData.ok && Array.isArray(fData.fields)) ? fData.fields : [] }));
                })
                .then(({ params, fields }) => {
                    body.innerHTML = '';
                    if (fields.length > 0) {
                        fields.forEach(f => addDesignerFieldRow(f.field_label, f.field_type, Number(f.is_mandatory) === 1, Number(f.is_demographic) === 1));
                        return;
                    }
                    // Seed defaults + selected metrics as testing parameters
                    addDesignerFieldRow('Full Name', 'text', true, true);
                    addDesignerFieldRow('Email', 'email', false, true);
                    addDesignerFieldRow('Phone', 'tel', true, true);
                    params.forEach(p => addDesignerFieldRow(p.ParameterName || '', 'number', false, false));
                })
                .catch(() => {
                    body.innerHTML = '<tr><td colspan="4" class="p-3 text-red-500">Could not load form designer.</td></tr>';
                });
        }

        function addDesignerFieldRow(label, type, mandatory, demographic) {
            const body = document.getElementById('form-designer-body');
            if (!body) return;
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="p-3"><input type="text" class="designer-label w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg" value="${(label || '').replace(/"/g, '&quot;')}"></td>
                <td class="p-3">
                    <select class="designer-type w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg">
                        <option value="text">text</option>
                        <option value="email">email</option>
                        <option value="date">date</option>
                        <option value="number">number</option>
                        <option value="tel">tel</option>
                    </select>
                </td>
                <td class="p-3"><input type="checkbox" class="designer-mandatory" ${mandatory ? 'checked' : ''}></td>
                <td class="p-3"><input type="checkbox" class="designer-demographic" ${demographic ? 'checked' : ''}></td>
            `;
            body.appendChild(tr);
            tr.querySelector('.designer-type').value = type || 'text';
        }

        function collectDesignerFields() {
            const rows = Array.from(document.querySelectorAll('#form-designer-body tr'));
            const out = [];
            rows.forEach((row) => {
                const label = (row.querySelector('.designer-label') || {}).value || '';
                const type = (row.querySelector('.designer-type') || {}).value || 'text';
                const mandatory = !!((row.querySelector('.designer-mandatory') || {}).checked);
                const demographic = !!((row.querySelector('.designer-demographic') || {}).checked);
                if (label.trim() !== '') {
                    out.push({
                        field_label: label.trim(),
                        field_type: type,
                        is_mandatory: mandatory ? 1 : 0,
                        is_demographic: demographic ? 1 : 0
                    });
                }
            });
            return out;
        }

        function saveFormDesignerDraft() {
            if (!formDesignerProjectId) {
                alert('Create/select a project first.');
                return;
            }
            const fields = collectDesignerFields();
            if (!fields.length) {
                alert('Add at least one field.');
                return;
            }
            const fd = new FormData();
            fd.append('action', 'save_project_form_fields');
            fd.append('projectId', String(formDesignerProjectId));
            fd.append('fields_json', JSON.stringify(fields));
            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => alert(data.message || (data.ok ? 'Saved.' : 'Failed.')))
                .catch(() => alert('Failed to save draft.'));
        }

        function publishFormDesigner() {
            if (!formDesignerProjectId) {
                alert('Create/select a project first.');
                return;
            }
            const fields = collectDesignerFields();
            if (!fields.length) {
                alert('Add at least one field.');
                return;
            }
            const fd1 = new FormData();
            fd1.append('action', 'save_project_form_fields');
            fd1.append('projectId', String(formDesignerProjectId));
            fd1.append('fields_json', JSON.stringify(fields));
            fetch('api_dynamic_handler.php', { method: 'POST', body: fd1 })
                .then(r => r.json())
                .then(s => {
                    if (!s.ok) throw new Error(s.message || 'Save failed');
                    const fd2 = new FormData();
                    fd2.append('action', 'publish_project_form');
                    fd2.append('projectId', String(formDesignerProjectId));
                    return fetch('api_dynamic_handler.php', { method: 'POST', body: fd2 });
                })
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) throw new Error(data.message || 'Publish failed');
                    const el = document.getElementById('form-designer-publish-link');
                    if (el) {
                        el.innerHTML = `Published: <a href="${data.link}" target="_blank" class="underline">${data.link}</a>`;
                    }
                    loadManageProjects();
                })
                .catch((e) => alert(e.message || 'Publish failed.'));
        }

        function updateManualProject(projectId) {
            const checks = document.querySelectorAll('input[name="param_check"]:checked');
            const params = Array.from(checks).map(c => c.value);

            if (params.length === 0) {
                alert('Please select at least one parameter for the project schema.');
                return;
            }

            const fd = new FormData();
            fd.append('action', 'update_manual_project');
            fd.append('projectId', projectId);
            params.forEach(p => fd.append('params[]', p));

            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        alert(data.message);
                        resetSetupMode();
                        loadParameters();
                    } else {
                        alert(data.message);
                    }
                });
        }

        // Delete Displayed Parameters
        function deleteDisplayedParameters() {
            const checks = document.querySelectorAll('input[name="param_check"]');
            const params = Array.from(checks).map(c => c.value);

            if (params.length === 0) {
                alert('No metrics displayed to delete.');
                return;
            }

            if (!confirm(`WARNING: You are about to permanently delete ${params.length} parameters from the global dictionary. This will also remove them from any associated projects. Test results will not be modified. Are you sure?`)) {
                return;
            }

            const fd = new FormData();
            fd.append('action', 'delete_parameters');
            params.forEach(p => fd.append('params[]', p));

            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        alert(data.message);
                        loadParameters();
                    } else {
                        alert(data.message);
                    }
                })
                .catch(err => {
                    console.error('Fetch error:', err);
                    alert('Failed to delete parameters.');
                });
        }

        // Load Projects for Entry
        function loadProjects() {
            fetch('api_dynamic_handler.php?action=get_projects')
                .then(r => r.json())
                .then(data => {
                    const sel = document.getElementById('entry-project-select');
                    const testerSel = document.getElementById('tester-project-select');
                    sel.innerHTML = '<option value="">-- Choose a Project --</option>';
                    if (testerSel) testerSel.innerHTML = '<option value="">-- Choose Project --</option>';
                    if (data.ok) {
                        data.projects.forEach(p => {
                            const opt = document.createElement('option');
                            opt.value = p.ProjectID;
                            opt.textContent = p.ProjectName;
                            sel.appendChild(opt);
                            if (testerSel) {
                                const tOpt = document.createElement('option');
                                tOpt.value = p.ProjectID;
                                tOpt.textContent = p.ProjectName;
                                testerSel.appendChild(tOpt);
                            }
                        });
                    }
                });
        }

        // Load Athletes for Entry
        function loadAthletes() {
            fetch('api_dynamic_handler.php?action=get_athletes')
                .then(r => r.json())
                .then(data => {
                    const sel = document.getElementById('entry-athlete-select');
                    sel.innerHTML = '<option value="">-- Choose Athlete --</option>';
                    if (data.ok) {
                        data.athletes.forEach(a => {
                            const opt = document.createElement('option');
                            opt.value = a.AthleteID;
                            opt.textContent = a.AthleteName + (a.AthleteEmail ? ` (${a.AthleteEmail})` : '');
                            sel.appendChild(opt);
                        });
                    }
                });
        }

        let currentEntryParams = [];

        // Load Project Form
        function loadProjectForm() {
            const projectId = document.getElementById('entry-project-select').value;
            const container = document.getElementById('dynamic-form-container');
            const label = document.getElementById('current-project-label');
            const catSelect = document.getElementById('entry-category-select');

            if (!projectId) {
                container.classList.add('hidden');
                currentEntryParams = [];
                return;
            }

            fetch(`api_dynamic_handler.php?action=get_project_params&projectId=${projectId}`)
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        label.textContent = document.querySelector(`#entry-project-select option[value="${projectId}"]`).textContent;
                        currentEntryParams = data.parameters;
                        if (catSelect) catSelect.value = ''; // Clear filter on new project
                        renderEntryForm();
                        container.classList.remove('hidden');
                    }
                });
        }

        // Render Entry Form based on Category mapping
        function renderEntryForm() {
            const form = document.getElementById('manual-entry-form');
            const catSelect = document.getElementById('entry-category-select');
            const selectedCategory = catSelect ? catSelect.value.toLowerCase() : '';
            
            form.innerHTML = '';
            
            const filteredParams = currentEntryParams.filter(p => {
                if (!selectedCategory) return true;
                const pCat = (p.Category || 'Physical').toLowerCase();
                return pCat === selectedCategory;
            });
            
            if (filteredParams.length === 0) {
                form.innerHTML = '<p class="col-span-full py-4 text-center text-slate-400 font-medium tracking-wide">No metrics map to this context.</p>';
                return;
            }

            filteredParams.forEach(p => {
                const div = document.createElement('div');
                div.innerHTML = `
                <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">${p.ParameterName}</label>
                <input type="number" step="any" data-pname="${p.ParameterName}" class="metric-input w-full px-4 py-2 bg-white border border-slate-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none shadow-sm transition-all duration-200">
                `;
                form.appendChild(div);
            });
        }

        // Save Manual Result
        function saveManualResult() {
            const projectId = document.getElementById('entry-project-select').value;
            const athleteId = document.getElementById('entry-athlete-select').value;
            const fileId = document.getElementById('entry-file-select').value;
            
            if (!projectId || !athleteId) {
                alert('Select Project and Athlete.');
                return;
            }

            const metrics = {};
            document.querySelectorAll('.metric-input').forEach(input => {
                metrics[input.dataset.pname] = input.value;
            });

            const fd = new FormData();
            fd.append('action', 'save_manual_result');
            fd.append('projectId', projectId);
            fd.append('athleteId', athleteId);
            if (fileId) fd.append('fileId', fileId);
            
            for (const [key, val] of Object.entries(metrics)) {
                fd.append(`metrics[${key}]`, val);
            }

            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        alert('Data saved successfully!');
                        document.getElementById('manual-entry-form').reset();
                    } else {
                        alert(data.message);
                    }
                });
        }

        function onTesterProjectChange() {
            const projectId = (document.getElementById('tester-project-select') || {}).value || '';
            const testeeSel = document.getElementById('tester-testee-select');
            const form = document.getElementById('tester-entry-form');
            const exportBtn = document.getElementById('tester-export-btn');
            const searchInput = document.getElementById('tester-testee-id-search');
            testerFields = [];
            testerResultsCache = [];
            testerTesteesCache = [];
            testerSelectedTestee = null;
            if (exportBtn) exportBtn.disabled = true;
            if (searchInput) searchInput.value = '';
            if (testeeSel) testeeSel.innerHTML = '<option value="">-- Choose Testee --</option>';
            if (form) form.innerHTML = '';
            renderTesterDemographics(null);
            if (!projectId) {
                renderTesterResults([], []);
                return;
            }

            fetch(`api_dynamic_handler.php?action=get_project_testees&projectId=${encodeURIComponent(projectId)}`)
                .then(r => r.json())
                .then(data => {
                    if (!testeeSel) return;
                    if (data.ok && Array.isArray(data.rows)) {
                        testerTesteesCache = data.rows;
                        data.rows.forEach(t => {
                            const op = document.createElement('option');
                            op.value = t.id;
                            op.textContent = (t.unique_testee_id || '—') + ' · ' + (t.full_name || '');
                            testeeSel.appendChild(op);
                        });
                    }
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
            const sel = document.getElementById('tester-testee-select');
            const regId = Number((sel || {}).value || 0);
            if (!regId) {
                testerSelectedTestee = null;
                renderTesterDemographics(null);
                return;
            }
            const row = testerTesteesCache.find(t => Number(t.id) === regId) || null;
            testerSelectedTestee = row;
            renderTesterDemographics(row);
        }

        function searchTesterByUniqueId() {
            const input = document.getElementById('tester-testee-id-search');
            const sel = document.getElementById('tester-testee-select');
            const raw = String((input || {}).value || '').trim().toLowerCase();
            if (!raw) {
                alert('Enter Testee ID to search.');
                return;
            }
            const found = testerTesteesCache.find(t => String(t.unique_testee_id || '').toLowerCase() === raw);
            if (!found || !sel) {
                alert('No testee found for this ID in selected project.');
                return;
            }
            sel.value = String(found.id);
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
            const esc = (v) => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            const demo = testeeRow.project_demographics && typeof testeeRow.project_demographics === 'object'
                ? testeeRow.project_demographics
                : {};
            const core = [
                { label: 'Unique ID', key: 'Unique ID', value: testeeRow.unique_testee_id || '', readonly: true, cls: 'tester-demographic-core' },
                { label: 'Name', key: 'Name', value: testeeRow.full_name || '', readonly: false, cls: 'tester-demographic-core editable' },
                { label: 'Phone', key: 'Phone', value: testeeRow.phone || '', readonly: false, cls: 'tester-demographic-core editable' },
                { label: 'Email', key: 'Email', value: testeeRow.email || '', readonly: false, cls: 'tester-demographic-core editable' }
            ];
            core.forEach(f => {
                const d = document.createElement('div');
                d.className = 'bg-white border border-emerald-100 rounded-lg p-3';
                d.innerHTML = `
                    <p class="text-[10px] uppercase tracking-wider font-bold text-emerald-700">${esc(f.label)}</p>
                    <input type="text" class="tester-demographic-input ${f.cls}" data-key="${esc(f.key)}" value="${esc(f.value)}" ${f.readonly ? 'readonly' : ''} ${f.readonly ? 'style="background:#f8fafc;"' : ''}>
                `;
                body.appendChild(d);
            });
            Object.keys(demo).forEach(k => {
                const val = demo[k] == null ? '' : String(demo[k]);
                const d = document.createElement('div');
                d.className = 'bg-white border border-emerald-100 rounded-lg p-3';
                d.innerHTML = `
                    <p class="text-[10px] uppercase tracking-wider font-bold text-emerald-700">${esc(k)}</p>
                    <input type="text" class="tester-demographic-input" data-key="${esc(k)}" value="${esc(val)}">
                `;
                body.appendChild(d);
            });
            panel.classList.remove('hidden');
        }

        function renderTesterFormFields() {
            const form = document.getElementById('tester-entry-form');
            if (!form) return;
            form.innerHTML = '';
            if (!testerFields.length) {
                form.innerHTML = '<p class="text-slate-400 text-sm col-span-full">No testing parameters configured. Mark project fields as non-demographic in Form Designer.</p>';
                return;
            }
            testerFields.forEach(f => {
                const wrap = document.createElement('div');
                const t = String(f.field_type || 'text').toLowerCase();
                const typ = ['number', 'date', 'email', 'tel', 'text'].includes(t) ? t : 'text';
                wrap.innerHTML = `
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">${f.field_label}${Number(f.is_mandatory) ? ' *' : ''}</label>
                    <input type="${typ}" data-field-id="${f.id}" data-field-label="${(f.field_label || '').replace(/"/g, '&quot;')}" class="tester-metric-input w-full px-4 py-2 bg-white border border-slate-200 rounded-lg focus:ring-2 focus:ring-emerald-500 outline-none" ${Number(f.is_mandatory) ? 'required' : ''}>
                `;
                form.appendChild(wrap);
            });
        }

        function saveTesterDataEntry() {
            const projectId = (document.getElementById('tester-project-select') || {}).value || '';
            const registrationId = (document.getElementById('tester-testee-select') || {}).value || '';
            if (!projectId || !registrationId) {
                alert('Select project and testee.');
                return;
            }

            const metrics = {};
            let missing = '';
            document.querySelectorAll('.tester-metric-input').forEach(inp => {
                const label = inp.getAttribute('data-field-label') || '';
                const val = (inp.value || '').trim();
                const req = inp.hasAttribute('required');
                if (req && val === '' && !missing) missing = label || 'Required field';
                metrics[label || ('field_' + (inp.getAttribute('data-field-id') || ''))] = val;
            });
            if (missing) {
                alert('Please fill mandatory field: ' + missing);
                return;
            }

            const demographics = {};
            let fullName = '';
            let phone = '';
            let email = '';
            document.querySelectorAll('.tester-demographic-input').forEach(inp => {
                const key = String(inp.getAttribute('data-key') || '').trim();
                const val = String(inp.value || '').trim();
                if (!key || key === 'Unique ID') return;
                if (key === 'Name') fullName = val;
                if (key === 'Phone') phone = val;
                if (key === 'Email') email = val;
                demographics[key] = val;
            });

            const fdDemo = new FormData();
            fdDemo.append('action', 'update_project_testee_demographics');
            fdDemo.append('projectId', String(projectId));
            fdDemo.append('registrationId', String(registrationId));
            fdDemo.append('full_name', fullName);
            fdDemo.append('phone', phone);
            fdDemo.append('email', email);
            fdDemo.append('demographics_json', JSON.stringify(demographics));

            const fdMetrics = new FormData();
            fdMetrics.append('action', 'save_project_testee_result');
            fdMetrics.append('projectId', String(projectId));
            fdMetrics.append('registrationId', String(registrationId));
            fdMetrics.append('metrics_json', JSON.stringify(metrics));

            fetch('api_dynamic_handler.php', { method: 'POST', body: fdDemo })
                .then(r => r.json())
                .then(demoRes => {
                    if (!demoRes.ok) throw new Error(demoRes.message || 'Failed to save demographics.');
                    return fetch('api_dynamic_handler.php', { method: 'POST', body: fdMetrics });
                })
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) throw new Error(data.message || 'Failed to save metrics.');
                    alert('Complete form saved successfully.');
                    document.querySelectorAll('.tester-metric-input').forEach(i => i.value = '');
                    const regIdNum = Number(registrationId);
                    const row = testerTesteesCache.find(t => Number(t.id) === regIdNum);
                    if (row) {
                        row.full_name = fullName || row.full_name;
                        row.phone = phone || row.phone;
                        row.email = email || row.email;
                        row.project_demographics = demographics;
                        testerSelectedTestee = row;
                        renderTesterDemographics(row);
                        const dd = document.getElementById('tester-testee-select');
                        if (dd) {
                            const opt = Array.from(dd.options).find(o => Number(o.value) === regIdNum);
                            if (opt) opt.textContent = (row.unique_testee_id || '—') + ' · ' + (row.full_name || '');
                        }
                    }
                    loadTesterResultsForProject(projectId);
                })
                .catch((e) => alert(e && e.message ? e.message : 'Could not save complete form.'));
        }

        function loadTesterResultsForProject(projectId) {
            fetch(`api_dynamic_handler.php?action=get_project_testee_results&projectId=${encodeURIComponent(projectId)}`)
                .then(r => r.json())
                .then(data => {
                    testerResultsCache = (data.ok && Array.isArray(data.rows)) ? data.rows : [];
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
            const headers = ['Unique ID', 'Name', 'Phone', 'Email', 'Entered At'].concat((fields || []).map(f => f.field_label || 'Metric'));
            thead.innerHTML = '<tr>' + headers.map(h => `<th class="p-3">${h}</th>`).join('') + '</tr>';
            if (!rows || !rows.length) {
                tbody.innerHTML = `<tr><td class="p-4 text-slate-400" colspan="${headers.length}">No tester entries yet.</td></tr>`;
                return;
            }
            tbody.innerHTML = '';
            rows.forEach(r => {
                const tr = document.createElement('tr');
                const cols = [r.testee_unique_id || '—', r.full_name || '—', r.phone || '—', r.email || '—', r.created_at || '—'];
                (fields || []).forEach(f => {
                    const k = f.field_label || '';
                    const v = (r.metrics && Object.prototype.hasOwnProperty.call(r.metrics, k)) ? r.metrics[k] : '—';
                    cols.push(v === '' ? '—' : v);
                });
                tr.innerHTML = cols.map(v => `<td class="p-3 text-slate-600">${String(v)}</td>`).join('');
                tbody.appendChild(tr);
            });
        }

        function exportTesterDataEntry() {
            if (!testerResultsCache.length) {
                alert('No rows to export.');
                return;
            }
            const projectSel = document.getElementById('tester-project-select');
            const projectName = (projectSel && projectSel.options[projectSel.selectedIndex]) ? projectSel.options[projectSel.selectedIndex].textContent : 'project';
            const labels = (testerFields || []).map(f => f.field_label || 'Metric');
            const header = ['Unique ID', 'Name', 'Phone', 'Email', 'Entered At'].concat(labels);
            const esc = (v) => `"${String(v == null ? '' : v).replace(/"/g, '""')}"`;
            const lines = [header.map(esc).join(',')];
            testerResultsCache.forEach(r => {
                const row = [r.testee_unique_id || '', r.full_name || '', r.phone || '', r.email || '', r.created_at || ''];
                labels.forEach(lb => row.push((r.metrics && r.metrics[lb] != null) ? r.metrics[lb] : ''));
                lines.push(row.map(esc).join(','));
            });
            const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            const safeProject = String(projectName || 'project').toLowerCase().replace(/[^a-z0-9]+/g, '_');
            a.download = `tester_results_${safeProject}_${new Date().toISOString().slice(0, 10)}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }

        // Load Entry Files
        function loadEntryFiles() {
            const projectId = document.getElementById('entry-project-select').value;
            const sel = document.getElementById('entry-file-select');
            sel.innerHTML = '<option value="">-- Manual Entry (No File) --</option>';
            if (!projectId) return;

            fetch(`api_dynamic_handler.php?action=get_project_files&projectId=${projectId}`)
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        data.files.forEach(f => {
                            const opt = document.createElement('option');
                            opt.value = f.FileID;
                            opt.textContent = f.FileName;
                            sel.appendChild(opt);
                        });
                    }
                });
        }

        function loadImporterExistingFiles() {
            const projectId = (document.getElementById('importer-project-select') || {}).value || '';
            const container = document.getElementById('importer-existing-files-container');
            const list = document.getElementById('importer-existing-files-list');
            if (!container || !list) return;

            if (!projectId) {
                container.classList.add('hidden');
                list.innerHTML = '';
                return;
            }

            fetch(`api_dynamic_handler.php?action=get_project_files&projectId=${projectId}`)
                .then(r => r.json())
                .then(data => {
                    if (data.ok && data.files && data.files.length > 0) {
                        container.classList.remove('hidden');
                        list.innerHTML = '';
                        data.files.forEach(f => {
                            const li = document.createElement('li');
                            li.className = "flex justify-between items-center py-1 border-b border-slate-100 last:border-0";
                            const catBadge = f.Category ? `<span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 text-slate-500 uppercase">${f.Category}</span>` : '';
                            li.innerHTML = `
                                <span class="truncate pr-2 font-medium" title="${f.FileName}">${f.FileName}</span>
                                <div class="flex items-center gap-2 shrink-0">
                                    ${catBadge}
                                    <span class="text-slate-400 text-[9px]">${f.UploadedAt ? f.UploadedAt.split(' ')[0] : ''}</span>
                                </div>
                            `;
                            list.appendChild(li);
                        });
                    } else {
                        container.classList.add('hidden');
                        list.innerHTML = '';
                    }
                })
                .catch(() => {
                    container.classList.add('hidden');
                });
        }

        // Load Explorer Files
        function loadExplorerFiles() {
            const projectId = document.getElementById('explorer-project-select').value;
            const catSelect = document.getElementById('explorer-category-select');
            const category = catSelect ? catSelect.value : '';
            const sel = document.getElementById('explorer-file-select');
            
            // Keep current selection if possible
            const currentVal = sel.value;

            sel.innerHTML = '<option value="">-- Select File to View Data --</option><option value="all">All Files</option>';
            document.getElementById('explorer-table-container').classList.add('hidden');
            document.getElementById('explorer-empty').classList.add('hidden');
            
            if (!projectId) {
                sel.disabled = true;
                sel.innerHTML = '<option value="">-- Choose Project First --</option>';
                return;
            }
            sel.disabled = false;
            fetch(`api_dynamic_handler.php?action=get_project_files&projectId=${projectId}&category=${encodeURIComponent(category)}`)
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        data.files.forEach(f => {
                            const opt = document.createElement('option');
                            opt.value = f.FileID;
                            opt.textContent = f.FileName;
                            sel.appendChild(opt);
                        });
                        if (currentVal && Array.from(sel.options).some(o => o.value === currentVal)) {
                            sel.value = currentVal;
                        }
                    }
                });
        }

        // Clear Explorer Table
        function clearExplorer() {
            document.getElementById('explorer-project-select').value = '';
            const catSelect = document.getElementById('explorer-category-select');
            if (catSelect) catSelect.value = '';
            document.getElementById('explorer-file-select').innerHTML = '<option value="">-- Choose Project First --</option>';
            document.getElementById('explorer-file-select').disabled = true;
            document.getElementById('explorer-search').value = '';
            document.getElementById('explorer-table-container').classList.add('hidden');
            document.getElementById('explorer-empty').classList.add('hidden');
            loadExplorerKPIs(); // Reload global stats
        }

        // Load Explorer KPIs
        function loadExplorerKPIs() {
            const projectId = document.getElementById('explorer-project-select').value;
            const categorySelect = document.getElementById('explorer-category-select');
            const categoryId = categorySelect ? categorySelect.value : '';
            const fileSelect = document.getElementById('explorer-file-select');
            const fileId = fileSelect ? fileSelect.value : '';
            
            let url = `api_dynamic_handler.php?action=get_explorer_kpis`;
            if (projectId) url += `&projectId=${projectId}`;
            if (categoryId) url += `&categoryId=${categoryId}`;
            if (fileId && fileId !== 'all') url += `&fileId=${fileId}`;
            
            fetch(url)
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        document.getElementById('kpi-athletes').textContent = data.athletes || 0;
                        document.getElementById('kpi-files').textContent = data.files || 0;
                        document.getElementById('kpi-rows').textContent = data.rows || 0;
                    }
                })
                .catch(err => console.error('Error loading KPIs:', err));
        }

        // Load Project Data for Explorer
        function loadProjectData() {
            const projectId = document.getElementById('explorer-project-select').value;
            const fileId = document.getElementById('explorer-file-select').value;
            const categorySelect = document.getElementById('explorer-category-select');
            const categoryId = categorySelect ? categorySelect.value : '';
            const container = document.getElementById('explorer-table-container');
            const empty = document.getElementById('explorer-empty');
            const thead = document.getElementById('explorer-thead');
            const tbody = document.getElementById('explorer-tbody');

            if (!projectId || fileId === "") {
                container.classList.add('hidden');
                empty.classList.add('hidden');
                return;
            }

            // Reset cache while loading
            window.currentProjectResults = null;
            window.currentProjectParams = null;

            // 1. Get Parameters first to build headers
            let paramsUrl = `api_dynamic_handler.php?action=get_project_params&projectId=${projectId}`;
            if (categoryId) paramsUrl += `&category=${encodeURIComponent(categoryId)}`;
            fetch(paramsUrl)
                .then(r => r.json())
                .then(paramData => {
                    if (!paramData.ok) {
                        console.error('Failed to load params:', paramData.message);
                        return;
                    }
                    const params = paramData.parameters;
                    window.currentProjectParams = params;

                    // 2. Get Results
                    fetch(`api_dynamic_handler.php?action=get_project_results&projectId=${projectId}&fileId=${fileId}`)
                        .then(r => r.json())
                        .then(data => {
                            if (data.ok && data.results && data.results.length > 0) {
                                window.currentProjectResults = data.results;
                                renderExplorerTable(data.results, params);
                                container.classList.remove('hidden');
                                empty.classList.add('hidden');
                            } else {
                                window.currentProjectResults = [];
                                container.classList.add('hidden');
                                empty.classList.remove('hidden');
                            }
                        })
                        .catch(err => {
                            console.error('Error loading results:', err);
                            window.currentProjectResults = [];
                        });
                })
                .catch(err => console.error('Error loading params:', err));
        }

        // Show whole numbers without trailing .0 (legacy rows may still have float in JSON)
        function formatIntegerishDisplay(val) {
            if (val === null || val === undefined || val === '') return val;
            if (typeof val === 'number' && Number.isFinite(val) && Math.round(val) === val) {
                return String(Math.round(val));
            }
            return val;
        }

        // Distinct system ID per result row (matches server KPI: system_athlete_ref)
        function explorerRowSystemKey(r) {
            const ref = r.system_athlete_ref;
            if (ref !== null && ref !== undefined && String(ref).trim() !== '') return String(ref).trim();
            if (r.ResultID != null && r.ResultID !== undefined) return 'legacy_row_' + r.ResultID;
            return '';
        }

        // Render table rows
        function renderExplorerTable(results, params) {
            const thead = document.getElementById('explorer-thead');
            const tbody = document.getElementById('explorer-tbody');

            const uniqueAthletes = new Set(
                results.map(explorerRowSystemKey).filter(k => k !== '')
            ).size;
            const kpiAthletes = document.getElementById('kpi-athletes');
            if (kpiAthletes) kpiAthletes.innerText = uniqueAthletes;

            // Show only parameters that have at least one value in current result set.
            // This prevents unrelated category/file columns from rendering as all dashes.
            const activeParams = (Array.isArray(params) ? params : []).filter(p => {
                const paramName = (p.ParameterName || '').trim();
                if (!paramName) return false;
                const cleanParam = paramName.toLowerCase().replace(/[^a-z0-9]/g, '');
                return results.some(res => {
                    if (!res || !res.Metrics || typeof res.Metrics !== 'object') return false;
                    if (res.Metrics[paramName] !== undefined && String(res.Metrics[paramName]).trim() !== '') {
                        return true;
                    }
                    return Object.keys(res.Metrics).some(k => {
                        const cleanKey = String(k).trim().toLowerCase().replace(/[^a-z0-9]/g, '');
                        if (cleanKey !== cleanParam) return false;
                        const v = res.Metrics[k];
                        return v !== undefined && v !== null && String(v).trim() !== '';
                    });
                });
            });

            // Build Header
            let headHtml = '<tr>';
            
            headHtml += `<th class="p-4">Athlete ID</th>`;
            headHtml += `<th class="p-4">Athlete Name</th>`;
            headHtml += `<th class="p-4">System ID</th>`;
            activeParams.forEach(p => { headHtml += `<th class="p-4">${p.ParameterName}</th>`; });
            headHtml += '</tr>';
            thead.innerHTML = headHtml;

            // Build Body
            let bodyHtml = '';
            results.forEach(res => {
                // Pre-clean metrics keys for faster lookup
                const cleanMetricsMap = {};
                if (res.Metrics) {
                    Object.keys(res.Metrics).forEach(k => {
                        const ck = k.trim().toLowerCase().replace(/[^a-z0-9]/g, '');
                        cleanMetricsMap[ck] = k;
                    });
                }

                bodyHtml += `<tr class="hover:bg-slate-50 transition-colors">`;

                const rawAthleteId = cleanMetricsMap['athleteid'] ? res.Metrics[cleanMetricsMap['athleteid']] : '';
                const rawAthleteName = cleanMetricsMap['athletename'] ? res.Metrics[cleanMetricsMap['athletename']] : '';
                let athleteIdDisplay = (rawAthleteId !== undefined && rawAthleteId !== null && String(rawAthleteId).trim() !== '')
                    ? formatIntegerishDisplay(rawAthleteId)
                    : (res.AthleteID != null && res.AthleteID !== '' ? formatIntegerishDisplay(res.AthleteID) : '—');
                const athleteNameDisplay = (rawAthleteName !== undefined && rawAthleteName !== null && String(rawAthleteName).trim() !== '')
                    ? rawAthleteName
                    : (res.AthleteName || '—');

                bodyHtml += `<td class="p-4 font-semibold text-slate-700">${athleteIdDisplay}</td>`;
                bodyHtml += `<td class="p-4 font-semibold text-slate-700">${athleteNameDisplay}</td>`;
                const sysId = (res.system_athlete_ref && String(res.system_athlete_ref).trim() !== '')
                    ? res.system_athlete_ref
                    : (res.Metrics && res.Metrics.system_id != null && String(res.Metrics.system_id).trim() !== '')
                        ? res.Metrics.system_id
                        : (explorerRowSystemKey(res) || '—');
                bodyHtml += `<td class="p-4 font-mono text-xs text-slate-600" title="System-generated row ID">${sysId}</td>`;
                
                activeParams.forEach(p => {
                    const paramKeyClean = p.ParameterName.trim().toLowerCase().replace(/[^a-z0-9]/g, '');
                    let metricsKey = null;
                    
                    if (res.Metrics && res.Metrics[p.ParameterName] !== undefined) {
                        metricsKey = p.ParameterName;
                    } else if (cleanMetricsMap[paramKeyClean]) {
                        metricsKey = cleanMetricsMap[paramKeyClean];
                    }
                    
                    const val = (metricsKey && res.Metrics[metricsKey] !== undefined && res.Metrics[metricsKey] !== '') ? res.Metrics[metricsKey] : '—';
                    bodyHtml += `<td class="p-4 font-medium text-slate-600">${val}</td>`;
                });

                bodyHtml += `</tr>`;
            });
            tbody.innerHTML = bodyHtml;
        }

        // Filter Table by Search
        function filterExplorerTable() {
            const query = document.getElementById('explorer-search').value.toLowerCase().trim();
            if (!window.currentProjectResults) return;

            const filtered = window.currentProjectResults.filter(r => {
                const nameStr = (r.AthleteName || '').toLowerCase();
                const rawMetricAthId = (r.Metrics && r.Metrics.athleteid !== undefined && r.Metrics.athleteid !== null)
                    ? String(r.Metrics.athleteid).toLowerCase()
                    : '';
                const athId = rawMetricAthId || String(r.AthleteID || '').toLowerCase();

                // Strict search: only Athlete Name and Athlete ID.
                return nameStr.includes(query) || athId.includes(query);
            });
            
            const uniqueAthletes = new Set(
                filtered.map(explorerRowSystemKey).filter(k => k !== '')
            ).size;
            const kpiAthletes = document.getElementById('kpi-athletes');
            if (kpiAthletes) kpiAthletes.innerText = uniqueAthletes;

            renderExplorerTable(filtered, window.currentProjectParams);

            const container = document.getElementById('explorer-table-container');
            const empty = document.getElementById('explorer-empty');
            if (filtered.length > 0) {
                container.classList.remove('hidden');
                empty.classList.add('hidden');
            } else {
                container.classList.add('hidden');
                empty.classList.remove('hidden');
            }
        }

        // Load Projects for Manage
        function loadManageProjects() {
            fetch('api_dynamic_handler.php?action=get_projects')
                .then(r => r.json())
                .then(data => {
                    const sel = document.getElementById('manage-project-select');
                    sel.innerHTML = '<option value="">-- Choose a Project --</option>';
                    if (data.ok) {
                        data.projects.forEach(p => {
                            const opt = document.createElement('option');
                            opt.value = p.ProjectID;
                            opt.textContent = p.ProjectName;
                            sel.appendChild(opt);
                        });
                    }
                });
            loadManageCategoryManager();
            loadManageProjectRegistry();
        }

        function toggleManageNewCategoryInput() {
            const select = document.getElementById('manage-category-move-select');
            const wrap = document.getElementById('manage-category-new-wrap');
            const input = document.getElementById('manage-category-new-input');
            if (!select || !wrap || !input) return;
            const isNew = select.value === '__new__';
            wrap.classList.toggle('hidden', !isNew);
            if (!isNew) input.value = '';
        }

        function renderManageCategoryUsage(category) {
            const summary = document.getElementById('manage-category-usage-summary');
            const pills = document.getElementById('manage-category-usage-pills');
            const deleteParams = document.getElementById('manage-category-delete-params');
            if (!summary || !pills) return;

            if (!category) {
                summary.textContent = 'Select a category to inspect usage.';
                pills.innerHTML = '';
                return;
            }

            const info = manageCategoryUsage.find(item => item.category === category);
            if (!info) {
                summary.textContent = 'No usage data found for this category.';
                pills.innerHTML = '';
                return;
            }

            const wantsDeleteParams = !!(deleteParams && deleteParams.checked);
            summary.textContent = info.total_count > 0
                ? `${info.total_count} linked records found. ${wantsDeleteParams ? 'Parameters can be deleted directly, but any linked projects/files still need a move target.' : 'Move them to another category before deletion.'}`
                : 'This category is already empty and can be removed from active use.';

            pills.innerHTML = `
                <span class="px-3 py-1 rounded-full bg-white border border-slate-200">Projects: ${Number(info.project_count || 0)}</span>
                <span class="px-3 py-1 rounded-full bg-white border border-slate-200">Files: ${Number(info.file_count || 0)}</span>
                <span class="px-3 py-1 rounded-full bg-white border border-slate-200">Parameters: ${Number(info.parameter_count || 0)}</span>
            `;
        }

        function refreshManageCategoryUsage() {
            const select = document.getElementById('manage-category-delete-select');
            renderManageCategoryUsage(select ? select.value : '');
        }

        function loadManageCategoryManager() {
            fetch('api_dynamic_handler.php?action=get_manage_category_usage')
                .then(r => r.json())
                .then(data => {
                    const deleteSelect = document.getElementById('manage-category-delete-select');
                    const moveSelect = document.getElementById('manage-category-move-select');
                    if (!deleteSelect || !moveSelect) return;

                    const selectedDelete = deleteSelect.value || '';
                    const selectedMove = moveSelect.value || '';
                    manageCategoryUsage = (data.ok && Array.isArray(data.categories)) ? data.categories : [];
                    const categoryNames = manageCategoryUsage.map(item => item.category).filter(Boolean);

                    deleteSelect.innerHTML = '<option value="">-- Choose Category --</option>';
                    categoryNames.forEach(cat => {
                        const opt = document.createElement('option');
                        opt.value = cat;
                        opt.textContent = cat;
                        deleteSelect.appendChild(opt);
                    });

                    moveSelect.innerHTML = '<option value="">-- Only needed if category is in use --</option>';
                    categoryNames.forEach(cat => {
                        const opt = document.createElement('option');
                        opt.value = cat;
                        opt.textContent = cat;
                        moveSelect.appendChild(opt);
                    });
                    const addOpt = document.createElement('option');
                    addOpt.value = '__new__';
                    addOpt.textContent = '+ Create New Category';
                    moveSelect.appendChild(addOpt);

                    if (Array.from(deleteSelect.options).some(o => o.value === selectedDelete)) {
                        deleteSelect.value = selectedDelete;
                    }
                    if (Array.from(moveSelect.options).some(o => o.value === selectedMove)) {
                        moveSelect.value = selectedMove;
                    } else {
                        moveSelect.value = '';
                    }

                    toggleManageNewCategoryInput();
                    refreshManageCategoryUsage();
                })
                .catch(() => {
                    manageCategoryUsage = [];
                    renderManageCategoryUsage('');
                });
        }

        function copyProjectLink(slug) {
            const link = `https://ilitmysport.com/register.php?project=${encodeURIComponent(slug || '')}`;
            navigator.clipboard.writeText(link).then(() => alert('Registration link copied.'));
        }

        function loadManageProjectRegistry() {
            fetch('api_dynamic_handler.php?action=get_manage_projects_registry')
                .then(r => r.json())
                .then(data => {
                    const tbody = document.getElementById('manage-public-projects-body');
                    const projectSelect = document.getElementById('it-testee-project-select');
                    const selectAll = document.getElementById('manage-projects-select-all');
                    if (!tbody) return;
                    if (!data.ok || !Array.isArray(data.projects) || data.projects.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="6" class="p-8 text-center text-slate-400 font-bold">No projects found.</td></tr>';
                        if (projectSelect) projectSelect.innerHTML = '<option value="">-- Select Project --</option>';
                        if (selectAll) selectAll.checked = false;
                        updateManagedDeleteSelectedState();
                        return;
                    }
                    tbody.innerHTML = '';
                    if (projectSelect) projectSelect.innerHTML = '<option value="">-- Select Project --</option>';
                    data.projects.forEach(p => {
                        const tr = document.createElement('tr');
                        const slug = p.slug || '';
                        const status = p.status || 'Draft';
                        const category = p.Category || 'General';
                        const link = slug ? `https://ilitmysport.com/register.php?project=${encodeURIComponent(slug)}` : '—';
                        tr.innerHTML = `
                            <td class="p-3"><input type="checkbox" class="manage-project-row-check" value="${Number(p.ProjectID || 0)}" onchange="updateManagedDeleteSelectedState()"></td>
                            <td class="p-3 font-semibold text-slate-700">${p.ProjectName || ''}</td>
                            <td class="p-3 text-slate-500 font-medium">${category}</td>
                            <td class="p-3">
                                <span class="px-2 py-1 rounded-md text-[10px] font-black uppercase tracking-widest ${status === 'Published' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'}">${status}</span>
                            </td>
                            <td class="p-3">${Number(p.testee_count || 0)}</td>
                            <td class="p-3">${slug ? `<button type="button" onclick="copyProjectLink('${slug.replace(/'/g, "\\'")}')" class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[10px] font-black uppercase tracking-widest transition-all">Copy Link</button>` : '<span class="text-slate-400 text-xs">Publish required</span>'}</td>
                            <td class="p-3">
                                <button type="button" onclick="openProjectModal(${p.ProjectID}, '${(p.ProjectName || '').replace(/'/g, "\\'")}', '${category.replace(/'/g, "\\'")}')" class="p-2 hover:bg-slate-100 rounded-lg transition-colors text-blue-600" title="Manage Project">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                </button>
                            </td>
                        `;
                        tbody.appendChild(tr);
                        if (projectSelect) {
                            const op = document.createElement('option');
                            op.value = String(p.ProjectID || '');
                            op.textContent = (p.ProjectName || 'Project') + ' (' + status + ')';
                            projectSelect.appendChild(op);
                        }
                    });
                    if (selectAll) selectAll.checked = false;
                    updateManagedDeleteSelectedState();
                })
                .catch(() => {
                    const tbody = document.getElementById('manage-public-projects-body');
                    if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="p-4 text-red-500">Failed to load projects.</td></tr>';
                    const selectAll = document.getElementById('manage-projects-select-all');
                    if (selectAll) selectAll.checked = false;
                    updateManagedDeleteSelectedState();
                });
        }

        function getCheckedManagedProjectIds() {
            return Array.from(document.querySelectorAll('.manage-project-row-check:checked'))
                .map(c => Number(c.value))
                .filter(v => Number.isFinite(v) && v > 0);
        }

        function updateManagedDeleteSelectedState() {
            const checked = getCheckedManagedProjectIds();
            const btnDelete = document.getElementById('btn-delete-selected-projects');
            const btnPush = document.getElementById('btn-reorganize-projects');
            const selectAll = document.getElementById('manage-projects-select-all');
            const allChecks = Array.from(document.querySelectorAll('.manage-project-row-check'));
            if (btnDelete) btnDelete.disabled = checked.length === 0;
            if (btnPush) btnPush.disabled = checked.length === 0;
            if (selectAll) {
                selectAll.checked = allChecks.length > 0 && allChecks.every(c => c.checked);
            }
        }

        function toggleManageProjectsSelectAll(checked) {
            document.querySelectorAll('.manage-project-row-check').forEach(c => {
                c.checked = !!checked;
            });
            updateManagedDeleteSelectedState();
        }

        function deleteSelectedManagedProjects() {
            const ids = getCheckedManagedProjectIds();
            if (!ids.length) {
                alert('Select at least one project.');
                return;
            }
            if (!confirm(`Delete ${ids.length} selected project(s)? This cannot be undone.`)) return;
            const fd = new FormData();
            fd.append('action', 'delete_projects_bulk');
            ids.forEach(id => fd.append('projectIds[]', String(id)));
            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(async (r) => {
                    const text = await r.text();
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        throw new Error(text || 'Invalid server response');
                    }
                })
                .then(data => {
                    if (!data.ok) {
                        alert(data.message || 'Delete failed.');
                        return;
                    }
                    alert(data.message || 'Selected projects deleted.');
                    loadManageProjects();
                })
                .catch((err) => alert('Delete request failed: ' + (err && err.message ? err.message : 'Unknown error')));
        }

        function deleteManageCategory() {
            const deleteSelect = document.getElementById('manage-category-delete-select');
            const moveSelect = document.getElementById('manage-category-move-select');
            const newInput = document.getElementById('manage-category-new-input');
            const deleteParams = document.getElementById('manage-category-delete-params');
            const btn = document.getElementById('btn-delete-category');
            if (!deleteSelect || !moveSelect || !btn) return;

            const category = deleteSelect.value;
            const moveValue = moveSelect.value;
            const newCategory = (newInput ? newInput.value.trim() : '');
            const targetCategory = moveValue === '__new__' ? newCategory : moveValue;
            const shouldDeleteParams = !!(deleteParams && deleteParams.checked);
            const usage = manageCategoryUsage.find(item => item.category === category);
            const totalCount = Number((usage && usage.total_count) || 0);
            const projectCount = Number((usage && usage.project_count) || 0);
            const fileCount = Number((usage && usage.file_count) || 0);
            const parameterCount = Number((usage && usage.parameter_count) || 0);

            if (!category) {
                alert('Choose a category to delete.');
                return;
            }
            if (moveValue === '__new__' && !newCategory) {
                alert('Please type the new category name.');
                return;
            }
            if ((projectCount > 0 || fileCount > 0) && !targetCategory) {
                alert(fileCount > 0
                    ? 'This category still has files linked to it. Choose another category to move them first.'
                    : 'This category is still linked to projects. Choose another category to move them first.');
                return;
            }
            if (parameterCount > 0 && !targetCategory && !shouldDeleteParams) {
                alert('This category still has parameters. Either move them to another category or tick the delete-parameters option.');
                return;
            }

            let confirmMessage = `Delete category [${category}] from active use?`;
            if (totalCount > 0) {
                const parts = [];
                if (projectCount > 0) parts.push(`${projectCount} project link(s) will move`);
                if (fileCount > 0) parts.push(`${fileCount} file link(s) will move`);
                if (parameterCount > 0) {
                    parts.push(shouldDeleteParams ? `${parameterCount} parameter(s) will be deleted` : `${parameterCount} parameter(s) will move`);
                }
                confirmMessage = `${parts.join(', ')}. Continue?`;
            }
            if (!confirm(confirmMessage)) return;

            btn.disabled = true;
            btn.textContent = 'Deleting...';

            const fd = new FormData();
            fd.append('action', 'delete_project_category');
            fd.append('category', category);
            if (targetCategory) {
                fd.append('move_to_category', targetCategory);
            }
            fd.append('delete_parameters', shouldDeleteParams ? '1' : '0');

            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    btn.disabled = false;
                    btn.textContent = 'Delete Category';
                    if (!data.ok) {
                        alert(data.message || 'Category delete failed.');
                        if (data.requires_move) {
                            refreshManageCategoryUsage();
                        }
                        return;
                    }
                    alert(data.message || 'Category deleted successfully.');
                    if (newInput) newInput.value = '';
                    if (moveSelect) moveSelect.value = '';
                    if (deleteParams) deleteParams.checked = false;
                    loadCategories();
                    loadManageProjects();
                })
                .catch(() => {
                    btn.disabled = false;
                    btn.textContent = 'Delete Category';
                    alert('Category delete request failed.');
                });
        }

        // Project Modal Logic (Handles individual and bulk remapping)
        function openProjectModal(id, name, category) {
            document.getElementById('modal-project-id').value = id;
            document.getElementById('modal-project-name').value = name;
            document.getElementById('modal-new-category').value = '';
            document.getElementById('modal-new-category-wrap').classList.add('hidden');
            
            // UI adjustments for Bulk vs Single
            const isBulk = String(id).includes(',');
            const fileForm = document.getElementById('modal-file-form');
            const spacer = document.querySelector('.relative.py-2');
            if (fileForm) fileForm.classList.toggle('hidden', isBulk);
            if (spacer) spacer.classList.toggle('hidden', isBulk);
            
            // Load categories into modal select
            fetch('api_dynamic_handler.php?action=get_project_categories')
                .then(r => r.json())
                .then(data => {
                    const sel = document.getElementById('modal-project-category');
                    sel.innerHTML = '';
                    if (data.ok) {
                        data.categories.forEach(c => {
                            const opt = document.createElement('option');
                            opt.value = c;
                            opt.textContent = c;
                            sel.appendChild(opt);
                        });
                    }
                    const addOpt = document.createElement('option');
                    addOpt.value = '__new__';
                    addOpt.textContent = '+ Create New Category';
                    sel.appendChild(addOpt);
                    
                    sel.value = category || 'General';
                });
            
            document.getElementById('project-manage-modal').classList.remove('hidden');
        }

        function closeProjectModal() {
            document.getElementById('project-manage-modal').classList.add('hidden');
            if (document.getElementById('modal-file-form')) document.getElementById('modal-file-form').reset();
            const status = document.getElementById('modal-upload-status');
            if (status) status.classList.add('hidden');
        }

        function toggleModalNewCategory() {
            const sel = document.getElementById('modal-project-category');
            const wrap = document.getElementById('modal-new-category-wrap');
            if (sel.value === '__new__') {
                wrap.classList.remove('hidden');
            } else {
                wrap.classList.add('hidden');
            }
        }

        function openBulkMoveModal() {
            const checks = document.querySelectorAll('.manage-project-row-check:checked');
            if (checks.length === 0) return;
            const ids = Array.from(checks).map(c => c.value).join(',');
            const firstProj = checks[0].closest('tr').querySelectorAll('td')[1].textContent;
            openProjectModal(ids, (checks.length > 1 ? '' : firstProj.trim()), '');
        }

        function saveProjectDetails() {
            const id = document.getElementById('modal-project-id').value;
            const name = document.getElementById('modal-project-name').value;
            const cat = document.getElementById('modal-project-category').value;
            const newCat = document.getElementById('modal-new-category').value;
            
            if (!name) { alert('Project name required'); return; }
            if (cat === '__new__' && !newCat) { alert('New category name required'); return; }
            
            const btn = document.getElementById('btn-save-project');
            btn.disabled = true;
            btn.textContent = 'Saving...';
            
            const fd = new FormData();
            fd.append('action', 'update_project_details');
            fd.append('project_id', id);
            fd.append('project_name', name);
            fd.append('category', cat);
            fd.append('new_category', newCat);
            
            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    btn.disabled = false;
                    btn.textContent = 'Save Changes';
                    if (data.ok) {
                        alert(data.message);
                        loadManageProjects(); 
                        closeProjectModal();
                    } else {
                        alert(data.message);
                    }
                })
                .catch(() => {
                    btn.disabled = false;
                    btn.textContent = 'Save Changes';
                    alert('Server error.');
                });
        }

        // Modal File Upload
        const modalFileForm = document.getElementById('modal-file-form');
        if (modalFileForm) {
            modalFileForm.onsubmit = function(e) {
                e.preventDefault();
                const btn = document.getElementById('btn-modal-upload');
                const status = document.getElementById('modal-upload-status');
                
                btn.disabled = true;
                btn.textContent = 'Uploading...';
                status.classList.remove('hidden', 'text-red-500', 'text-green-500');
                status.textContent = 'Processing file...';
                
                fetch('api_dynamic_handler.php', {
                    method: 'POST',
                    body: new FormData(this)
                })
                .then(r => r.json())
                .then(data => {
                    btn.disabled = false;
                    btn.textContent = 'Upload & Process';
                    if (data.ok) {
                        status.classList.add('text-green-500');
                        status.textContent = data.message;
                        this.reset();
                        loadManageFiles(); // Update file selects
                        setTimeout(() => closeProjectModal(), 1500);
                    } else {
                        status.classList.add('text-red-500');
                        status.textContent = data.message;
                    }
                })
                .catch(() => {
                    btn.disabled = false;
                    btn.textContent = 'Upload & Process';
                    status.classList.add('text-red-500');
                    status.textContent = 'Network error.';
                });
            };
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
                    if (!rows.length) {
                        body.innerHTML = '<tr><td colspan="5" class="p-4 text-slate-400">No submissions yet.</td></tr>';
                        return;
                    }
                    body.innerHTML = '';
                    rows.forEach(r => {
                        const tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td class="p-3 font-mono text-xs text-slate-700">${r.unique_testee_id || '—'}</td>
                            <td class="p-3 text-slate-700">${r.full_name || '—'}</td>
                            <td class="p-3 text-slate-600">${r.phone || '—'}</td>
                            <td class="p-3 text-slate-600">${r.email || '—'}</td>
                            <td class="p-3 text-slate-500">${r.reg_date || '—'}</td>
                        `;
                        body.appendChild(tr);
                    });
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

        // Load Files for Manage Tab
        function loadManageFiles() {
            const projectId = document.getElementById('manage-project-select').value;
            const sel = document.getElementById('manage-file-select');
            
            document.getElementById('btn-delete-file').disabled = true;
            const editBtn = document.getElementById('btn-edit-template');
            
            if (!projectId) {
                sel.disabled = true;
                sel.innerHTML = '<option value="">-- Choose Project First --</option>';
                if (editBtn) editBtn.disabled = true;
                return;
            }
            
            if (editBtn) editBtn.disabled = false;
            sel.disabled = false;
            sel.innerHTML = '<option value="">-- Select File (Optional) --</option>';
            
            fetch(`api_dynamic_handler.php?action=get_project_files&projectId=${projectId}`)
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        data.files.forEach(f => {
                            const opt = document.createElement('option');
                            opt.value = f.FileID;
                            opt.textContent = f.FileName;
                            sel.appendChild(opt);
                        });
                    }
                });
        }

        function toggleFileDeleteBtn() {
            const fileId = document.getElementById('manage-file-select').value;
            document.getElementById('btn-delete-file').disabled = !fileId;
        }

        function deleteProjectFile() {
            const projectId = document.getElementById('manage-project-select').value;
            const fileSelect = document.getElementById('manage-file-select');
            const fileId = fileSelect.value;
            const fileName = fileSelect.options[fileSelect.selectedIndex].text;

            if (!projectId || !fileId) {
                alert('Please select a project and a file.');
                return;
            }

            if (confirm(`Are you sure you want to delete the data for [${fileName}]? This will not affect other files in the project.`)) {
                const fd = new FormData();
                fd.append('action', 'delete_project_file');
                fd.append('projectId', projectId);
                fd.append('fileId', fileId);

                fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(data => {
                        if (data.ok) {
                            alert(data.message);
                            loadManageFiles();
                            fileSelect.value = '';
                            toggleFileDeleteBtn();
                        } else {
                            alert(data.message);
                        }
                    });
            }
        }

        function editProjectTemplate() {
            const projectId = document.getElementById('manage-project-select').value;
            if (!projectId) return;
            editModeProjectId = projectId;
            switchTab('setup');
        }

        // Clear Project Data
        function clearProjectData() {
            const projectId = document.getElementById('manage-project-select').value;
            if (!projectId) {
                alert('Please select a project first.');
                return;
            }
            if (!confirm('Are you sure you want to clear ALL imported data/results for this project? This cannot be undone.')) return;

            const fd = new FormData();
            fd.append('action', 'delete_project_data');
            fd.append('projectId', projectId);

            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    alert(data.message);
                });
        }

        // Delete Entire Project
        function deleteProject() {
            const projectId = document.getElementById('manage-project-select').value;
            if (!projectId) {
                alert('Please select a project first.');
                return;
            }
            if (!confirm('Are you absolutely sure you want to DELETE this entire project? This will remove all parameters and results linked to it.')) return;

            const fd = new FormData();
            fd.append('action', 'delete_project');
            fd.append('projectId', projectId);

            fetch('api_dynamic_handler.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    alert(data.message);
                    if (data.ok) {
                        loadManageProjects();
                    }
                });
        }
    </script>
</body>

</html>
