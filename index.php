<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/config/config.php';

// --------- YEAR FILTER SETUP ---------
// Get list of available years from activities
$available_years = [];
try {
    $stmt = $pdo->query("SELECT DISTINCT YEAR(start_date) AS y FROM activities ORDER BY y DESC");
    $available_years = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $available_years = [];
}

// Fallback if no activities yet
if (empty($available_years)) {
    $available_years = [date('Y')];
}

// Selected year from query string (defaults to latest available year)
$selected_year = isset($_GET['year']) ? (int)$_GET['year'] : (int)$available_years[0];
if (!in_array($selected_year, array_map('intval', $available_years), true)) {
    $selected_year = (int)$available_years[0];
}

// --------- HIGH-LEVEL KPIs ---------

// Activities (all programs) for selected year
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM activities WHERE YEAR(start_date) = :y");
    $stmt->execute([':y' => $selected_year]);
    $total_activities = (int)$stmt->fetchColumn();
} catch (PDOException $e) {
    $total_activities = 0;
}

// Participants per program
$program_participants = [
    'SPARK'      => 0,
    'TMD'        => 0,
    'Tech4ED'    => 0,
    'EPMD'       => 0,
    'Competency' => 0,
    'CLICK'      => 0,
];

$participant_tables = [
    'SPARK'      => 'participants',
    'TMD'        => 'tmd_participants',
    'Tech4ED'    => 'tech4ed_participants',
    'EPMD'       => 'epmd_participants',
    'Competency' => 'competency_participants',
    'CLICK'      => 'click_participants',
];

foreach ($participant_tables as $label => $table) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM {$table}");
        $program_participants[$label] = (int)$stmt->fetchColumn();
    } catch (PDOException $e) {
        $program_participants[$label] = 0;
    }
}

$total_participants = array_sum($program_participants);

// Budget utilization (all projects)
try {
    $stmt = $pdo->query("SELECT COALESCE(SUM(estimated_budget),0) FROM budget_projects");
    $total_estimated_budget = (float)$stmt->fetchColumn();
} catch (PDOException $e) {
    $total_estimated_budget = 0;
}

// Obligated via procurement_activities (Completed or step >= 13)
try {
    $sql = "
        SELECT COALESCE(SUM(pa.abc),0) AS obligated
        FROM budget_projects bp
        LEFT JOIN procurement_activities pa 
            ON bp.app_reference = pa.app_reference
        WHERE (pa.status = 'Completed' OR pa.current_step >= 13)
    ";
    $stmt = $pdo->query($sql);
    $total_obligated_budget = (float)$stmt->fetchColumn();
} catch (PDOException $e) {
    $total_obligated_budget = 0;
}

$total_budget_balance = max($total_estimated_budget - $total_obligated_budget, 0);
$budget_utilization_rate = $total_estimated_budget > 0
    ? round(($total_obligated_budget / $total_estimated_budget) * 100, 1)
    : 0;

// Procurement status snapshot
$procurement_status = [];
try {
    $stmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM procurement_activities GROUP BY status");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $label = $row['status'] ?: 'Unknown';
        $procurement_status[$label] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    $procurement_status = [];
}

// Activities per month (selected year) for line chart
$activity_trend_labels = [];
$activity_trend_values = [];
try {
    $year = $selected_year;
    $sql = "
        SELECT DATE_FORMAT(start_date, '%Y-%m') AS ym, COUNT(*) AS cnt
        FROM activities
        WHERE YEAR(start_date) = :y
        GROUP BY ym
        ORDER BY ym
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':y' => $year]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $activity_trend_labels[] = $row['ym'];
        $activity_trend_values[] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    $activity_trend_labels = [];
    $activity_trend_values = [];
}

