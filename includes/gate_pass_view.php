<?php
/**
 * DIS-Ticket Field Service Management (FSM)
 * Shared Corporate Work Order & Material Gate Pass Printable Template
 * Expected input: $gp (array returned by get_ticket_gate_pass_data)
 */

declare(strict_types=1);

if (!isset($gp) || empty($gp['ticket'])) {
    echo '<div style="padding:40px; text-align:center; font-family:sans-serif; color:#dc2626;"><h3>Error: Gate Pass record not found or inaccessible.</h3></div>';
    exit;
}

$t   = $gp['ticket'];
$c   = $gp['customer'];
$eng = $gp['assigned_technician'];
$rep = $gp['reported_issue'];
$d   = $gp['diagnosis'];
$q   = $gp['quotations'];
$b   = $gp['billing'];
$co  = $gp['company'];
$v   = $gp['verification'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gate Pass #<?php echo htmlspecialchars($t['ticket_id']); ?> - DIS-Ticket FSM</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">

    <style>
        :root {
            --primary: #4338ca;
            --primary-dark: #312e81;
            --slate-800: #1e293b;
            --slate-600: #475569;
            --slate-200: #e2e8f0;
            --slate-50: #f8fafc;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f1f5f9;
            color: var(--slate-800);
            line-height: 1.5;
            font-size: 13px;
            padding: 24px 0;
        }
        .pass-container {
            max-width: 850px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 8px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.05);
            padding: 40px;
            position: relative;
        }
        .action-bar {
            max-width: 850px;
            margin: 0 auto 16px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
            border: 1px solid transparent;
        }
        .btn-print {
            background: var(--primary);
            color: #ffffff;
        }
        .btn-print:hover {
            background: var(--primary-dark);
        }
        .btn-back {
            background: #ffffff;
            color: var(--slate-600);
            border-color: var(--slate-200);
        }
        .btn-back:hover {
            background: #f8fafc;
        }
        
        /* Header Section */
        .header-wrap {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding-bottom: 20px;
            border-bottom: 2px solid var(--slate-200);
            margin-bottom: 24px;
        }
        .company-meta h2 {
            font-family: 'Outfit', sans-serif;
            font-size: 22px;
            font-weight: 800;
            color: var(--primary-dark);
            letter-spacing: -0.02em;
            margin-bottom: 4px;
        }
        .doc-badge {
            display: inline-block;
            background: rgba(67, 56, 202, 0.08);
            color: var(--primary);
            font-weight: 700;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 4px 10px;
            border-radius: 4px;
            margin-bottom: 8px;
        }
        .company-meta p {
            color: var(--slate-600);
            font-size: 11px;
            max-width: 380px;
            line-height: 1.4;
        }
        .qr-meta {
            text-align: right;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
        }
        .qr-box {
            width: 110px;
            height: 110px;
            border: 1px solid var(--slate-200);
            border-radius: 6px;
            padding: 4px;
            background: #fff;
            margin-bottom: 6px;
        }
        .qr-box img {
            width: 100%;
            height: 100%;
            display: block;
        }
        .qr-caption {
            font-size: 9px;
            text-transform: uppercase;
            font-weight: 600;
            color: var(--slate-600);
            letter-spacing: 0.05em;
        }

        /* 2-Column Details Grid */
        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        .info-card {
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            border-radius: 6px;
            padding: 16px;
        }
        .info-card h4 {
            font-family: 'Outfit', sans-serif;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--primary);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 4px 0;
            border-bottom: 1px dashed #e2e8f0;
            font-size: 12px;
        }
        .info-row:last-child {
            border-bottom: none;
        }
        .info-label {
            color: var(--slate-600);
            font-weight: 500;
        }
        .info-val {
            font-weight: 600;
            color: var(--slate-800);
            text-align: right;
        }

        /* Section Blocks */
        .section-block {
            margin-bottom: 20px;
        }
        .section-title {
            font-family: 'Outfit', sans-serif;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--slate-800);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .content-box {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: 6px;
            padding: 12px 16px;
            font-size: 12px;
            color: var(--slate-800);
            line-height: 1.5;
        }

        /* Quotation / Parts Table */
        .parts-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        .parts-table th {
            background: var(--slate-50);
            color: var(--slate-600);
            font-weight: 600;
            text-align: left;
            padding: 8px 12px;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-bottom: 1px solid var(--slate-200);
        }
        .parts-table td {
            padding: 10px 12px;
            border-bottom: 1px solid var(--slate-200);
            font-size: 12px;
        }
        .text-right {
            text-align: right;
        }
        .total-summary {
            margin-top: 12px;
            display: flex;
            justify-content: flex-end;
        }
        .total-table {
            width: 280px;
            border-collapse: collapse;
            font-size: 12px;
        }
        .total-table td {
            padding: 4px 8px;
        }
        .total-highlight {
            font-weight: 800;
            font-size: 14px;
            color: var(--primary-dark);
            border-top: 2px solid var(--primary);
        }

        /* Signatures Block */
        .signature-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 20px;
            margin-top: 36px;
            padding-top: 20px;
            border-top: 1px dashed var(--slate-200);
        }
        .signature-box {
            text-align: center;
        }
        .sig-line {
            height: 48px;
            border-bottom: 1px solid var(--slate-800);
            margin-bottom: 6px;
        }
        .sig-label {
            font-weight: 700;
            font-size: 11px;
            color: var(--slate-800);
            text-transform: uppercase;
        }
        .sig-caption {
            font-size: 10px;
            color: var(--slate-600);
        }

        /* Terms & Footer */
        .terms-note {
            margin-top: 28px;
            padding: 12px;
            background: var(--slate-50);
            border-left: 3px solid var(--primary);
            border-radius: 4px;
            font-size: 10px;
            color: var(--slate-600);
            line-height: 1.4;
        }
        .footer-watermark {
            margin-top: 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 10px;
            color: var(--slate-600);
            font-family: monospace;
        }

        /* Print Media Styles */
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .action-bar {
                display: none !important;
            }
            .pass-container {
                box-shadow: none;
                border: none;
                padding: 0;
                max-width: 100%;
            }
        }
    </style>
