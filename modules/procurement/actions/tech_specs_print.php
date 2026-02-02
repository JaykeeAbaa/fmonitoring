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
    $stmt = $pdo->prepare("SELECT tech_specs_json FROM procurement_activities WHERE procurement_id = ?");
    $stmt->execute([$_GET['id']]);
    $json = $stmt->fetchColumn();
    if ($json) {
        $data = json_decode($json, true);
    }
}

// Default values if data is missing
$end_user_unit = $data['end_user_unit'] ?? '';
$project_name = $data['project_name'] ?? '';
$delivery_period = $data['delivery_period'] ?? '';
$warranty = $data['warranty'] ?? '';
$others = $data['others'] ?? '';
$prepared_by = $data['prepared_by'] ?? '';
$approved_by = $data['approved_by'] ?? '';
$requirements = $data['requirements'] ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Technical Specifications</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            body { background: white; padding: 0; }
            .no-print { display: none; }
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
        
        .doc-section { margin-top: 1.5rem; }
        .section-header { font-weight: 800; font-size: 12px; color: #000; display: flex; gap: 8px; margin-bottom: 1rem; }
        
        .info-grid { margin-left: 2rem; margin-bottom: 1.5rem; }
        .info-row { display: flex; margin-bottom: 8px; font-size: 11px; }
        .info-label { width: 200px; font-weight: 500; }
        .info-value { border-bottom: 1px solid #000; flex: 1; min-height: 1.2rem; }
        
        table.spec-table { width: 100%; border-collapse: collapse; margin-top: 0.5rem; }
        table.spec-table th, table.spec-table td { border: 1px solid #000; padding: 6px 8px; font-size: 10px; }
        table.spec-table th { background-color: #f9fafb; font-weight: 700; text-transform: uppercase; text-align: center; }
        table.spec-table .bidder-col { background-color: #dbeafe; } /* Light blue for bidder section */
        
        .content-block { font-size: 11px; line-height: 1.5; text-align: justify; margin-bottom: 1rem; }
        
        .signature-area { margin-top: 3rem; border-top: 1px solid #000; padding-top: 8px; width: 300px; }
        
        .page-footer { position: absolute; bottom: 1cm; left: 1.5cm; right: 1.5cm; border-top: 1px solid #e5e7eb; padding-top: 8px; display: flex; justify-content: space-between; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body class="p-4">
    <div class="printable-area">
        <!-- New Header per User Design -->
        <table class="header-table">
            <tr>
                <td class="logo-left">
                    <img src="../../../assets/img/header1.png" alt="DICT Logo" style="height: 70px; width: auto;">
                </td>
                <td class="header-text">
                    <h1>REPUBLIC OF THE PHILIPPINES</h1>
                    <h2>DEPARTMENT OF INFORMATION AND COMMUNICATIONS TECHNOLOGY</h2>
                    <div class="blue-line"></div>
                </td>
                <td class="logo-right">
                    <img src="../../../assets/img/bp1.png" alt="Bagong Pilipinas" style="height: 70px; width: auto;">
                </td>
            </tr>
        </table>

        <!-- I. COMPANY DETAILS -->
        <div class="doc-section">
            <div class="section-header">
                <span>I.</span>
                <span>COMPANY DETAILS</span>
            </div>
            <div class="info-grid">
                <div class="info-row">
                    <div class="info-label">A. Company Name:</div>
                    <div class="info-value"></div>
                </div>
                <div class="info-row">
                    <div class="info-label">B. Company Address:</div>
                    <div class="info-value"></div>
                </div>
                <div class="info-row">
                    <div class="info-label">C. Registered to PhilGEPS?</div>
                    <div class="flex gap-4 ml-2">
                        <div class="flex items-center gap-1"><div class="w-3 h-3 border border-black mb-1"></div> Yes</div>
                        <div class="flex items-center gap-1"><div class="w-3 h-3 border border-black mb-1"></div> No</div>
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-label">D. Participates in Government Procurement?</div>
                    <div class="flex gap-4 ml-2">
                        <div class="flex items-center gap-1"><div class="w-3 h-3 border border-black mb-1"></div> Yes</div>
                        <div class="flex items-center gap-1"><div class="w-3 h-3 border border-black mb-1"></div> No</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- II. TECHNICAL SPECIFICATION -->
        <div class="doc-section">
            <div class="section-header">
                <span>II.</span>
                <span>TECHNICAL SPECIFICATION</span>
            </div>
            <p class="text-[11px] font-medium mb-3"><?php echo htmlspecialchars($project_name); ?></p>
            
            <table class="spec-table">
                <thead>
                    <tr>
                        <th rowspan="2" class="w-12">No.</th>
                        <th rowspan="2">Item</th>
                        <th rowspan="2">Specification</th>
                        <th rowspan="2" class="w-16">Qty</th>
                        <th colspan="2" class="bidder-col">To be Filled by the Bidder</th>
                    </tr>
                    <tr>
                        <th class="bidder-col w-24">Unit Cost (Php)</th>
                        <th class="bidder-col w-24">Total Amount (Php)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($requirements)): ?>
                    <tr>
                        <td colspan="6" class="text-center italic text-zinc-400 py-8">No specifications defined.</td>
                    </tr>
                    <?php else: ?>
                        <?php foreach($requirements as $i => $req): ?>
                        <tr>
                            <td class="text-center"><?php echo ($i + 1); ?></td>
                            <td><!-- Generic Item Name from desc or empty --> Item <?php echo ($i + 1); ?></td>
                            <td class="whitespace-pre-wrap"><?php echo htmlspecialchars($req['description']); ?></td>
                            <td class="text-center">1</td> <!-- Default qty -->
                            <td class="bidder-col"></td>
                            <td class="bidder-col"></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Delivery Period -->
        <div class="doc-section mt-8">
            <p class="text-[11px] font-bold mb-2">Delivery Period and Duration of Contract</p>
            <div class="content-block pl-4">
                <div class="flex gap-2 mb-2">
                    <span>a.</span>
                    <span>The supply and delivery of the Goods shall be made <?php echo $delivery_period ? htmlspecialchars($delivery_period) : 'thirty (30) calendar days'; ?> from receipt of the Purchase Order/Job Order (PO/JO).</span>
                </div>
                <div class="flex gap-2">
                    <span>b.</span>
                    <span>The delivery location shall be at Department of Information and Communications Technology - Caraga Regional Office 13, <strong>DICT Building, J. Rosales Avenue, Bayanihan Pob. (Brgy 27), Butuan City.</strong></span>
                </div>
            </div>
        </div>

        <!-- III. OTHER REQUIREMENTS -->
        <div class="doc-section">
            <div class="section-header">
                <span>III.</span>
                <span>OTHER REQUIREMENTS</span>
            </div>
            <div class="content-block pl-4">
                <div class="flex gap-2 mb-2">
                    <span>1.</span>
                    <span>Taxes & Other Fees - All proposals shall be inclusive of all taxes, and other charges. No Installation and Other One-time Charges (OTC).</span>
                </div>
                <div class="flex gap-2 mb-2">
                    <span>2.</span>
                    <span><?php echo $warranty ? "Warranty: " . htmlspecialchars($warranty) : "ALL Pertinent permits and licenses as required by the government must be accomplished and borne by the BIDDER."; ?></span>
                </div>
                <?php if ($others): ?>
                <div class="flex gap-2">
                    <span>3.</span>
                    <span class="whitespace-pre-wrap"><?php echo htmlspecialchars($others); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Signature -->
        <div class="mt-16">
            <div class="signature-area">
                <p class="text-[11px] italic mb-0">NAME and SIGNATURE (Company's Representative)</p>
            </div>
        </div>

        <!-- Footer -->
        <div class="page-footer">
            <div class="text-center w-full">
                <p>Regional Operations Office - Region 13 (Caraga)</p>
                <p>DICT Bldg., J. Rosales Avenue, Butuan City, 8600</p>
                <p>caragaregion13@dict.gov.ph | (085)817-2011 | www.dict.gov.ph</p>
            </div>
            <div class="absolute right-0 bottom-2 text-zinc-900 font-bold">1</div>
        </div>
    </div>
    
    <div class="no-print fixed bottom-8 right-8 flex gap-3">
        <button onclick="window.print()" class="px-6 py-3 bg-black text-white rounded-full font-bold shadow-2xl hover:bg-zinc-800 transition flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
            Print Specification
        </button>
    </div>
</body>
</html>
