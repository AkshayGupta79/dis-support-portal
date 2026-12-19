<?php
include('header.php');
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

$f_role = trim((string)($_GET['actor_role'] ?? ''));
$f_actor = trim((string)($_GET['actor_id'] ?? ''));
$f_action = trim((string)($_GET['action'] ?? ''));
$f_from = trim((string)($_GET['date_from'] ?? ''));
$f_to = trim((string)($_GET['date_to'] ?? ''));

$where = [];
$types = '';
$params = [];

if ($f_role !== '') {
    $where[] = "actor_role = ?";
    $types .= 's';
    $params[] = $f_role;
}
if ($f_actor !== '' && ctype_digit($f_actor)) {
    $where[] = "actor_id = ?";
    $types .= 'i';
    $params[] = (int)$f_actor;
}
if ($f_action !== '') {
    $where[] = "action LIKE ?";
    $types .= 's';
    $params[] = '%' . $f_action . '%';
}
if ($f_from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_from)) {
    $where[] = "DATE(created_at) >= ?";
    $types .= 's';
    $params[] = $f_from;
}
if ($f_to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_to)) {
    $where[] = "DATE(created_at) <= ?";
    $types .= 's';
    $params[] = $f_to;
}

$sql = "SELECT * FROM `activity_logs`";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY id DESC LIMIT 250";

$logs = [];
$stmt = $con->prepare($sql);
if ($stmt) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $logs[] = $r;
    }
    $stmt->close();
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="mb-1 fw-bold">Global Immutable Activity Log</h4>
            <p class="text-muted mb-0 fs-13">Append-only audit trail across Admin, Manager, Vendor, and User panels (Admin-only, read-only).</p>
        </div>
        <span class="badge bg-dark-subtle text-dark fs-12 py-2 px-3"><i class="ri-lock-2-line me-1"></i> Immutable Audit Log</span>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label fs-12">Actor Role</label>
                    <select name="actor_role" class="form-select form-select-sm">
                        <option value="">All Roles</option>
                        <?php foreach (['Admin', 'Manager', 'Vendor', 'User', 'System'] as $rl): ?>
                            <option value="<?php echo $rl; ?>" <?php echo $f_role === $rl ? 'selected' : ''; ?>><?php echo $rl; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fs-12">Actor ID</label>
                    <input type="text" name="actor_id" class="form-control form-control-sm" value="<?php echo htmlspecialchars($f_actor, ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. 1">
                </div>
                <div class="col-md-3">
                    <label class="form-label fs-12">Action</label>
                    <input type="text" name="action" class="form-control form-control-sm" value="<?php echo htmlspecialchars($f_action, ENT_QUOTES, 'UTF-8'); ?>" placeholder="login, rbac, amc, ticket...">
                </div>
                <div class="col-md-2">
                    <label class="form-label fs-12">From Date</label>
                    <input type="date" name="date_from" class="form-control form-control-sm" value="<?php echo htmlspecialchars($f_from, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label fs-12">To Date</label>
                    <input type="date" name="date_to" class="form-control form-control-sm" value="<?php echo htmlspecialchars($f_to, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm w-100">Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-striped align-middle fs-12">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Timestamp</th>
                            <th>Role</th>
                            <th>Actor ID</th>
                            <th>Action</th>
                            <th>Entity</th>
                            <th>Old / New Data</th>
                            <th>IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No activity logs recorded for the selected filters.</td></tr>
                        <?php else: foreach ($logs as $l): ?>
                            <tr>
                                <td><?php echo (int)$l['id']; ?></td>
                                <td class="text-nowrap"><?php echo htmlspecialchars($l['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><span class="badge bg-primary-subtle text-primary"><?php echo htmlspecialchars($l['actor_role'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td><?php echo (int)$l['actor_id']; ?></td>
                                <td><code><?php echo htmlspecialchars($l['action'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                <td><?php echo htmlspecialchars(trim($l['entity_type'] . ($l['entity_id'] !== '' ? ' #' . $l['entity_id'] : '')), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td style="max-width:320px; word-break:break-word;">
                                    <?php if (!empty($l['old_data_json'])): ?>
                                        <div class="text-danger fs-11">Old: <?php echo htmlspecialchars($l['old_data_json'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($l['new_data_json'])): ?>
                                        <div class="text-success fs-11">New: <?php echo htmlspecialchars($l['new_data_json'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($l['ip_address'], ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
</div>
</div>

<?php include('footer.php'); ?>