</head>
<body>

    <!-- Action Toolbar (Hidden when printing) -->
    <div class="action-bar">
        <a href="javascript:window.close();" class="btn-action btn-back">
            <i class="ri-arrow-left-line"></i> Close Window
        </a>
        <button onclick="window.print();" class="btn-action btn-print">
            <i class="ri-printer-line"></i> Print / Save as PDF
        </button>
    </div>

    <!-- Printable Container -->
    <div class="pass-container">
        
        <!-- Header -->
        <div class="header-wrap">
            <div class="company-meta">
                <span class="doc-badge"><i class="ri-shield-check-fill me-1"></i> Official Material Gate Pass & Service Challan</span>
                <h2><?php echo htmlspecialchars($co['name']); ?></h2>
                <p><?php echo htmlspecialchars($co['address']); ?></p>
                <p>Phone: <strong><?php echo htmlspecialchars($co['mobile']); ?></strong> &bull; Email: <strong><?php echo htmlspecialchars($co['email']); ?></strong></p>
            </div>
            <div class="qr-meta">
                <div class="qr-box">
                    <img src="<?php echo htmlspecialchars($v['qr_code_url']); ?>" alt="Scan to Verify">
                </div>
                <span class="qr-caption">Scan to Verify Genuine</span>
                <span style="font-size: 9px; font-family: monospace; color: #64748b;"><?php echo htmlspecialchars($t['ticket_id']); ?></span>
            </div>
        </div>

        <!-- 2-Column Info Grid -->
        <div class="details-grid">
            <!-- Customer Information -->
            <div class="info-card">
                <h4><i class="ri-user-3-line"></i> Customer Details</h4>
                <div class="info-row">
                    <span class="info-label">Customer Name:</span>
                    <span class="info-val"><?php echo htmlspecialchars($c['name']); ?></span>
                </div>
                <?php if (!empty($c['company_name'])) { ?>
                <div class="info-row">
                    <span class="info-label">Organization:</span>
                    <span class="info-val"><?php echo htmlspecialchars($c['company_name']); ?></span>
                </div>
                <?php } ?>
                <div class="info-row">
                    <span class="info-label">Contact Mobile:</span>
                    <span class="info-val"><?php echo htmlspecialchars($c['mobile']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Email ID:</span>
                    <span class="info-val"><?php echo htmlspecialchars($c['email']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Location / Address:</span>
                    <span class="info-val"><?php echo htmlspecialchars(!empty($c['address']) ? $c['address'] : 'On-Site Pickup'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Contract / Warranty:</span>
                    <span class="info-val">
                        <?php if (!empty($c['is_amc'])) { ?>
                            <span style="color:#16a34a; font-weight:700;"><i class="ri-shield-check-fill"></i> AMC Covered (<?php echo htmlspecialchars($c['amc']); ?>)</span>
                        <?php } else { ?>
                            <span style="color:#64748b;">Standard (Non-AMC)</span>
                        <?php } ?>
                    </span>
                </div>
            </div>

            <!-- Hardware & Ticket Metadata -->
            <div class="info-card">
                <h4><i class="ri-computer-line"></i> Hardware & Service Info</h4>
                <div class="info-row">
                    <span class="info-label">Ticket ID / Job No:</span>
                    <span class="info-val" style="color: var(--primary);"><?php echo htmlspecialchars($t['ticket_id']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Current Call Stage:</span>
                    <span class="info-val">
                        <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background-color:<?php echo htmlspecialchars($t['call_type']['color']); ?>; margin-right:4px;"></span>
                        <?php echo htmlspecialchars($t['call_type']['name']); ?>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Device Brand / Model:</span>
                    <span class="info-val"><?php echo htmlspecialchars($t['device']['brand'] . ' ' . $t['device']['model']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Device Serial No (S/N):</span>
                    <span class="info-val" style="font-family: monospace;"><?php echo htmlspecialchars($t['device']['serial']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Assigned Engineer:</span>
                    <span class="info-val"><?php echo htmlspecialchars(!empty($eng['name']) ? $eng['name'] : 'Lead Desk Manager'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Date Inward / Opened:</span>
                    <span class="info-val"><?php echo htmlspecialchars(date('d M Y, h:i A', strtotime($t['created_at']))); ?></span>
                </div>
            </div>
        </div>

        <!-- Problem Reported -->
        <div class="section-block">
            <div class="section-title"><i class="ri-error-warning-line text-warning"></i> Customer Reported Issue</div>
            <div class="content-box">
                <?php echo nl2br(htmlspecialchars($rep['problem'])); ?>
            </div>
        </div>

        <!-- Diagnostic Assessment (If recorded) -->
        <?php if (!empty($d)) { ?>
        <div class="section-block">
            <div class="section-title"><i class="ri-stethoscope-line text-primary"></i> Technical Diagnostic Report</div>
            <div class="content-box" style="background: rgba(67, 56, 202, 0.02);">
                <div style="margin-bottom: 6px;">
                    <strong>Technical Observation:</strong> <?php echo nl2br(htmlspecialchars($d['diagnosis_notes'])); ?>
                </div>
                <?php if (!empty($d['parts_description'])) { ?>
                <div style="font-size: 11px; color: var(--slate-600);">
                    <i class="ri-cpu-line me-1"></i><strong>Parts Flagged for Replacement:</strong> <?php echo htmlspecialchars($d['parts_description']); ?>
                </div>
                <?php } ?>
            </div>
        </div>
        <?php } ?>

        <!-- Work Orders & Spare Parts Replaced Table -->
        <div class="section-block">
            <div class="section-title"><i class="ri-tools-line text-primary"></i> Spare Parts & Material Movement Challan</div>
            <table class="parts-table">
                <thead>
                    <tr>
                        <th style="width: 50px;">S.No</th>
                        <th>Material / Spare Parts Description</th>
                        <th>Authorized Lab</th>
                        <th class="text-right">Parts (₹)</th>
                        <th class="text-right">Labor (₹)</th>
                        <th class="text-right">Total (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($q)) { 
                        $idx = 1;
                        foreach ($q as $p) {
                    ?>
                    <tr>
                        <td><?php echo $idx++; ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars(!empty($p['spare_parts_detail']) ? $p['spare_parts_detail'] : 'Standard Hardware Service'); ?></strong>
                            <?php if (!empty($p['vendor_remark'])) { ?>
                                <div style="font-size: 11px; color: var(--slate-600);"><?php echo htmlspecialchars($p['vendor_remark']); ?></div>
                            <?php } ?>
                        </td>
                        <td><?php echo htmlspecialchars($p['vendor_name']); ?></td>
                        <td class="text-right">₹<?php echo number_format($p['parts_cost'], 2); ?></td>
                        <td class="text-right">₹<?php echo number_format($p['labor_cost'], 2); ?></td>
                        <td class="text-right" style="font-weight: 700;">₹<?php echo number_format($p['total_amount'], 2); ?></td>
                    </tr>
                    <?php } 
                    } else { ?>
                    <tr>
                        <td>1</td>
                        <td>Standard Hardware Diagnostic & On-Site Inspection</td>
                        <td>DIS In-House Operations</td>
                        <td class="text-right">₹0.00</td>
                        <td class="text-right">₹0.00</td>
                        <td class="text-right" style="font-weight: 700;">₹0.00</td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>

            <!-- Billing & Payment Status Summary -->
            <div class="total-summary">
                <table class="total-table">
                    <tr>
                        <td class="info-label">Parts Subtotal:</td>
                        <td class="text-right font-semibold">₹<?php echo number_format($b['parts_cost'], 2); ?></td>
                    </tr>
                    <tr>
                        <td class="info-label">Service / Labor:</td>
                        <td class="text-right font-semibold">₹<?php echo number_format($b['labor_cost'], 2); ?></td>
                    </tr>
                    <?php if ($b['tax_amount'] > 0) { ?>
                    <tr>
                        <td class="info-label">GST / Tax Amount:</td>
                        <td class="text-right font-semibold">₹<?php echo number_format($b['tax_amount'], 2); ?></td>
                    </tr>
                    <?php } ?>
                    <tr class="total-highlight">
                        <td>Net Amount:</td>
                        <td class="text-right">₹<?php echo number_format($b['grand_total'], 2); ?></td>
                    </tr>
                    <tr>
                        <td class="info-label">Payment Status:</td>
                        <td class="text-right">
                            <?php if ($b['payment_status'] === 'PAID') { ?>
                                <span style="color: #16a34a; font-weight: 700;"><i class="ri-checkbox-circle-fill"></i> PAID</span>
                                <?php if (!empty($b['payment_txn_id'])) { ?>
                                    <div style="font-size: 9px; font-family: monospace; color: #64748b;">Ref: <?php echo htmlspecialchars($b['payment_txn_id']); ?></div>
                                <?php } ?>
                            <?php } else { ?>
                                <span style="color: #ca8a04; font-weight: 700;"><i class="ri-time-line"></i> UNPAID / POST-SERVICE</span>
                            <?php } ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- 3 Signatures: Customer, Engineer, Gate Security -->
        <div class="signature-grid">
            <div class="signature-box">
                <div class="sig-line"></div>
                <div class="sig-label">Customer Signature</div>
                <div class="sig-caption">Received Hardware in Satisfactory Condition</div>
            </div>
            <div class="signature-box">
                <div class="sig-line"></div>
                <div class="sig-label">Field Engineer</div>
                <div class="sig-caption"><?php echo htmlspecialchars(!empty($eng['name']) ? $eng['name'] : 'Lead Engineer'); ?></div>
            </div>
            <div class="signature-box">
                <div class="sig-line"></div>
                <div class="sig-label">Security / Gate Pass Clearance</div>
                <div class="sig-caption">Authorized Outward Material Movement</div>
            </div>
        </div>

        <!-- Terms & Conditions Clause -->
        <div class="terms-note">
            <strong>Warranty & Gate Pass Invariants:</strong>
            All replaced hardware spare parts carry a standard 30-day functional warranty from date of closure. Physical damage, water ingress, or unauthorized tamper voids all warranties. This material gate pass must be retained by security and presented during machine handover.
        </div>

        <!-- Footer Watermark & Universal ARN -->
        <div class="footer-watermark">
            <span>UNIVERSAL ARN: <strong><?php echo htmlspecialchars($t['arn']); ?></strong></span>
            <span>DIS-TICKET SECURE OPERATIONS DESK &bull; PRINTED: <?php echo date('d-M-Y H:i:s'); ?></span>
        </div>

    </div>

</body>
</html>
