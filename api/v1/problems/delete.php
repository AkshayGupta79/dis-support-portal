<?php
/**
 * DELETE/POST /api/v1/problems/delete.php
 * Deletes a vendor problem (Manager or Admin).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method(['DELETE', 'POST']);
$actor = api_require_auth($con, ['manager', 'admin']);

$prob_sno = api_int('sno', api_int('problem_id', 0));
if ($prob_sno <= 0) {
    api_error('Valid problem sno is required.', 422);
}

$del = $con->prepare("DELETE FROM ticket_problem WHERE sno = ?");
$del->bind_param('i', $prob_sno);
$del->execute();
$affected = $del->affected_rows;
$del->close();

if ($affected === 0) {
    api_error('Problem not found.', 404);
}
api_ok(['sno' => $prob_sno], 'Problem deleted.');
