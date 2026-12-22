<?php
/**
 * POST /api/v1/diagnosis/create.php
 * Submits hardware diagnosis, multi-file evidence photos, and routes ticket outcome.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['manager', 'admin']);

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}

if ($actor['role'] === 'manager') {
    $can = !empty($actor['permissions']['can_diagnose'])
        || (int)$ticket['assigned_id'] === $actor['user_id']
        || (int)($ticket['engineer_id'] ?? 0) === $actor['user_id'];
    if (!$can) {
        api_error('Forbidden: missing diagnosis permission or assignment.', 403);
    }
}

if ($replay = api_sync_check_replay($con, $actor['role'], $actor['user_id'])) {
    api_ok($replay, 'Diagnosis submitted (idempotent replay).');
}

$diagnosis_notes = api_str('diagnosis_notes');
if ($diagnosis_notes === '') {
    api_error('diagnosis_notes is required.', 422);
}

$error_desc = api_str('error_description');
$resolution_notes = api_str('resolution_notes');
$outcome = strtolower(api_str('outcome', 'resolved')); // resolved | parts_required | escalated
if (!in_array($outcome, ['resolved', 'parts_required', 'escalated'], true)) {
    $outcome = 'resolved';
}
$parts_required = ($outcome === 'parts_required') ? 1 : 0;
$parts_desc = api_str('parts_description');
$estimated_cost = api_float('estimated_cost', 0.0);
$vendor_id = api_int('vendor_id', 0);
$hardware_category = api_str('hardware_category', 'Other');
$allowed_hw = ['RAM', 'SSD', 'CCTV', 'Laptop', 'Keyboard', 'Mouse', 'Stand', 'Other'];
if (!in_array($hardware_category, $allowed_hw, true)) {
    $hardware_category = 'Other';
}

$diag_status = ($outcome === 'resolved') ? 'resolved' : (($outcome === 'escalated') ? 'escalated' : 'diagnosed');
$tid = $ticket['ticket_id'];
$t_sno = (int)$ticket['sno'];
$uid = $actor['user_id'];

$diag_dir = api_root_img_dir('diagnosis');
$uploaded_photos = [];
if (!empty($_FILES['evidence_files']['name'])) {
    $names = (array)$_FILES['evidence_files']['name'];
    $tmps = (array)$_FILES['evidence_files']['tmp_name'];
    $errs = (array)$_FILES['evidence_files']['error'];
    $sizes = (array)$_FILES['evidence_files']['size'];
    $types = (array)$_FILES['evidence_files']['type'];

    for ($i = 0, $n = count($names); $i < $n; $i++) {
        if (empty($names[$i])) {
            continue;
        }
        $single = [
            'name'     => $names[$i],
            'type'     => $types[$i] ?? '',
            'tmp_name' => $tmps[$i] ?? '',
            'error'    => $errs[$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $sizes[$i] ?? 0,
        ];
        $res = upload_diagnosis_evidence($single, $diag_dir);
        if (isset($res['error'])) {
            api_error($res['error'], 422);
        }
        $uploaded_photos[] = $res;
    }
}

$con->begin_transaction();
try {
    $ins = $con->prepare("
        INSERT INTO diagnosis (ticket_id, diagnosed_by, hardware_category, diagnosis_notes, error_description, resolution_notes, parts_required, parts_description, estimated_cost, status, diagnosed_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $ins->bind_param('sissssisds', $tid, $uid, $hardware_category, $diagnosis_notes, $error_desc, $resolution_notes, $parts_required, $parts_desc, $estimated_cost, $diag_status);
    $ins->execute();
    $diag_id = (int)$con->insert_id;
    $ins->close();
    $diag_arn = ensure_entity_arn($con, 'diagnosis', $diag_id, ['ticket_id' => $tid]);

    foreach ($uploaded_photos as $ph) {
        $ps = $con->prepare("INSERT INTO diagnosis_photo (diagnosis_id, file_name, original_name, file_type, uploaded_at) VALUES (?, ?, ?, ?, NOW())");
        $ps->bind_param('isss', $diag_id, $ph['filename'], $ph['original_name'], $ph['file_type']);
        $ps->execute();
        $ph_id = (int)$con->insert_id;
        $ps->close();
        ensure_entity_arn($con, 'diagnosis_photo', $ph_id);
    }

    if ($outcome === 'resolved') {
        $tu = $con->prepare("UPDATE ticket SET call_type_id = 8, status = 2, engineer_id = ?, diagnosed_at = NOW(), closed_at = NOW(), updated_at = NOW() WHERE sno = ?");
        $tu->bind_param('ii', $uid, $t_sno);
        $tu->execute();
        $tu->close();
        $log_msg = "Diagnosis completed (Resolved): {$diagnosis_notes}";
    } elseif ($outcome === 'parts_required') {
        $tu = $con->prepare("UPDATE ticket SET call_type_id = 5, status = 1, engineer_id = ?, diagnosed_at = NOW(), updated_at = NOW() WHERE sno = ?");
        $tu->bind_param('ii', $uid, $t_sno);
        $tu->execute();
        $tu->close();
        $log_msg = "Diagnosis completed (Parts Required): {$diagnosis_notes}";

        if ($vendor_id > 0) {
            $vs = $con->prepare("SELECT name FROM `admin` WHERE sno = ? AND status = 1 LIMIT 1");
            $vs->bind_param('i', $vendor_id);
            $vs->execute();
            $vrow = $vs->get_result()->fetch_assoc();
            $vs->close();
            $vname = $vrow['name'] ?? 'Vendor';
            $prob_txt = $parts_desc !== '' ? $parts_desc : $diagnosis_notes;
            $ut = $actor['user_type'];
            $pr = $con->prepare("
                INSERT INTO ticket_problem (user_type, user_id, ticket_id, problem, vendor_id, vendor_name, spare_parts_detail, parts_cost, total_amount, vendor_status, admin_status, level1_manager_approval, level2_client_approval, payment_status, date_time)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, 0, 'UNPAID', NOW())
            ");
            $pr->bind_param('sississdd', $ut, $uid, $tid, $prob_txt, $vendor_id, $vname, $parts_desc, $estimated_cost, $estimated_cost);
            $pr->execute();
            $prob_id = (int)$con->insert_id;
            $pr->close();
            ensure_entity_arn($con, 'ticket_problem', $prob_id, ['vendor_name' => $vname]);
            addNotification($con, 'Vendor', $vendor_id, 'New Parts Request', "Parts request for ticket {$tid}.", 'order_request.php');
        }
    } else {
        $tu = $con->prepare("UPDATE ticket SET engineer_id = ?, diagnosed_at = NOW(), updated_at = NOW() WHERE sno = ?");
        $tu->bind_param('ii', $uid, $t_sno);
        $tu->execute();
        $tu->close();
        $log_msg = "Diagnosis completed (Escalated): {$diagnosis_notes}";
    }

    $dt = date('d-m-Y-H-i');
    $ut = $actor['user_type'];
    $hs = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
    $hs->bind_param('sisss', $ut, $uid, $tid, $log_msg, $dt);
    $hs->execute();
    $hsno = (int)$con->insert_id;
    $hs->close();
    ensure_entity_arn($con, 'ticket_history', $hsno);

    if ($actor['role'] === 'manager') {
        $pts = 10;
        $rdesc = "On-site diagnosis ({$hardware_category}) for ticket {$tid}";
        $rw = $con->prepare("INSERT INTO `manager_rewards_log` (manager_id, ticket_id, event_type, points, description, status, created_at) VALUES (?, ?, 'diagnosis_submit', ?, ?, 'approved', NOW())");
        if ($rw) {
            $rw->bind_param('isis', $uid, $tid, $pts, $rdesc);
            $rw->execute();
            $rw->close();
        }
    }

    $con->commit();
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

$link = "ticket_history.php?ticket_id=" . urlencode($tid);
addNotification($con, 'User', (int)$ticket['user_id'], 'Diagnosis Update', "Hardware diagnosis updated for ticket {$tid}.", $link);

$resp = [
    'diagnosis_id' => $diag_id,
    'arn'          => $diag_arn,
    'ticket_id'    => $tid,
    'status'       => $diag_status,
    'photos_count' => count($uploaded_photos),
];
api_sync_record($con, $actor['role'], $actor['user_id'], 'diagnosis/create', $resp);
api_created($resp, 'Diagnosis recorded successfully.');
