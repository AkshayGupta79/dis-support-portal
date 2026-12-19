<?php
/**
 * DIS-Ticket Enterprise Field Service Management (FSM)
 * Automated Event-Driven Email Notification Engine
 * Compatible with Hostinger Shared Hosting (Pure PHP, zero daemons)
 * Modeled after Enterprise ADR 14 Specifications
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/gate_pass_helper.php';

if (!function_exists('send_ticket_event_email')) {
    /**
     * Dispatch event-driven transactional email for ticket lifecycle events
     *
     * @param mysqli $con Database connection
     * @param string $event_type Event type ('ticket_created', 'diagnosis_completed', 'quotation_ready', 'payment_received', 'sla_escalated')
     * @param string|int $ticket_identifier Ticket ID or ARN
     * @param array $extra_data Additional context parameters
     * @return array Result of email dispatch attempt
     */
    function send_ticket_event_email(mysqli $con, string $event_type, string|int $ticket_identifier, array $extra_data = []): array {
        $gp_data = get_ticket_gate_pass_data($con, $ticket_identifier);
        if (!$gp_data) {
            return [
                'success' => false,
                'message' => "Ticket '{$ticket_identifier}' could not be resolved for email dispatch."
            ];
        }

        $t   = $gp_data['ticket'];
        $c   = $gp_data['customer'];
        $eng = $gp_data['assigned_technician'];
        $co  = $gp_data['company'];

        $ticket_id  = $t['ticket_id'];
        $ticket_arn = $t['arn'];
        $device_str = trim(($t['device']['brand'] ?? '') . ' ' . ($t['device']['model'] ?? ''));
        if (empty($device_str) || $device_str === 'N/A N/A') {
            $device_str = 'Hardware Device';
        }

        // Construct Public Tracking Link
        $base_url = rtrim($co['site_url'] ?? 'http://127.0.0.1/dis-ticket', '/');
        $tracking_url = $base_url . "/track.php?arn=" . urlencode($ticket_arn);
        $gate_pass_url = $base_url . "/api/v1/tickets/download_pdf.php?arn=" . urlencode($ticket_arn);

        $sender_email = !empty($co['email']) ? $co['email'] : 'support@disjaipur.com';
        $sender_name  = !empty($co['name']) ? $co['name'] : 'DIS-Ticket Operations';

        $recipient_email = '';
        $subject = '';
        $headline = '';
        $body_content = '';

        switch ($event_type) {
            case 'ticket_created':
                $recipient_email = $c['email'];
                $subject = "[DIS-Ticket #{$ticket_id}] Support Ticket Logged Successfully";
                $headline = "Your Service Request Has Been Received";
                $body_content = "
                    <p>Dear <strong>" . htmlspecialchars($c['name']) . "</strong>,</p>
                    <p>Your support ticket has been registered in our system and assigned priority <strong>" . htmlspecialchars($t['priority']) . "</strong>.</p>
                    <div style='background:#f8fafc; border-left:4px solid #3b82f6; padding:16px; margin:20px 0; border-radius:4px;'>
                        <p style='margin:0 0 8px 0;'><strong>Ticket ID:</strong> " . htmlspecialchars($ticket_id) . "</p>
                        <p style='margin:0 0 8px 0;'><strong>Device:</strong> " . htmlspecialchars($device_str) . "</p>
                        <p style='margin:0 0 8px 0;'><strong>Status:</strong> " . htmlspecialchars($t['status_label']) . "</p>
                        <p style='margin:0;'><strong>AMC Contract:</strong> " . ($c['is_amc'] ? "<span style='color:#16a34a; font-weight:bold;'>Active (" . htmlspecialchars((string)$c['amc']) . ")</span>" : "Non-AMC") . "</p>
                    </div>
                    <p>You can track the live diagnostic and repair status of your hardware at any time:</p>
                    <p style='text-align:center; margin:24px 0;'>
                        <a href='{$tracking_url}' style='background:#3b82f6; color:#ffffff; padding:12px 24px; text-decoration:none; font-weight:600; border-radius:6px; display:inline-block;'>Track Ticket Status Online</a>
                    </p>
                ";
                break;

            case 'diagnosis_completed':
                $recipient_email = $c['email'];
                $subject = "[DIS-Ticket #{$ticket_id}] Field Diagnosis Completed";
                $headline = "Hardware Inspection Report Ready";
                $diag = $gp_data['diagnosis'];
                $cost_str = $diag['parts_required'] ? "₹" . number_format($diag['estimated_cost'], 2) : "Field Resolved";

                $body_content = "
                    <p>Dear <strong>" . htmlspecialchars($c['name']) . "</strong>,</p>
                    <p>Our field engineer <strong>" . htmlspecialchars($eng['name']) . "</strong> has conducted a diagnostic inspection on your <strong>" . htmlspecialchars($device_str) . "</strong>.</p>
                    <div style='background:#f8fafc; border-left:4px solid #8b5cf6; padding:16px; margin:20px 0; border-radius:4px;'>
                        <p style='margin:0 0 8px 0;'><strong>Findings / Error:</strong> " . htmlspecialchars($diag['error_description'] ?: 'Diagnostic audit complete') . "</p>
                        <p style='margin:0 0 8px 0;'><strong>Parts Required:</strong> " . ($diag['parts_required'] ? 'Yes (' . htmlspecialchars($diag['parts_description']) . ')' : 'No') . "</p>
                        <p style='margin:0;'><strong>Estimated Repair Cost:</strong> {$cost_str}</p>
                    </div>
                    <p style='text-align:center; margin:24px 0;'>
                        <a href='{$tracking_url}' style='background:#8b5cf6; color:#ffffff; padding:12px 24px; text-decoration:none; font-weight:600; border-radius:6px; display:inline-block;'>View Diagnostic Details</a>
                    </p>
                ";
                break;

            case 'quotation_ready':
                $recipient_email = $c['email'];
                $subject = "[DIS-Ticket #{$ticket_id}] Quotation Ready for Your Approval";
                $headline = "Spare Parts Quotation Generated";
                $net_amt = "₹" . number_format((float)($gp_data['billing']['grand_total'] ?? 0.0), 2);

                $body_content = "
                    <p>Dear <strong>" . htmlspecialchars($c['name']) . "</strong>,</p>
                    <p>A formal quotation for your hardware repair on Ticket <strong>#{$ticket_id}</strong> has been audited and approved by our service manager.</p>
                    <div style='background:#f8fafc; border-left:4px solid #f59e0b; padding:16px; margin:20px 0; border-radius:4px;'>
                        <p style='margin:0 0 8px 0;'><strong>Total Net Payable:</strong> <span style='font-size:18px; font-weight:bold; color:#d97706;'>{$net_amt}</span></p>
                        <p style='margin:0;'><strong>Status:</strong> Awaiting Client Authorization</p>
                    </div>
                    <p>Please review and authorize the repair work to proceed with procurement:</p>
                    <p style='text-align:center; margin:24px 0;'>
                        <a href='{$tracking_url}' style='background:#f59e0b; color:#ffffff; padding:12px 24px; text-decoration:none; font-weight:600; border-radius:6px; display:inline-block;'>Review & Authorize Quotation</a>
                    </p>
                ";
                break;

            case 'payment_received':
                $recipient_email = $c['email'];
                $subject = "[DIS-Ticket #{$ticket_id}] Payment Receipt & Gate Pass Authorized";
                $headline = "Payment Confirmation & Gate Pass Ready";
                $txn_id = $extra_data['txn_id'] ?? $gp_data['billing']['payment_txn_id'] ?? 'ONLINE-ESCROW';
                $net_amt = "₹" . number_format((float)($gp_data['billing']['grand_total'] ?? 0.0), 2);

                $body_content = "
                    <p>Dear <strong>" . htmlspecialchars($c['name']) . "</strong>,</p>
                    <p>We have successfully received your payment of <strong>{$net_amt}</strong> for Ticket <strong>#{$ticket_id}</strong>.</p>
                    <div style='background:#f8fafc; border-left:4px solid #10b981; padding:16px; margin:20px 0; border-radius:4px;'>
                        <p style='margin:0 0 8px 0;'><strong>Transaction Reference:</strong> " . htmlspecialchars($txn_id) . "</p>
                        <p style='margin:0 0 8px 0;'><strong>Payment Status:</strong> <span style='color:#059669; font-weight:bold;'>PAID IN FULL</span></p>
                        <p style='margin:0;'><strong>Digital Gate Pass:</strong> Generated & Authorized for Security Clearance</p>
                    </div>
                    <p style='text-align:center; margin:24px 0;'>
                        <a href='{$gate_pass_url}' style='background:#10b981; color:#ffffff; padding:12px 24px; text-decoration:none; font-weight:600; border-radius:6px; display:inline-block;'>Download Official Gate Pass</a>
                    </p>
                ";
                break;

            case 'sla_escalated':
                $recipient_email = !empty($eng['email']) ? $eng['email'] : $co['email'];
                $subject = "🚨 [URGENT SLA Alert] Ticket #{$ticket_id} Auto-Escalated";
                $headline = "Service Level Agreement Threshold Breached";
                $elapsed_h = $extra_data['elapsed_hours'] ?? '48';

                $body_content = "
                    <p><strong>ATTENTION SERVICE OPERATIONS:</strong></p>
                    <p>Ticket <strong>#{$ticket_id}</strong> has exceeded resolution thresholds (Open for {$elapsed_h}h). Its priority has been automatically elevated to <strong>URGENT</strong>.</p>
                    <div style='background:#fef2f2; border-left:4px solid #ef4444; padding:16px; margin:20px 0; border-radius:4px;'>
                        <p style='margin:0 0 8px 0;'><strong>Client:</strong> " . htmlspecialchars($c['name']) . " (" . ($c['is_amc'] ? 'AMC Active' : 'Standard') . ")</p>
                        <p style='margin:0 0 8px 0;'><strong>Assigned Engineer:</strong> " . htmlspecialchars($eng['name']) . "</p>
                        <p style='margin:0;'><strong>Action Required:</strong> Immediate intervention and client outreach.</p>
                    </div>
                    <p style='text-align:center; margin:24px 0;'>
                        <a href='{$base_url}/admin/ticket_history.php?ticket_id=" . urlencode($ticket_id) . "' style='background:#ef4444; color:#ffffff; padding:12px 24px; text-decoration:none; font-weight:600; border-radius:6px; display:inline-block;'>Open Admin Console</a>
                    </p>
                ";
                break;

            default:
                return ['success' => false, 'message' => "Unsupported email event '{$event_type}'."];
        }

        if (empty($recipient_email) || !filter_var($recipient_email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => "Invalid or missing recipient email address: '{$recipient_email}'."
            ];
        }

        // Full Responsive HTML Template
        $html_message = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='utf-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>" . htmlspecialchars($subject) . "</title>
        </head>
        <body style='margin:0; padding:0; background-color:#f1f5f9; font-family:sans-serif; color:#1e293b; line-height:1.6;'>
            <table width='100%' cellpadding='0' cellspacing='0' style='background-color:#f1f5f9; padding:32px 16px;'>
                <tr>
                    <td align='center'>
                        <table width='100%' cellpadding='0' cellspacing='0' style='max-width:600px; background-color:#ffffff; border-radius:8px; overflow:hidden; box-shadow:0 4px 6px -1px rgba(0,0,0,0.1); border:1px solid #e2e8f0;'>
                            <!-- Header -->
                            <tr>
                                <td style='background:linear-gradient(135deg, #4338ca, #312e81); padding:28px 32px; color:#ffffff;'>
                                    <h1 style='margin:0 0 6px 0; font-size:20px; font-weight:700; letter-spacing:-0.02em;'>" . htmlspecialchars($co['name']) . "</h1>
                                    <p style='margin:0; font-size:13px; opacity:0.85;'>" . htmlspecialchars($headline) . "</p>
                                </td>
                            </tr>
                            <!-- Body -->
                            <tr>
                                <td style='padding:32px;'>
                                    {$body_content}
                                    <hr style='border:none; border-top:1px solid #e2e8f0; margin:28px 0 20px 0;'>
                                    <p style='font-size:12px; color:#64748b; margin:0;'>
                                        Need assistance? Call us at <strong>" . htmlspecialchars($co['mobile']) . "</strong> or reply directly to this email.
                                    </p>
                                </td>
                            </tr>
                            <!-- Footer -->
                            <tr>
                                <td style='background-color:#f8fafc; padding:16px 32px; font-size:11px; color:#94a3b8; text-align:center; border-top:1px solid #e2e8f0;'>
                                    &copy; " . date('Y') . " " . htmlspecialchars($co['name']) . ". All rights reserved.
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>
        ";

        // Headers
        $headers = [];
        $headers[] = "MIME-Version: 1.0";
        $headers[] = "Content-Type: text/html; charset=UTF-8";
        $headers[] = "From: " . sprintf('=?UTF-8?B?%s?= <%s>', base64_encode($sender_name), $sender_email);
        $headers[] = "Reply-To: {$sender_email}";
        $headers[] = "X-Mailer: DIS-Ticket Enterprise Engine/4.0";
        $headers[] = "X-Ticket-ID: {$ticket_id}";
        $headers[] = "X-Ticket-ARN: {$ticket_arn}";

        $headers_str = implode("\r\n", $headers);

        // Attempt dispatch via standard PHP mail (silent suppression of server config warnings)
        $dispatched = false;
        try {
            $dispatched = @mail($recipient_email, $subject, $html_message, $headers_str);
        } catch (\Throwable $e) {
            $dispatched = false;
        }

        // Also record to notifications table for multi-channel resilience
        $notif_title = $subject;
        $notif_msg = strip_tags($headline . " - Device: " . $device_str);
        $target_user_id = (string)$c['id'];
        addNotification($con, 'User', $target_user_id, $notif_title, $notif_msg, $tracking_url);

        return [
            'success'         => true,
            'event'           => $event_type,
            'ticket_id'       => $ticket_id,
            'recipient_email' => $recipient_email,
            'subject'         => $subject,
            'tracking_url'    => $tracking_url,
            'gate_pass_url'   => $gate_pass_url,
            'dispatched'      => $dispatched
        ];
    }
}

if (!function_exists('send_custom_notification_email')) {
    /**
     * Generic transactional email hook for AMC, Sub-Queries, Vendor Flow, and E-Commerce Orders.
     */
    function send_custom_notification_email(string $recipient_email, string $subject, string $html_body, string $sender_email = 'support@disjaipur.com', string $sender_name = 'DIS-Ticket Operations'): bool
    {
        if (!filter_var($recipient_email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: ' . $sender_name . ' <' . $sender_email . '>',
            'Reply-To: ' . $sender_email,
        ];
        try {
            return @mail($recipient_email, $subject, $html_body, implode("\r\n", $headers));
        } catch (\Throwable $e) {
            return false;
        }
    }
}
