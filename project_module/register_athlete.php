<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

$pdo = project_module_pdo();
$projectCode = trim((string) ($_GET['project_code'] ?? ''));

$project = null;
$registrationParams = [];
$feederGroups = [];

if ($projectCode !== '') {
    $stmt = $pdo->prepare('SELECT * FROM projects WHERE project_code = :code LIMIT 1');
    $stmt->execute(['code' => $projectCode]);
    $project = $stmt->fetch();

    if ($project) {
        $projectId = (int) $project['id'];
        $lid = (int) ($_GET['lid'] ?? 0);
        $sid = (int) ($_GET['sid'] ?? 0);

        // Check for context-specific mapping
        $mapping = null;
        if ($lid > 0 && $sid > 0) {
            $stmt = $pdo->prepare('SELECT * FROM project_parameter_mappings WHERE project_id = :pid AND location_id = :lid AND sport_id = :sid');
            $stmt->execute(['pid' => $projectId, 'lid' => $lid, 'sid' => $sid]);
            $mapping = $stmt->fetch();
        }

        // Fetch ALL project parameters to allow for context-specific mapping/repurposing
        $stmt = $pdo->prepare("SELECT * FROM project_testing_parameters WHERE project_id = :pid ORDER BY id ASC");
        $stmt->execute(['pid' => $projectId]);
        $allProjectParams = $stmt->fetchAll();

        if ($mapping && $mapping['registration_mode'] === 'custom') {
            $mappedData = json_decode((string) $mapping['parameter_ids'], true) ?: [];

            if (!empty($mappedData) && is_array($mappedData) && isset($mappedData[0]['key'])) {
                // Structured mapping: [{"key": "...", "label": "..."}, ...]
                $lookup = [];
                foreach ($mappedData as $md) {
                    $lookup[$md['key']] = $md['label'];
                }

                $registrationParams = [];
                foreach ($allProjectParams as $p) {
                    $key = $p['parameter_key'];
                    if (isset($lookup[$key])) {
                        $p['parameter_label'] = $lookup[$key]; // Override label
                        $registrationParams[] = $p;
                    }
                }
            } else {
                // Legacy label-only mapping: ["Label1", "Label2", ...]
                $mappedLabels = array_map('trim', (array) $mappedData);
                $registrationParams = array_filter($allProjectParams, static function ($p) use ($mappedLabels) {
                    return in_array(trim($p['parameter_label']), $mappedLabels, true);
                });
            }
        } else {
            // Global mode: fallback to parameters marked for Registration
            $registrationParams = array_filter($allProjectParams, static function ($p) {
                return $p['parameter_purpose'] === 'Registration';
            });
        }

        // Fetch all subgroups for selection (prioritizing level 3 / feeders)
        $stmt = $pdo->prepare('SELECT * FROM project_subgroups WHERE project_id = :pid ORDER BY subgroup_level DESC, subgroup_name ASC');
        $stmt->execute(['pid' => $projectId]);
        $feederGroups = $stmt->fetchAll();
    }
}

$base = rtrim(PROJECT_MODULE_BASE_URL, '/');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Athlete Registration - <?php echo $project ? project_module_h($project['project_name']) : 'Not Found'; ?>
    </title>
    <?php project_module_print_assets(); ?>
    <style>
        body {
            background: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 2rem;
        }

        .pj-reg-shell {
            max-width: 600px;
            width: 100%;
        }

        .pj-reg-card {
            background: #fff;
            padding: 3rem;
            border-radius: 1.5rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            border: 1px solid rgba(0, 0, 0, 0.05);
        }

        .pj-reg-head {
            text-align: center;
            margin-bottom: 2.5rem;
        }

        .pj-reg-head h1 {
            font-size: 2rem;
            color: #1e293b;
            margin-bottom: 0.5rem;
            font-weight: 800;
        }

        .pj-reg-head p {
            color: #64748b;
            font-size: 1.1rem;
        }

        .pj-reg-form {
            display: grid;
            gap: 1.5rem;
        }

        .pj-reg-form label span {
            font-weight: 600;
            color: #475569;
            margin-bottom: 0.5rem;
            display: block;
        }

        .pj-toast {
            position: fixed;
            top: 2rem;
            right: 2rem;
            background: #10b981;
            color: #fff;
            padding: 1rem 2rem;
            border-radius: 0.75rem;
            font-weight: 600;
            transform: translateY(-100%);
            opacity: 0;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            pointer-events: none;
        }

        .pj-toast.is-visible {
            transform: translateY(0);
            opacity: 1;
        }

        .pj-error-state {
            text-align: center;
            padding: 4rem;
        }

        .pj-error-state h2 {
            color: #e11d48;
            margin-bottom: 1rem;
        }
    </style>
