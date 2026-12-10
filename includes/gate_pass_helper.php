<?php
/**
 * DIS-Ticket Field Service Management (FSM)
 * Digital Work Order & Material Gate Pass Data Generator
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (!function_exists('get_ticket_gate_pass_data')) {
    function get_ticket_gate_pass_data(mysqli $con, string|int $ticket_identifier): ?array {
        $id_str = trim((string)$ticket_identifier);
        if (empty($id_str)) {
            return null;
        }

        // 1. Resolve Ticket by ARN, ticket_id, or numeric sno
        if (str_starts_with($id_str, 'arn:disticket:ticket:')) {
            $stmt = $con->prepare("
                SELECT t.*, 
                       u.fname AS u_fname, u.lname AS u_lname, u.email AS u_email, u.mobile AS u_mobile, u.company_name AS u_company, u.address AS u_address, u.amc AS u_amc,
                       m.fname AS m_fname, m.lname AS m_lname, m.email AS m_email, m.mobile AS m_mobile,
                       ct.name AS call_type_name, ct.color AS call_type_color, ct.icon AS call_type_icon,
                       tm.name AS team_name
                FROM ticket t
                LEFT JOIN `user` u ON t.user_id = u.sno
                LEFT JOIN `manager` m ON t.assigned_id = m.sno
                LEFT JOIN call_type ct ON t.call_type_id = ct.id
                LEFT JOIN team tm ON t.team_id = tm.id
                WHERE t.arn = ?
                LIMIT 1
            ");
            $stmt->bind_param("s", $id_str);
        } elseif (ctype_digit($id_str)) {
            $sno = (int)$id_str;
            $stmt = $con->prepare("
                SELECT t.*, 
                       u.fname AS u_fname, u.lname AS u_lname, u.email AS u_email, u.mobile AS u_mobile, u.company_name AS u_company, u.address AS u_address, u.amc AS u_amc,
                       m.fname AS m_fname, m.lname AS m_lname, m.email AS m_email, m.mobile AS m_mobile,
                       ct.name AS call_type_name, ct.color AS call_type_color, ct.icon AS call_type_icon,
                       tm.name AS team_name
                FROM ticket t
                LEFT JOIN `user` u ON t.user_id = u.sno
                LEFT JOIN `manager` m ON t.assigned_id = m.sno
                LEFT JOIN call_type ct ON t.call_type_id = ct.id
                LEFT JOIN team tm ON t.team_id = tm.id
                WHERE t.sno = ? OR t.ticket_id = ?
                LIMIT 1
            ");
            $stmt->bind_param("is", $sno, $id_str);
        } else {
            $stmt = $con->prepare("
                SELECT t.*, 
                       u.fname AS u_fname, u.lname AS u_lname, u.email AS u_email, u.mobile AS u_mobile, u.company_name AS u_company, u.address AS u_address, u.amc AS u_amc,
                       m.fname AS m_fname, m.lname AS m_lname, m.email AS m_email, m.mobile AS m_mobile,
                       ct.name AS call_type_name, ct.color AS call_type_color, ct.icon AS call_type_icon,
                       tm.name AS team_name
                FROM ticket t
                LEFT JOIN `user` u ON t.user_id = u.sno
                LEFT JOIN `manager` m ON t.assigned_id = m.sno
                LEFT JOIN call_type ct ON t.call_type_id = ct.id
                LEFT JOIN team tm ON t.team_id = tm.id
                WHERE t.ticket_id = ?
                LIMIT 1
            ");
            $stmt->bind_param("s", $id_str);
        }

        $stmt->execute();
        $ticket_row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$ticket_row) {
            return null;
        }

        $t_sno = (int)$ticket_row['sno'];
        $t_id  = $ticket_row['ticket_id'];

        // Ensure canonical ticket ARN is stamped
        $ticket_arn = $ticket_row['arn'] ?? '';
        if (empty($ticket_arn) && function_exists('ensure_entity_arn')) {
            $ticket_arn = ensure_entity_arn($con, 'ticket', $t_sno, [
                'name'    => trim(($ticket_row['u_fname'] ?? '') . ' ' . ($ticket_row['u_lname'] ?? '')),
                'user_id' => (int)$ticket_row['user_id']
            ]);
        }

        // 2. Fetch Initial Problem Reported (First chat message)
        $h_stmt = $con->prepare("SELECT message, date_time FROM ticket_history WHERE ticket_id = ? ORDER BY sno ASC LIMIT 1");
        $h_stmt->bind_param("s", $t_id);
        $h_stmt->execute();
        $h_row = $h_stmt->get_result()->fetch_assoc();
        $h_stmt->close();
        $initial_problem = $h_row['message'] ?? 'Hardware service / inspection requested.';
        $reported_at     = $h_row['date_time'] ?? $ticket_row['date'];

        // 3. Fetch On-Site Diagnosis & Evidence Photos
        $d_stmt = $con->prepare("
            SELECT d.*, m.fname AS diag_m_fname, m.lname AS diag_m_lname
            FROM diagnosis d
            LEFT JOIN manager m ON d.diagnosed_by = m.sno
            WHERE d.ticket_id = ?
            ORDER BY d.id DESC LIMIT 1
        ");
        $d_stmt->bind_param("s", $t_id);
        $d_stmt->execute();
        $diag_row = $d_stmt->get_result()->fetch_assoc();
        $d_stmt->close();

        $diagnosis_data = null;
        $diagnosis_photos = [];

        if ($diag_row) {
            $diag_id = (int)$diag_row['id'];
            $diagnosis_data = [
                'id'                => $diag_id,
                'arn'               => $diag_row['arn'] ?? '',
                'engineer_name'     => trim(($diag_row['diag_m_fname'] ?? '') . ' ' . ($diag_row['diag_m_lname'] ?? '')),
                'error_description' => $diag_row['error_description'] ?? '',
                'diagnosis_notes'   => $diag_row['diagnosis_notes'] ?? '',
                'parts_required'    => ((int)($diag_row['parts_required'] ?? 0) === 1),
                'parts_description' => $diag_row['parts_description'] ?? '',
                'estimated_cost'    => (float)($diag_row['estimated_cost'] ?? 0.0),
                'status'            => $diag_row['status'] ?? 'diagnosed',
                'diagnosed_at'      => $diag_row['diagnosed_at'] ?? ''
            ];

            // Fetch attached evidence photos
            $dp_stmt = $con->prepare("SELECT id, arn, file_name, original_name, file_type, uploaded_at FROM diagnosis_photo WHERE diagnosis_id = ?");
            if ($dp_stmt) {
                $dp_stmt->bind_param("i", $diag_id);
                $dp_stmt->execute();
                $dp_res = $dp_stmt->get_result();
                while ($p = $dp_res->fetch_assoc()) {
                    $diagnosis_photos[] = [
                        'id'            => (int)$p['id'],
                        'arn'           => $p['arn'],
                        'file_name'     => $p['file_name'],
                        'original_name' => $p['original_name'],
                        'file_type'     => $p['file_type'],
                        'uploaded_at'   => $p['uploaded_at']
                    ];
                }
                $dp_stmt->close();
            }
        }

        // 4. Fetch Hardware Work Orders & Quotations (ticket_problem)
        $q_stmt = $con->prepare("
            SELECT tp.*, m.fname AS mgr_fname, m.lname AS mgr_lname
            FROM ticket_problem tp
            LEFT JOIN manager m ON tp.user_id = m.sno
            WHERE tp.ticket_id = ?
            ORDER BY tp.sno DESC
        ");
        $q_stmt->bind_param("s", $t_id);
        $q_stmt->execute();
        $q_res = $q_stmt->get_result();

        $quotations = [];
        $total_parts_cost = 0.0;
        $total_labor_cost = 0.0;
        $total_tax_amount = 0.0;
        $grand_total      = 0.0;
        $payment_status   = 'UNPAID';
        $payment_txn_id   = '';
        $payment_date     = '';

        while ($q = $q_res->fetch_assoc()) {
            $p_cost = (float)($q['parts_cost'] ?? 0.0);
            $l_cost = (float)($q['labor_cost'] ?? 0.0);
            $t_cost = (float)($q['tax_amount'] ?? 0.0);
            $tot    = (float)($q['total_amount'] ?? 0.0);

            $total_parts_cost += $p_cost;
            $total_labor_cost += $l_cost;
            $total_tax_amount += $t_cost;
            $grand_total      += $tot;

            if (($q['payment_status'] ?? '') === 'PAID') {
                $payment_status = 'PAID';
                $payment_txn_id = $q['payment_txn_id'] ?? '';
                $payment_date   = $q['payment_date'] ?? '';
            }

            $quotations[] = [
                'id'                 => (int)$q['sno'],
                'arn'                => $q['arn'] ?? '',
                'vendor_name'        => $q['vendor_name'] ?? 'In-House Hardware Lab',
                'problem'            => $q['problem'] ?? '',
                'vendor_remark'      => $q['vendor_remark'] ?? '',
                'spare_parts_detail' => $q['spare_parts_detail'] ?? '',
                'parts_cost'         => $p_cost,
                'labor_cost'         => $l_cost,
                'tax_amount'         => $t_cost,
                'total_amount'       => $tot,
                'payment_status'     => $q['payment_status'] ?? 'UNPAID',
                'payment_txn_id'     => $q['payment_txn_id'] ?? '',
                'payment_date'       => $q['payment_date'] ?? ''
            ];
        }
        $q_stmt->close();

        // 5. Fetch Service Desk Corporate Details from Admin
        $adm_q = mysqli_query($con, "SELECT name, email, mobile, address, site_url FROM `admin` WHERE status = 0 LIMIT 1");
        $adm_row = mysqli_fetch_assoc($adm_q);

        $company = [
            'name'     => !empty($adm_row['name']) ? $adm_row['name'] : 'DIS-Ticket Enterprise Operations Desk',
            'email'    => !empty($adm_row['email']) ? $adm_row['email'] : 'support@disjaipur.com',
            'mobile'   => !empty($adm_row['mobile']) ? $adm_row['mobile'] : '+91 141 2780000',
            'address'  => !empty($adm_row['address']) ? $adm_row['address'] : 'Plot No. 12, Corporate Tower, Malviya Industrial Area, Jaipur - 302017, Rajasthan',
            'site_url' => !empty($adm_row['site_url']) ? $adm_row['site_url'] : 'https://support.disjaipur.com'
        ];

        // 6. Generate Verification QR Data
        $verification_url = rtrim($company['site_url'], '/') . "/verify?arn=" . urlencode($ticket_arn);
        $qr_image_url = "https://api.qrserver.com/v1/create-qr-code/?size=160x160&margin=2&data=" . urlencode($verification_url);

        return [
            'ticket' => [
                'sno'           => $t_sno,
                'arn'           => $ticket_arn,
                'ticket_id'     => $t_id,
                'created_at'    => $ticket_row['date'],
                'status'        => (int)$ticket_row['status'],
                'status_label'  => ((int)$ticket_row['status'] === 2 ? 'Closed / Resolved' : ((int)$ticket_row['status'] === 1 ? 'In Progress' : 'Open')),
                'priority'      => $ticket_row['priority'] ?? 'NORMAL',
                'call_type'     => [
                    'id'    => (int)($ticket_row['call_type_id'] ?? 1),
                    'name'  => $ticket_row['call_type_name'] ?? 'Fresh New Call',
                    'color' => $ticket_row['call_type_color'] ?? '#3b82f6',
                    'icon'  => $ticket_row['call_type_icon'] ?? 'ri-phone-line'
                ],
                'device'        => [
                    'brand'  => !empty($ticket_row['device_brand']) ? $ticket_row['device_brand'] : 'N/A',
                    'model'  => !empty($ticket_row['device_model']) ? $ticket_row['device_model'] : 'N/A',
                    'serial' => !empty($ticket_row['device_serial']) ? $ticket_row['device_serial'] : 'N/A'
                ],
                'closed_at'     => $ticket_row['closed_at'],
                'csat_rating'   => $ticket_row['csat_rating'],
                'csat_feedback' => $ticket_row['csat_feedback']
            ],
            'customer' => [
                'id'           => (int)$ticket_row['user_id'],
                'name'         => trim(($ticket_row['u_fname'] ?? '') . ' ' . ($ticket_row['u_lname'] ?? '')),
                'email'        => $ticket_row['u_email'] ?? '',
                'mobile'       => $ticket_row['u_mobile'] ?? '',
                'company_name' => $ticket_row['u_company'] ?? '',
                'address'      => $ticket_row['u_address'] ?? '',
                'amc'          => $ticket_row['u_amc'] ?? '',
                'is_amc'       => !empty($ticket_row['u_amc']) && strcasecmp(trim($ticket_row['u_amc']), 'none') !== 0 && $ticket_row['u_amc'] !== '0'
            ],
            'assigned_technician' => [
                'id'        => (int)$ticket_row['assigned_id'],
                'name'      => trim(($ticket_row['m_fname'] ?? '') . ' ' . ($ticket_row['m_lname'] ?? '')),
                'email'     => $ticket_row['m_email'] ?? '',
                'mobile'    => $ticket_row['m_mobile'] ?? '',
                'team_name' => $ticket_row['team_name'] ?? 'Field Engineering Squad'
            ],
            'reported_issue' => [
                'problem'     => $initial_problem,
                'reported_at' => $reported_at
            ],
            'diagnosis'        => $diagnosis_data,
            'diagnosis_photos' => $diagnosis_photos,
            'quotations'       => $quotations,
            'billing'          => [
                'parts_cost'     => $total_parts_cost,
                'labor_cost'     => $total_labor_cost,
                'tax_amount'     => $total_tax_amount,
                'grand_total'    => $grand_total,
                'payment_status' => $payment_status,
                'payment_txn_id' => $payment_txn_id,
                'payment_date'   => $payment_date
            ],
            'company'          => $company,
            'verification'     => [
                'arn'          => $ticket_arn,
                'verify_url'   => $verification_url,
                'qr_code_url'  => $qr_image_url
            ]
        ];
    }
}
