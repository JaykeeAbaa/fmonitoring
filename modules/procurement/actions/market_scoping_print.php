<?php
require_once '../../../config/config.php';
require_once '../../../includes/auth.php';

$data = null;

// Case 1: Data passed via POST (unsaved wizard data)
if (isset($_POST['data'])) {
    $data = json_decode($_POST['data'], true);
} 
// Case 2: Data from database (saved procurement)
else if (isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT market_scoping_json FROM procurement_activities WHERE procurement_id = ?");
    $stmt->execute([$_GET['id']]);
    $json = $stmt->fetchColumn();
    if ($json) {
        $data = json_decode($json, true);
    }
}

// Default values if data is missing
$agency_name = $data['agency_name'] ?? 'Department of Information and Communications Technology';
$end_user_unit = $data['end_user_unit'] ?? '';
$rep_name = $data['rep_name'] ?? '';
$proc_title = $data['proc_title'] ?? '';
$est_budget = $data['est_budget'] ?? '';
$period_from = $data['period_from'] ?? '';
$period_to = $data['period_to'] ?? '';
$delivery_date = $data['delivery_date'] ?? '';
$prepared_by = $data['prepared_by'] ?? 'JAYKEE M. ABA-A';
$approved_by = $data['approved_by'] ?? 'ENGR. ELIZALDE S. RAMOS, JR.';
$activities = $data['activities'] ?? array_fill(0, 7, false);
$results = $data['results'] ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Market Scoping Template</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            body { background: white; padding: 0; }
            .no-print { display: none; }
            .page-break { page-break-before: always; }
            @page { margin: 1cm; size: auto; }
            .printable-area { box-shadow: none; margin: 0; border: none; }
        }
        body { font-family: 'Inter', sans-serif; background: #f4f4f5; }
        .printable-area { background: white; width: 210mm; min-height: 297mm; margin: 20px auto; padding: 1.5cm; box-shadow: 0 0 10px rgba(0,0,0,0.1); position: relative; }
        
        .header-table { width: 100%; border-collapse: collapse; border: none !important; margin-bottom: 2rem; }
        .header-table td { border: none !important; vertical-align: middle; padding: 0; }
        .logo-left { width: 80px; }
        .logo-right { width: 80px; text-align: right; }
        .header-text { text-align: center; }
        .header-text h1 { font-size: 14px; font-weight: 500; color: #374151; margin-bottom: 2px; }
        .header-text h2 { font-size: 16px; font-weight: 700; color: #111827; letter-spacing: 0.02em; }
        .header-text .blue-line { height: 2px; background: #1d4ed8; width: 60%; margin: 8px auto; }

        table { width: 100%; border-collapse: collapse; margin-bottom: 1rem; }
        th, td { border: 1px solid #000; padding: 8px; font-size: 11px; vertical-align: top; }
        .section-title { font-weight: bold; font-size: 12px; margin: 15px 0 5px 0; background-color: #f8fafc; padding: 4px 8px; border-left: 4px solid #000; }
        .checkbox-cell { width: 30px; text-align: center; }
        .footer-signatures { margin-top: 3rem; display: grid; grid-template-cols: 1fr 1fr; gap: 4rem; }
        .page-footer { position: absolute; bottom: 1cm; left: 1.5cm; right: 1.5cm; display: flex; justify-content: space-between; font-size: 9px; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 8px; }
    </style>
</head>
<body class="p-4">
    <div class="printable-area relative pb-16">
        <table class="header-table">
            <tr>
                <td class="logo-left">
                    <img src="../../../assets/img/header1.png" alt="DICT Logo" style="height: 70px; width: auto;">
                </td>
                <td class="header-text"></td>
                <td class="logo-right">
                    <img src="../../../assets/img/bp1.png" alt="Bagong Pilipinas" style="height: 70px; width: auto;">
                </td>
            </tr>
        </table>

        <div class="section-title">1. AGENCY INFORMATION</div>
        <table>
            <tr>
                <td class="w-1/3 font-bold bg-zinc-50">Name of Procuring Entity</td>
                <td class="w-2/3"><?php echo htmlspecialchars($agency_name); ?></td>
            </tr>
            <tr>
                <td class="font-bold bg-zinc-50">End-User/Implementing Unit</td>
                <td><?php echo htmlspecialchars($end_user_unit); ?></td>
            </tr>
            <tr>
                <td class="font-bold bg-zinc-50">Name & Designation of Representative</td>
                <td><?php echo htmlspecialchars($rep_name); ?></td>
            </tr>
        </table>

        <div class="section-title">2. PROJECT OVERVIEW</div>
        <table>
            <tr>
                <td class="w-1/3 font-bold bg-zinc-50">Procurement Title</td>
                <td class="w-2/3"><?php echo htmlspecialchars($proc_title); ?></td>
            </tr>
            <tr>
                <td class="font-bold bg-zinc-50">Estimated Budget</td>
                <td><?php echo htmlspecialchars($est_budget); ?></td>
            </tr>
            <tr>
                <td class="font-bold bg-zinc-50">Period of Market Scoping</td>
                <td><?php echo date('M Y', strtotime($period_from)) . " - " . date('M Y', strtotime($period_to)); ?></td>
            </tr>
            <tr>
                <td class="font-bold bg-zinc-50">Expected Date of Delivery</td>
                <td><?php echo htmlspecialchars($delivery_date); ?></td>
            </tr>
        </table>

        <div class="section-title uppercase">3. Market Scoping Activity/ies Conducted (Check all that apply)</div>
        <p class="text-[9px] text-zinc-600 mb-2 italic">This confirms that market scoping activities were conducted in accordance with Section 10 of Republic Act No. 12009 and its Implementing Rules and Regulations (IRR), and considered in the Project Procurement Management Plan, consistent with the Principle of Proportionality.</p>
        <table>
            <thead>
                <tr class="bg-zinc-100 uppercase">
                    <th class="checkbox-cell">Check</th>
                    <th>Activity/ies Conducted</th>
                    <th>Documentation (as may be applicable)</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $act_titles = [
                    "Participation in summits, fora, or conferences",
                    "Review of technical, financial, or market/scientific reports",
                    "Review of product or service brochures, marketing materials, industry journals and publications or related materials",
                    "Price sourcing for quotations or cost estimates from suppliers, contractors, or consultants",
                    "Use of data from PhilGEPS or agency websites",
                    "Other analogous market scoping activity/ies undertaken:"
                ];
                $act_docs = [
                    "Highlights of consultations or meetings / Proof of Attendance / Reports",
                    "Reports / Summaries / Screenshots / Brochures / Publications / Market Analysis Report or similar document/s / Online Product Reviews",
                    "Reports / Summaries / Screenshots / Brochures / Publications / Online Product Reviews",
                    "Price quotations / Canvass sheets / Online Product Reviews",
                    "Reports / Summaries / Screenshots / Price quotations / Canvass sheets / PhilGEPS Postings / Online Product Reviews",
                    ""
                ];
                foreach($act_titles as $i => $title):
                ?>
                <tr>
                    <td class="text-center font-bold font-mono"><?php echo ($activities[$i] ? '☑' : '☐'); ?></td>
                    <td>
                        <?php echo $title; ?>
                        <?php if ($i === 5 && !empty($data['activities_other'])): ?>
                            <br><span class="italic font-bold underline ml-4"><?php echo htmlspecialchars($data['activities_other']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $act_docs[$i]; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="section-title uppercase mt-8">4. Market Scoping Results</div>
        <p class="text-[9px] text-zinc-600 mb-2 italic text-justify">Indicate recommendations in the column provided based on the results of the market scoping activities undertaken. These recommendations shall be considered in the development of a comprehensive and realistic PPMP, taking into account the parameters outlined under Section 10.4 of the IRR of RA 12009, as may be applicable.</p>

        <table>
            <thead>
                <tr class="bg-zinc-100 uppercase">
                    <th class="w-2/5">Parameters</th>
                    <th class="w-1/5">Considered?</th>
                    <th class="w-2/5">Recommendations based on Market Scoping</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $ms_params = [
                    "a" => ["title" => "Project Cost Estimate", "desc" => "[Does the cost estimate align with current market prices?]"],
                    "b" => ["title" => "Project Design and Specification", "desc" => "[Does available supplier/s meet technical and financial requirements?]"],
                    "c" => ["title" => "Technical Criteria", "desc" => "[Does the market support the proposed technical requirements?]"],
                    "d" => ["title" => "Delivery Lead Time", "desc" => "[Are the timelines for delivery feasible?]"],
                    "e" => ["title" => "Storage and Warehousing Requirements", "desc" => "[Can the storage/warehousing needs be met considering specific conditions like temperature, humidity, and handling?]"],
                    "f" => ["title" => "Identified Risk/s", "desc" => "[Were there any market risks identified? (e.g., limited suppliers, price volatility)]"]
                ];
                foreach($ms_params as $key => $param):
                    $res = isset($results[$key]) ? $results[$key] : ['considered' => '', 'recommendations' => ''];
                ?>
                <tr>
                    <td>
                        <strong><?php echo $key; ?>. <?php echo $param['title']; ?></strong><br>
                        <span class="text-[9px] text-zinc-500 italic"><?php echo $param['desc']; ?></span>
                    </td>
                    <td class="text-center font-bold align-middle"><?php echo htmlspecialchars($res['considered'] ?? ''); ?></td>
                    <td class="align-middle"><?php echo nl2br(htmlspecialchars($res['recommendations'] ?? '')); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="footer-signatures">
            <div>
                <p class="text-[10px] mb-12 font-medium">Prepared by:</p>
                <p class="font-bold uppercase text-xs"><?php echo htmlspecialchars($prepared_by); ?></p>
                <p class="text-[10px] text-zinc-500 underline border-zinc-300">End-User Project Representative</p>
            </div>
            <div>
                <p class="text-[10px] mb-12 font-medium">Approved by:</p>
                <p class="font-bold uppercase text-xs"><?php echo htmlspecialchars($approved_by); ?></p>
                <p class="text-[10px] text-zinc-500 underline border-zinc-300">Unit/Office Head</p>
            </div>
        </div>

        <div class="page-footer">
            <span>Market Scoping Form | 2025 v1</span>
            <span>Page 1 of 1</span>
        </div>
    </div>
</body>
</html>