</head>

<body>
    <div class="pj-reg-shell">
        <?php if (!$project): ?>
            <div class="pj-reg-card pj-error-state">
                <h2>Project Not Found</h2>
                <p>The registration link seems to be invalid or the project has been removed.</p>
            </div>
        <?php else: ?>
            <div class="pj-reg-card">
                <div class="pj-reg-head">
                    <h1>Athlete Registration</h1>
                    <p>Registering for <strong><?php echo project_module_h($project['project_name']); ?></strong></p>
                </div>

                <form class="pj-reg-form" id="pj-registration-form">
                    <input type="hidden" name="project_id" value="<?php echo (int) $project['id']; ?>">
                    <input type="hidden" name="location_id" value="<?php echo (int) ($_GET['lid'] ?? 0); ?>">
                    <input type="hidden" name="sport_id" value="<?php echo (int) ($_GET['sid'] ?? 0); ?>">

                    <?php foreach ($registrationParams as $param): ?>
                        <?php
                        $required = (int) ($param['is_required'] ?? 0) === 1 ? 'required' : '';
                        $key = $param['parameter_key'];
                        $label = $param['parameter_label'];
                        $type = $param['parameter_type'];
                        ?>

                        <?php if ($key === 'athlete_name'): ?>
                            <label>
                                <span><?php echo project_module_h($label); ?>
                                    <?php echo $required ? '<span style="color:red;">*</span>' : ''; ?></span>
                                <input type="text" name="athlete_name" placeholder="Enter <?php echo project_module_h($label); ?>"
                                    <?php echo $required; ?>>
                            </label>
                        <?php elseif ($key === 'class_feeder_group'): ?>
                            <label>
                                <span><?php echo project_module_h($label); ?>
                                    <?php echo $required ? '<span style="color:red;">*</span>' : ''; ?></span>
                                <select name="subgroup_id" <?php echo $required; ?>>
                                    <option value="">Select your group</option>
                                    <?php foreach ($feederGroups as $group): ?>
                                        <option value="<?php echo (int) $group['id']; ?>">
                                            <?php
                                            $levelName = '';
                                            if ((int) $group['subgroup_level'] === 1)
                                                $levelName = ' (School)';
                                            elseif ((int) $group['subgroup_level'] === 2)
                                                $levelName = ' (Location)';
                                            echo project_module_h($group['subgroup_name'] . $levelName);
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php else: ?>
                            <label>
                                <span><?php echo project_module_h($label); ?>
                                    <?php echo $required ? '<span style="color:red;">*</span>' : ''; ?></span>
                                <?php if ($type === 'select'): ?>
                                    <select name="meta[<?php echo project_module_h($key); ?>]" <?php echo $required; ?>>
                                        <option value="">Select option</option>
                                    </select>
                                <?php else: ?>
                                    <input type="<?php echo $type === 'number' ? 'number' : 'text'; ?>"
                                        name="meta[<?php echo project_module_h($key); ?>]"
                                        placeholder="Enter <?php echo project_module_h($label); ?>" <?php echo $required; ?>>
                                <?php endif; ?>
                            </label>
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <button type="submit" class="pj-btn pj-btn--primary" id="pj-submit-btn">
                        <span class="pj-btn__label">Submit Registration</span>
                    </button>
                    <div id="pj-form-message" style="text-align: center; font-weight: 600;"></div>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <div id="pj-success-toast" class="pj-toast">Athlete Registered. Ready for next entry.</div>

    <script>
        (function () {
            var form = document.getElementById('pj-registration-form');
            if (!form) return;

            var toast = document.getElementById('pj-success-toast');
            var btn = document.getElementById('pj-submit-btn');
            var msg = document.getElementById('pj-form-message');

            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                btn.disabled = true;
                btn.classList.add('is-loading');
                msg.textContent = '';

                var payload = new FormData(form);

                try {
                    var response = await fetch('registration_handler.php', {
                        method: 'POST',
                        body: payload,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    var data = await response.json();

                    if (data.ok) {
                        // Looping Entry Logic: Clear form, show toast
                        form.reset();
                        toast.classList.add('is-visible');
                        setTimeout(() => toast.classList.remove('is-visible'), 3000);
                        msg.style.color = '#10b981';
                        msg.textContent = 'Success! You can register another athlete now.';
                    } else {
                        msg.style.color = '#e11d48';
                        msg.textContent = data.message || 'Registration failed.';
                    }
                } catch (err) {
                    msg.style.color = '#e11d48';
                    msg.textContent = 'Unable to connect to server.';
                } finally {
                    btn.disabled = false;
                    btn.classList.remove('is-loading');
                }
            });
        })();
    </script>
</body>

</html>