// Penetration-style share per program (percentage of total participants)
$program_penetration = [];
if ($total_participants > 0) {
    foreach ($program_participants as $label => $count) {
        $program_penetration[$label] = round(($count / $total_participants) * 100, 1);
    }
} else {
    foreach ($program_participants as $label => $count) {
        $program_penetration[$label] = 0;
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DICT SDS Monitoring Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <?php require_once __DIR__ . '/includes/ui-components.php'; ?>
    <?php echo includeUIEnhancements(); ?>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #e4e4e7; border-radius: 3px; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f4f4f5; border-radius: 3px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #d4d4d8; border-radius: 3px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #a1a1aa; }
    </style>
</head>
<body class="bg-black text-white min-h-screen flex flex-col">
    <!-- Top Navigation -->
    <header class="w-full bg-black pt-5 pb-6 px-6 lg:px-10 border-b border-zinc-800 flex items-center justify-between">
        <div class="flex items-center gap-4 md:gap-10 flex-1">
            <div class="flex items-center gap-2">
                <img src="assets/img/logo.png" alt="DICT Logo" class="h-8 w-auto">
                <span class="text-lg font-medium tracking-tight hidden sm:inline">DICT SDS Office</span>
            </div>
            <nav class="hidden md:flex items-center gap-6 text-sm text-zinc-400">
                <span class="text-white font-semibold">Dashboard</span>
                <a href="modules/spark/index.php" class="hover:text-white transition-colors">SPARK</a>
                <a href="modules/tmd/index.php" class="hover:text-white transition-colors">TMD</a>
                <a href="modules/tech4ed/index.php" class="hover:text-white transition-colors">Tech4ED</a>
                <a href="modules/epmd/index.php" class="hover:text-white transition-colors">EPMD</a>
                <a href="modules/competency/index.php" class="hover:text-white transition-colors">Competency</a>
                <a href="modules/click/index.php" class="hover:text-white transition-colors">CLICK</a>
            </nav>
        </div>
        <div class="flex items-center gap-2 md:gap-4">
            <?php require_once __DIR__ . '/includes/mobile-nav.php'; ?>
            <span class="text-xs text-zinc-500 hidden md:inline">Last update, <?php echo date('d M Y'); ?></span>
            <button onclick="window.location.href='logout.php'" class="px-3 md:px-4 py-2 rounded-full border border-zinc-800 text-xs text-zinc-400 hover:bg-zinc-900 hover:text-white transition">Logout</button>
        </div>
    </header>

    <main class="flex-1 bg-white w-full rounded-t-[32px] -mt-4 px-6 lg:px-10 py-8 shadow-[0_-10px_40px_rgba(0,0,0,0.1)] z-10 text-zinc-900">
        <!-- Header -->
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-8">
            <div>
                <h1 class="text-3xl md:text-4xl font-semibold tracking-tight mb-1">Monitoring Dashboard</h1>
                <p class="text-sm text-zinc-500">High-level overview of activities, participants, budget and procurement.</p>
            </div>
            <div class="flex items-center gap-3">
                <form method="get" class="flex items-center gap-2">
                    <label for="year" class="text-xs text-zinc-500">Year</label>
                    <select id="year" name="year" class="pl-3 pr-8 py-2 rounded-full border border-zinc-200 text-xs text-zinc-700 bg-white focus:outline-none focus:ring-2 focus:ring-zinc-300 appearance-none bg-[url('data:image/svg+xml;charset=UTF-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%2212%22%20height%3D%2212%22%20viewBox%3D%220%200%2012%2012%22%3E%3Cpath%20fill%3D%22%234a5568%22%20d%3D%22M6%209L1%204h10z%22%2F%3E%3C%2Fsvg%3E')] bg-no-repeat bg-[length:12px_12px] bg-[right_0.75rem_center]" onchange="this.form.submit()">
                        <?php foreach ($available_years as $yearOption): 
                            $yearInt = (int)$yearOption;
                        ?>
                            <option value="<?php echo htmlspecialchars($yearInt, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $yearInt === $selected_year ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($yearInt, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <button onclick="refreshDashboard()" class="px-4 py-2 rounded-full border border-zinc-200 text-sm font-medium text-zinc-700 hover:bg-zinc-50 transition flex items-center gap-2">
                    <i data-lucide="refresh-ccw" class="w-4 h-4"></i>
                    Refresh
                </button>
            </div>
        </div>

        <!-- KPI Row -->
        <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
            <!-- Total Activities -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Total Activities</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-zinc-500">
                        <i data-lucide="calendar-range" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-zinc-900"><?php echo number_format($total_activities); ?></p>
                <p class="text-xs text-zinc-500 mt-1">Across all programs for <?php echo htmlspecialchars($selected_year, ENT_QUOTES, 'UTF-8'); ?></p>
            </div>

            <!-- Total Participants / Penetration -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Total Participants</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-emerald-600">
                        <i data-lucide="users" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-zinc-900"><?php echo number_format($total_participants); ?></p>
                <p class="text-xs text-zinc-500 mt-1">Distributed across <?php echo count($program_participants); ?> programs.</p>
            </div>

            <!-- Budget Utilization -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Budget Utilization</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-blue-600">
                        <i data-lucide="pie-chart" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-3xl font-semibold tracking-tight <?php echo $budget_utilization_rate >= 70 ? 'text-emerald-600' : ($budget_utilization_rate >= 30 ? 'text-amber-500' : 'text-rose-500'); ?>">
                    <?php echo $budget_utilization_rate; ?>%
                </p>
                <p class="text-xs text-zinc-500 mt-1">
                    ₱<?php echo number_format($total_obligated_budget,2); ?> of ₱<?php echo number_format($total_estimated_budget,2); ?> obligated.
                </p>
            </div>

            <!-- Active Procurements -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <?php
                    $completed = $procurement_status['Completed'] ?? 0;
                    $planned = $procurement_status['Planned'] ?? 0;
                    $inprogress = array_sum($procurement_status) - $completed - $planned;
                ?>
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Procurement Status</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-indigo-600">
                        <i data-lucide="workflow" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-sm text-zinc-600 mb-1">
                    <span class="font-semibold text-zinc-900"><?php echo number_format($inprogress); ?></span> in progress · 
                    <span class="font-semibold text-emerald-600"><?php echo number_format($completed); ?></span> completed
                </p>
                <div class="flex items-center gap-2 mt-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span><span class="text-[11px] text-zinc-500 uppercase">Completed</span>
                    <span class="w-2 h-2 rounded-full bg-indigo-500 ml-3"></span><span class="text-[11px] text-zinc-500 uppercase">In Progress</span>
                </div>
            </div>
        </section>

        <!-- Charts Grid -->
        <section class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
            <!-- Activity Trend -->
            <div class="xl:col-span-2 bg-zinc-50 border border-zinc-100 rounded-2xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Activity Trend</p>
                        <h3 class="text-sm font-semibold text-zinc-900 mt-1">Activities per month (<?php echo htmlspecialchars($selected_year, ENT_QUOTES, 'UTF-8'); ?>)</h3>
                    </div>
                </div>
                <div class="h-64">
                    <canvas id="activityTrendChart" class="w-full h-full"></canvas>
                </div>
            </div>

            <!-- Participants by Program -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Program Reach</p>
                        <h3 class="text-sm font-semibold text-zinc-900 mt-1">Participants by program</h3>
                    </div>
                </div>
                <div class="h-64">
                    <canvas id="participantsProgramChart" class="w-full h-full"></canvas>
                </div>
            </div>
        </section>

        <!-- Bottom Row: Budget & Procurement -->
        <section class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <!-- Budget Utilization Split -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Budget Split</p>
                        <h3 class="text-sm font-semibold text-zinc-900 mt-1">Obligated vs Savings</h3>
                    </div>
                </div>
                <div class="h-64">
                    <canvas id="budgetDonutChart" class="w-full h-full"></canvas>
                </div>
            </div>

            <!-- Procurement Status Chart -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-6 xl:col-span-2">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Procurement Overview</p>
                        <h3 class="text-sm font-semibold text-zinc-900 mt-1">Requests by status</h3>
                    </div>
                </div>
                <div class="h-64">
                    <canvas id="procurementStatusChart" class="w-full h-full"></canvas>
                </div>
            </div>
        </section>
    </main>

    <script>
        const activityTrendLabels = <?php echo json_encode($activity_trend_labels); ?>;
        const activityTrendValues = <?php echo json_encode($activity_trend_values); ?>;
        const programParticipants = <?php echo json_encode($program_participants); ?>;
        const programPenetration = <?php echo json_encode($program_penetration); ?>;
        const procurementStatus = <?php echo json_encode($procurement_status); ?>;
        const budgetData = {
            obligated: <?php echo json_encode($total_obligated_budget); ?>,
            balance: <?php echo json_encode($total_budget_balance); ?>
        };

        document.addEventListener('DOMContentLoaded', () => {
            lucide.createIcons();

            // Activity Trend Chart
            const ctxAct = document.getElementById('activityTrendChart')?.getContext('2d');
            if (ctxAct) {
                const gradient = ctxAct.createLinearGradient(0, 0, 0, ctxAct.canvas.height);
                gradient.addColorStop(0, 'rgba(17, 24, 39, 0.15)');
                gradient.addColorStop(1, 'rgba(17, 24, 39, 0.01)');
                
                new Chart(ctxAct, {
                    type: 'line',
                    data: {
                        labels: activityTrendLabels,
                        datasets: [{
                            label: 'Activities',
                            data: activityTrendValues,
                            borderColor: '#111827',
                            backgroundColor: gradient,
                            borderWidth: 3,
                            tension: 0.4,
                            fill: true,
                            pointRadius: 0,
                            pointHoverRadius: 6,
                            pointBackgroundColor: '#111827',
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 2,
                            pointHoverBackgroundColor: '#111827',
                            pointHoverBorderColor: '#ffffff',
                            pointHoverBorderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { display: false },
                                ticks: { 
                                    color: '#9ca3af', 
                                    font: { size: 11 },
                                    padding: 8
                                }
                            },
                            y: {
                                beginAtZero: true,
                                grid: { display: false },
                                border: { display: false },
                                ticks: { 
                                    stepSize: 1,
                                    color: '#9ca3af',
                                    font: { size: 11 },
                                    padding: 8
                                }
                            }
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: 'rgba(17, 24, 39, 0.95)',
                                padding: 12,
                                titleFont: { size: 12, weight: '600' },
                                bodyFont: { size: 11 },
                                cornerRadius: 8,
                                displayColors: false,
                                borderColor: 'rgba(255, 255, 255, 0.1)',
                                borderWidth: 1
                            }
                        }
                    }
                });
            }

            // Participants by Program (bar)
            const ctxProg = document.getElementById('participantsProgramChart')?.getContext('2d');
            if (ctxProg) {
                const labels = Object.keys(programParticipants);
                const values = Object.values(programParticipants);
                const barGradient = ctxProg.createLinearGradient(0, 0, 0, ctxProg.canvas.height);
                barGradient.addColorStop(0, '#111827');
                barGradient.addColorStop(1, '#374151');
                
                new Chart(ctxProg, {
                    type: 'bar',
                    data: {
                        labels,
                        datasets: [{
                            label: 'Participants',
                            data: values,
                            backgroundColor: barGradient,
                            borderRadius: 8,
                            borderSkipped: false
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { 
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: 'rgba(17, 24, 39, 0.95)',
                                padding: 12,
                                titleFont: { size: 12, weight: '600' },
                                bodyFont: { size: 11 },
                                cornerRadius: 8,
                                displayColors: false,
                                borderColor: 'rgba(255, 255, 255, 0.1)',
                                borderWidth: 1
                            }
                        },
                        scales: {
                            x: { 
                                grid: { display: false },
                                border: { display: false },
                                ticks: { 
                                    color: '#9ca3af', 
                                    font: { size: 11 },
                                    padding: 8
                                }
                            },
                            y: { 
                                beginAtZero: true,
                                grid: { display: false },
                                border: { display: false },
                                ticks: { 
                                    color: '#9ca3af',
                                    font: { size: 11 },
                                    padding: 8
                                }
                            }
                        }
                    }
                });
            }

            // Budget Donut Chart
            const ctxBudget = document.getElementById('budgetDonutChart')?.getContext('2d');
            if (ctxBudget) {
                new Chart(ctxBudget, {
                    type: 'doughnut',
                    data: {
                        labels: ['Obligated', 'Remaining'],
                        datasets: [{
                            data: [budgetData.obligated, budgetData.balance],
                            backgroundColor: ['#0f766e', '#e4e4e7'],
                            borderWidth: 0,
                            hoverOffset: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '70%',
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { 
                                    boxWidth: 12, 
                                    usePointStyle: true,
                                    padding: 15,
                                    font: { size: 11 },
                                    color: '#6b7280'
                                }
                            },
                            tooltip: {
                                backgroundColor: 'rgba(17, 24, 39, 0.95)',
                                padding: 12,
                                titleFont: { size: 12, weight: '600' },
                                bodyFont: { size: 11 },
                                cornerRadius: 8,
                                borderColor: 'rgba(255, 255, 255, 0.1)',
                                borderWidth: 1
                            }
                        }
                    }
                });
            }

            // Procurement Status Bar
            const ctxProc = document.getElementById('procurementStatusChart')?.getContext('2d');
            if (ctxProc) {
                const labels = Object.keys(procurementStatus);
                const values = Object.values(procurementStatus);
                const procGradient = ctxProc.createLinearGradient(0, 0, 0, ctxProc.canvas.height);
                procGradient.addColorStop(0, '#4f46e5');
                procGradient.addColorStop(1, '#6366f1');
                
                new Chart(ctxProc, {
                    type: 'bar',
                    data: {
                        labels,
                        datasets: [{
                            label: 'Requests',
                            data: values,
                            backgroundColor: procGradient,
                            borderRadius: 8,
                            borderSkipped: false
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { 
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: 'rgba(17, 24, 39, 0.95)',
                                padding: 12,
                                titleFont: { size: 12, weight: '600' },
                                bodyFont: { size: 11 },
                                cornerRadius: 8,
                                displayColors: false,
                                borderColor: 'rgba(255, 255, 255, 0.1)',
                                borderWidth: 1
                            }
                        },
                        scales: {
                            x: { 
                                grid: { display: false },
                                border: { display: false },
                                ticks: { 
                                    color: '#9ca3af', 
                                    font: { size: 11 },
                                    padding: 8
                                }
                            },
                            y: { 
                                beginAtZero: true,
                                grid: { display: false },
                                border: { display: false },
                                ticks: { 
                                    color: '#9ca3af',
                                    font: { size: 11 },
                                    padding: 8
                                }
                            }
                        }
                    }
                });
            }
        });

        // Refresh dashboard with loading state
        function refreshDashboard() {
            loading.show('refresh', 'Refreshing dashboard...');
            setTimeout(() => {
                location.reload();
            }, 300);
        }

        // Show success message if redirected with success parameter
        <?php if (isset($_GET['success'])): ?>
        toast.success('<?php echo htmlspecialchars($_GET['success'], ENT_QUOTES); ?>');
        <?php endif; ?>

        // Show error message if redirected with error parameter
        <?php if (isset($_GET['error'])): ?>
        toast.error('<?php echo htmlspecialchars($_GET['error'], ENT_QUOTES); ?>');
        <?php endif; ?>
    </script>

    <?php if (isset($_SESSION['show_welcome']) && $_SESSION['show_welcome']): ?>
    <!-- Welcome & Privacy Modal -->
    <div id="welcomeModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-xl rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-full bg-emerald-50 flex items-center justify-center text-emerald-500">
                        <i data-lucide="check-circle" class="w-6 h-6"></i>
                    </div>
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Welcome, <?php echo htmlspecialchars(explode(' ', $current_user_name)[0]); ?>!</h2>
                        <p class="text-sm text-zinc-500 mt-1">You have successfully logged in</p>
                    </div>
                </div>
                <button onclick="closeWelcomeModal()" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <div class="p-8">
                <p class="text-sm text-zinc-600 text-center leading-relaxed mb-6">
                    Welcome to the DICT SDS Monitoring System. Please review our data privacy policy to proceed.
                </p>
                
                <div class="bg-zinc-50 rounded-xl p-6 border border-zinc-100">
                    <div class="flex items-center gap-2 mb-4">
                        <i data-lucide="shield-check" class="w-5 h-5 text-emerald-500"></i>
                        <span class="text-xs font-bold text-zinc-400 uppercase tracking-widest">Data Privacy Act Notice</span>
                    </div>
                    <div class="max-h-48 overflow-y-auto pr-2 custom-scrollbar">
                        <p class="text-xs text-zinc-600 leading-relaxed">
                            In compliance with <strong>Republic Act No. 10173</strong>, also known as the <strong>Data Privacy Act of 2012</strong>, 
                            the Department of Information and Communications Technology (DICT) is committed to protecting and respecting your personal data privacy.
                            <br><br>
                            By accessing and using this monitoring system, you acknowledge and agree that any personal information collected will be processed solely 
                            for official project monitoring, evaluation, and reporting purposes. We implement strict security measures to ensure that your 
                            data remains confidential and protected from unauthorized access or disclosure.
                            <br><br>
                            Your continued use of this platform signifies your agreement to these terms.
                        </p>
                    </div>
                </div>
            </div>

            <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-end gap-3">
                <button onclick="closeWelcomeModal()" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 flex items-center gap-2">
                    <i data-lucide="check" class="w-4 h-4"></i>
                    Agree and Continue
                </button>
            </div>
        </div>
    </div>
    <script>
        // Show welcome modal on page load
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('welcomeModal');
            if (modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }
        });

        function closeWelcomeModal() {
            const modal = document.getElementById('welcomeModal');
            if (modal) {
                modal.classList.add('animate-out', 'fade-out', 'zoom-out', 'duration-300');
                setTimeout(() => {
                    modal.remove();
                }, 300);
            }
        }
    </script>
    <?php $_SESSION['show_welcome'] = false; ?>
    <?php endif; ?>

</body>
</html>
