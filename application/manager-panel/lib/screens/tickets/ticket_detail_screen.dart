import 'dart:async';
import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/api_config.dart';
import '../../core/app_theme.dart';
import '../../core/location_helper.dart';
import '../../core/session_manager.dart';
import 'diagnose_screen.dart';

class TicketDetailScreen extends StatefulWidget {
  final String ticketId;
  const TicketDetailScreen({super.key, required this.ticketId});

  @override
  State<TicketDetailScreen> createState() => _TicketDetailScreenState();
}

class _TicketDetailScreenState extends State<TicketDetailScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _ticket = {};
  List<dynamic> _queries = [];
  Map<String, dynamic>? _vendorTicket;
  List<dynamic> _messages = [];
  List<dynamic> _vendors = [];

  final _msgCtrl = TextEditingController();
  bool _isInternalNote = false;
  bool _sendingMsg = false;
  bool _sendingLoc = false;
  Timer? _pollTimer;

  static const _vendorStages = [
    'assigned',
    'diagnosed_quoted',
    'ok_signal_sent',
    'in_repair',
    'completed_sent_to_office',
    'received_at_office',
  ];

  @override
  void initState() {
    super.initState();
    _loadAll();
    _pollTimer = Timer.periodic(const Duration(seconds: 6), (_) => _loadMessages());
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _msgCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadAll() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get('/tickets/show.php', {'ticket_id': widget.ticketId}) as Map<String, dynamic>;
      _ticket = Map<String, dynamic>.from(res['ticket'] ?? {});
      _queries = List<dynamic>.from(res['queries'] ?? []);
      _vendorTicket = res['vendor_ticket'] is Map ? Map<String, dynamic>.from(res['vendor_ticket']) : null;
      await Future.wait([_loadMessages(), _loadVendors()]);
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMessages() async {
    try {
      final res = await ApiClient.get('/tickets/messages.php', {'ticket_id': widget.ticketId});
      if (res is List && mounted) {
        setState(() => _messages = res);
      }
    } catch (_) {}
  }

  Future<void> _loadVendors() async {
    try {
      final res = await ApiClient.get('/manager/vendor_tickets.php', {'ticket_id': widget.ticketId});
      if (res is Map && res['vendors'] is List && mounted) {
        setState(() => _vendors = List<dynamic>.from(res['vendors']));
      }
    } catch (_) {}
  }

  void _snack(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _triageAction(String action, {Map<String, dynamic>? extra}) async {
    try {
      await ApiClient.post('/manager/ticket_triage.php', {
        'ticket_id': widget.ticketId,
        'action': action,
        ...?extra,
      });
      _snack('Triage updated: ${action.replaceAll('_', ' ')}');
      await _loadAll();
    } catch (e) {
      _snack(e.toString());
    }
  }

  Future<void> _showRejectDialog() async {
    final ctrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Reject Ticket'),
        content: TextField(
          controller: ctrl,
          maxLines: 3,
          decoration: const InputDecoration(labelText: 'Mandatory Reason *'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: AppTheme.danger),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Reject & Unassign'),
          ),
        ],
      ),
    );
    if (ok == true) {
      if (ctrl.text.trim().isEmpty) {
        _snack('Rejection reason is mandatory.');
        return;
      }
      await _triageAction('reject', extra: {'reason': ctrl.text.trim()});
    }
  }

  Future<void> _showOnlineSolveDialog() async {
    final reasonCtrl = TextEditingController();
    final howCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Online / Call Solve (+15 pts)'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: reasonCtrl, decoration: const InputDecoration(labelText: 'Issue Reason *')),
            const SizedBox(height: 12),
            TextField(controller: howCtrl, maxLines: 3, decoration: const InputDecoration(labelText: 'How Resolved *')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(context, true), child: const Text('Resolve & Close')),
        ],
      ),
    );
    if (ok == true) {
      if (reasonCtrl.text.trim().isEmpty || howCtrl.text.trim().isEmpty) {
        _snack('Both fields are required.');
        return;
      }
      await _triageAction('online_solve', extra: {
        'reason': reasonCtrl.text.trim(),
        'how_resolved': howCtrl.text.trim(),
      });
    }
  }

  Future<void> _showRaiseSubQueryDialog() async {
    String qtype = 'part_purchase';
    final amtCtrl = TextEditingController(text: '0');
    final notesCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Raise Sub-Query'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: qtype,
                decoration: const InputDecoration(labelText: 'Query Type'),
                items: const [
                  DropdownMenuItem(value: 'part_purchase', child: Text('Part Purchase')),
                  DropdownMenuItem(value: 'service_charge', child: Text('Service Charge')),
                  DropdownMenuItem(value: 'courtesy_zero', child: Text('Courtesy ₹0')),
                  DropdownMenuItem(value: 'repair_intake', child: Text('Repair Intake')),
                ],
                onChanged: (v) => setS(() => qtype = v ?? 'part_purchase'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: amtCtrl,
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(labelText: 'Amount (INR)'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: notesCtrl,
                maxLines: 2,
                decoration: const InputDecoration(labelText: 'Notes'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
            ElevatedButton(onPressed: () => Navigator.pop(context, true), child: const Text('Submit')),
          ],
        ),
      ),
    );
    if (ok == true) {
      try {
        await ApiClient.post('/manager/sub_queries.php', {
          'ticket_id': widget.ticketId,
          'action': 'raise',
          'query_type': qtype,
          'amount': double.tryParse(amtCtrl.text.trim()) ?? 0,
          'notes': notesCtrl.text.trim(),
        });
        _snack('Sub-query raised.');
        await _loadAll();
      } catch (e) {
        _snack(e.toString());
      }
    }
  }

  Future<void> _verifySubQuery(Map<String, dynamic> q, {bool courtesy = false}) async {
    final amtCtrl = TextEditingController(text: courtesy ? '0' : '${q['amount'] ?? 0}');
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: Text(courtesy ? 'Verify ₹0 Courtesy' : 'Verify Payment'),
        content: TextField(
          controller: amtCtrl,
          enabled: !courtesy,
          keyboardType: TextInputType.number,
          decoration: const InputDecoration(labelText: 'Verified Amount (INR)'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(context, true), child: const Text('Confirm')),
        ],
      ),
    );
    if (ok == true) {
      try {
        await ApiClient.post('/manager/sub_queries.php', {
          'ticket_id': widget.ticketId,
          'action': 'verify',
          'query_id': q['id'],
          'amount': double.tryParse(amtCtrl.text.trim()) ?? 0,
          'is_courtesy': courtesy ? 1 : 0,
          'mark_paid': 1,
        });
        _snack('Sub-query verified.');
        await _loadAll();
      } catch (e) {
        _snack(e.toString());
      }
    }
  }

  Future<void> _showCreateVendorTicketDialog() async {
    if (_vendors.isEmpty) {
      _snack('No active vendors found.');
      return;
    }
    int vendorId = int.tryParse('${_vendors.first['sno']}') ?? 0;
    final issueCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Link Vendor Repair Ticket'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<int>(
                initialValue: vendorId,
                decoration: const InputDecoration(labelText: 'Vendor'),
                items: _vendors
                    .map((v) => DropdownMenuItem<int>(
                          value: int.tryParse('${v['sno']}') ?? 0,
                          child: Text('${v['name'] ?? 'Vendor'}'),
                        ))
                    .toList(),
                onChanged: (v) => setS(() => vendorId = v ?? vendorId),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: issueCtrl,
                maxLines: 3,
                decoration: const InputDecoration(labelText: 'Issue Summary *'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
            ElevatedButton(onPressed: () => Navigator.pop(context, true), child: const Text('Create')),
          ],
        ),
      ),
    );
    if (ok == true && issueCtrl.text.trim().isNotEmpty) {
      try {
        await ApiClient.post('/manager/vendor_tickets.php', {
          'ticket_id': widget.ticketId,
          'action': 'create',
          'vendor_id': vendorId,
          'issue_summary': issueCtrl.text.trim(),
        });
        _snack('Linked vendor ticket created.');
        await _loadAll();
      } catch (e) {
        _snack(e.toString());
      }
    }
  }

  Future<void> _sendOkSignal() async {
    if (_vendorTicket == null) return;
    try {
      await ApiClient.post('/manager/vendor_tickets.php', {
        'ticket_id': widget.ticketId,
        'action': 'ok_signal',
        'vendor_ticket_id': _vendorTicket!['id'],
      });
      _snack('OK Signal sent to vendor and client timeline updated.');
      await _loadAll();
    } catch (e) {
      _snack(e.toString());
    }
  }

  Future<void> _showGatePass() async {
    try {
      final res = await ApiClient.get('/tickets/gate_pass.php', {'ticket_id': widget.ticketId});
      if (!mounted) return;
      showDialog(
        context: context,
        builder: (_) => AlertDialog(
          title: Text('Material Gate Pass • ${widget.ticketId}'),
          content: SingleChildScrollView(
            child: Text(res is Map ? res.entries.map((e) => '${e.key}: ${e.value}').join('\n') : '$res'),
          ),
          actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Close'))],
        ),
      );
    } catch (e) {
      _snack(e.toString());
    }
  }

  Future<void> _sendMessage() async {
    final txt = _msgCtrl.text.trim();
    if (txt.isEmpty) return;
    setState(() => _sendingMsg = true);
    try {
      await ApiClient.post('/tickets/messages.php', {
        'ticket_id': widget.ticketId,
        'message': txt,
        'is_internal': _isInternalNote ? 1 : 0,
      });
      _msgCtrl.clear();
      await _loadMessages();
    } catch (e) {
      _snack(e.toString());
    } finally {
      if (mounted) setState(() => _sendingMsg = false);
    }
  }

  Future<void> _sendLocation() async {
    setState(() => _sendingLoc = true);
    try {
      final pos = await LocationHelper.getCurrentPosition();
      final txt = _msgCtrl.text.trim();
      await ApiClient.post('/tickets/messages.php', {
        'ticket_id': widget.ticketId,
        'message': txt,
        'latitude': pos.latitude,
        'longitude': pos.longitude,
        'is_internal': _isInternalNote ? 1 : 0,
      });
      _msgCtrl.clear();
      await _loadMessages();
      _snack('Location shared in ticket chat.');
    } catch (e) {
      _snack(e.toString());
    } finally {
      if (mounted) setState(() => _sendingLoc = false);
    }
  }

  List<String> _extractImageUrls(String html) {
    final matches = RegExp(r'''src=["']([^"']+)["']''', caseSensitive: false).allMatches(html);
    return matches
        .map((m) => ApiConfig.resolveMediaUrl(m.group(1)))
        .where((u) => u.isNotEmpty)
        .toList();
  }

  @override
  Widget build(BuildContext context) {
    final triage = '${_ticket['triage_status'] ?? 'pending_accept'}';
    final canEdit = SessionManager.can('tickets', 'edit');
    final canDiagnose = SessionManager.can('diagnosis', 'create');
    final canVerifyPay = SessionManager.can('verify_payments', 'edit');

    return Scaffold(
      appBar: AppBar(
        title: Text(widget.ticketId),
        actions: [
          if (SessionManager.can('gate_pass', 'view'))
            IconButton(
              icon: const Icon(Icons.qr_code_2_rounded),
              tooltip: 'Material Gate Pass',
              onPressed: _showGatePass,
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Text(_error!, style: const TextStyle(color: AppTheme.danger)))
              : RefreshIndicator(
                  onRefresh: _loadAll,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      if (triage == 'pending_accept' && canEdit) ...[
                        Card(
                          color: AppTheme.warning.withValues(alpha: 0.1),
                          child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                const Text('New Ticket Assignment — Action Required', style: TextStyle(fontWeight: FontWeight.w700)),
                                const SizedBox(height: 10),
                                Row(
                                  children: [
                                    Expanded(
                                      child: ElevatedButton.icon(
                                        onPressed: () => _triageAction('accept'),
                                        icon: const Icon(Icons.check),
                                        label: const Text('Accept'),
                                      ),
                                    ),
                                    const SizedBox(width: 10),
                                    Expanded(
                                      child: OutlinedButton.icon(
                                        onPressed: _showRejectDialog,
                                        icon: const Icon(Icons.close, color: AppTheme.danger),
                                        label: const Text('Reject', style: TextStyle(color: AppTheme.danger)),
                                      ),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          ),
                        ),
                        const SizedBox(height: 12),
                      ],
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(14),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Expanded(
                                    child: Text(
                                      '${_ticket['device_model'] ?? _ticket['subject'] ?? 'Support Ticket'}',
                                      style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
                                    ),
                                  ),
                                  StatusTag(label: triage.replaceAll('_', ' ').toUpperCase(), color: AppTheme.primary),
                                ],
                              ),
                              const SizedBox(height: 8),
                              Text('Client: ${_ticket['u_fname'] ?? ''} ${_ticket['u_lname'] ?? ''} (${_ticket['u_mobile'] ?? ''})'),
                              const SizedBox(height: 4),
                              Text('${_ticket['description'] ?? _ticket['problem'] ?? ''}', style: const TextStyle(fontSize: 13)),
                              if (canEdit) ...[
                                const SizedBox(height: 14),
                                Wrap(
                                  spacing: 8,
                                  runSpacing: 8,
                                  children: [
                                    ElevatedButton.icon(
                                      onPressed: _showOnlineSolveDialog,
                                      icon: const Icon(Icons.bolt, size: 18),
                                      label: const Text('Online / Call Solve'),
                                    ),
                                    OutlinedButton.icon(
                                      onPressed: () => _triageAction('field_visit'),
                                      icon: const Icon(Icons.location_on_outlined, size: 18),
                                      label: const Text('Field Visit'),
                                    ),
                                    if (canDiagnose)
                                      OutlinedButton.icon(
                                        onPressed: () => Navigator.push(
                                          context,
                                          MaterialPageRoute(builder: (_) => DiagnoseScreen(ticketId: widget.ticketId)),
                                        ).then((v) {
                                          if (v == true) _loadAll();
                                        }),
                                        icon: const Icon(Icons.build_outlined, size: 18),
                                        label: const Text('Diagnose (+10 pts)'),
                                      ),
                                  ],
                                ),
                              ],
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 14),
                      // Sub-Queries Card
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(14),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text('Sub-Queries & Charges', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                                  if (canEdit)
                                    TextButton.icon(
                                      onPressed: _showRaiseSubQueryDialog,
                                      icon: const Icon(Icons.add, size: 18),
                                      label: const Text('Raise'),
                                    ),
                                ],
                              ),
                              if (_queries.isEmpty)
                                const Text('No sub-queries raised.', style: TextStyle(fontSize: 13))
                              else
                                ..._queries.map((q) {
                                  final m = q as Map<String, dynamic>;
                                  final status = '${m['status'] ?? ''}';
                                  return ListTile(
                                    contentPadding: EdgeInsets.zero,
                                    title: Text('${m['query_type']}'.replaceAll('_', ' ').toUpperCase(), style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
                                    subtitle: Text('₹${m['amount'] ?? 0} • ${m['notes'] ?? ''}'),
                                    trailing: canVerifyPay && status != 'verified' && status != 'courtesy_verified'
                                        ? Wrap(
                                            spacing: 4,
                                            children: [
                                              TextButton(onPressed: () => _verifySubQuery(m), child: const Text('Verify')),
                                              TextButton(onPressed: () => _verifySubQuery(m, courtesy: true), child: const Text('₹0')),
                                            ],
                                          )
                                        : StatusTag(label: status.toUpperCase(), color: AppTheme.success),
                                  );
                                }),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 14),
                      // Linked Vendor 6-Stage Stepper
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(14),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text('Linked Vendor 6-Stage Flow', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                                  if (_vendorTicket == null && canEdit)
                                    TextButton.icon(
                                      onPressed: _showCreateVendorTicketDialog,
                                      icon: const Icon(Icons.add_link, size: 18),
                                      label: const Text('Assign Vendor'),
                                    ),
                                ],
                              ),
                              if (_vendorTicket == null)
                                const Text('No vendor repair ticket linked.', style: TextStyle(fontSize: 13))
                              else ...[
                                Text('Vendor: ${_vendorTicket!['vendor_name'] ?? '-'} • Cost: ₹${_vendorTicket!['repair_cost'] ?? 0}'),
                                const SizedBox(height: 8),
                                Wrap(
                                  spacing: 6,
                                  runSpacing: 6,
                                  children: _vendorStages.map((st) {
                                    final active = '${_vendorTicket!['status']}' == st;
                                    return StatusTag(
                                      label: st.replaceAll('_', ' '),
                                      color: active ? AppTheme.primary : AppTheme.lightSubtext,
                                    );
                                  }).toList(),
                                ),
                                if (canVerifyPay && '${_vendorTicket!['status']}' == 'diagnosed_quoted') ...[
                                  const SizedBox(height: 12),
                                  ElevatedButton.icon(
                                    onPressed: _sendOkSignal,
                                    icon: const Icon(Icons.verified_outlined),
                                    label: const Text('Send OK Signal to Vendor'),
                                  ),
                                ],
                              ],
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 14),
                      // Live Chat & Internal Notes
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(14),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text('Timeline & Chat (Live 6s)', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                              const SizedBox(height: 10),
                              if (_messages.isEmpty)
                                const Text('No messages yet.', style: TextStyle(fontSize: 13))
                              else
                                ..._messages.map((m) {
                                  final isInternal = '${m['is_internal'] ?? 0}' == '1';
                                  final rawMsg = '${m['message'] ?? ''}';
                                  final plainMsg = '${m['plain_message'] ?? ''}'.trim();
                                  final displayMsg = plainMsg.isNotEmpty
                                      ? plainMsg
                                      : rawMsg.replaceAll(RegExp(r'<[^>]*>'), ' ').replaceAll(RegExp(r'\s+'), ' ').trim();
                                  final attType = '${m['attachment_type'] ?? ''}';
                                  final loc = m['location'] is Map ? Map<String, dynamic>.from(m['location'] as Map) : null;
                                  final imgUrls = attType == 'image' ? _extractImageUrls(rawMsg) : <String>[];

                                  return Container(
                                    width: double.infinity,
                                    margin: const EdgeInsets.only(bottom: 8),
                                    padding: const EdgeInsets.all(10),
                                    decoration: BoxDecoration(
                                      color: isInternal ? AppTheme.internalNoteBg : Theme.of(context).scaffoldBackgroundColor,
                                      borderRadius: BorderRadius.circular(8),
                                      border: Border.all(color: isInternal ? AppTheme.warning.withValues(alpha: 0.4) : AppTheme.lightBorder),
                                    ),
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Row(
                                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                          children: [
                                            Text(
                                              '${m['sender_name'] ?? m['user_type'] ?? 'User'} ${isInternal ? '(Internal Note)' : ''}',
                                              style: TextStyle(
                                                fontSize: 11,
                                                fontWeight: FontWeight.w700,
                                                color: isInternal ? AppTheme.warning : AppTheme.primary,
                                              ),
                                            ),
                                            Text('${m['date_time'] ?? ''}', style: const TextStyle(fontSize: 10, color: AppTheme.lightSubtext)),
                                          ],
                                        ),
                                        if (displayMsg.isNotEmpty) ...[
                                          const SizedBox(height: 4),
                                          Text(displayMsg, style: TextStyle(fontSize: 13, color: isInternal ? Colors.black87 : null)),
                                        ],
                                        if (loc != null) ...[
                                          const SizedBox(height: 8),
                                          InkWell(
                                            borderRadius: BorderRadius.circular(8),
                                            onTap: () async {
                                              final url = '${loc['maps_url'] ?? ''}';
                                              if (url.isNotEmpty) {
                                                final ok = await LocationHelper.openMapsUrl(url);
                                                if (!ok) _snack('Could not open Google Maps.');
                                              }
                                            },
                                            child: Container(
                                              padding: const EdgeInsets.all(10),
                                              decoration: BoxDecoration(
                                                color: AppTheme.primary.withValues(alpha: 0.08),
                                                borderRadius: BorderRadius.circular(8),
                                                border: Border.all(color: AppTheme.primary.withValues(alpha: 0.25)),
                                              ),
                                              child: Row(
                                                children: [
                                                  const Icon(Icons.location_on, color: AppTheme.primary, size: 20),
                                                  const SizedBox(width: 8),
                                                  Expanded(
                                                    child: Column(
                                                      crossAxisAlignment: CrossAxisAlignment.start,
                                                      children: [
                                                        const Text(
                                                          'Shared Location • Open in Google Maps',
                                                          style: TextStyle(
                                                            fontSize: 12,
                                                            fontWeight: FontWeight.w700,
                                                            color: AppTheme.primary,
                                                          ),
                                                        ),
                                                        Text(
                                                          '${loc['latitude']}, ${loc['longitude']}',
                                                          style: const TextStyle(fontSize: 11, color: AppTheme.lightSubtext),
                                                        ),
                                                      ],
                                                    ),
                                                  ),
                                                  const Icon(Icons.open_in_new, size: 16, color: AppTheme.primary),
                                                ],
                                              ),
                                            ),
                                          ),
                                        ],
                                        for (final url in imgUrls) ...[
                                          const SizedBox(height: 8),
                                          ClipRRect(
                                            borderRadius: BorderRadius.circular(8),
                                            child: Image.network(
                                              url,
                                              height: 140,
                                              fit: BoxFit.cover,
                                              errorBuilder: (_, _, _) => const SizedBox.shrink(),
                                            ),
                                          ),
                                        ],
                                      ],
                                    ),
                                  );
                                }),
                              const SizedBox(height: 10),
                              SwitchListTile(
                                contentPadding: EdgeInsets.zero,
                                title: const Text('Internal Note (Hidden from client)', style: TextStyle(fontSize: 13)),
                                value: _isInternalNote,
                                onChanged: (v) => setState(() => _isInternalNote = v),
                              ),
                              Row(
                                children: [
                                  Expanded(
                                    child: TextField(
                                      controller: _msgCtrl,
                                      decoration: InputDecoration(
                                        hintText: _isInternalNote ? 'Write internal note...' : 'Reply to client...',
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 6),
                                  IconButton.outlined(
                                    tooltip: 'Share Live Location',
                                    onPressed: _sendingLoc ? null : _sendLocation,
                                    icon: _sendingLoc
                                        ? const SizedBox(
                                            width: 18,
                                            height: 18,
                                            child: CircularProgressIndicator(strokeWidth: 2),
                                          )
                                        : const Icon(Icons.my_location, size: 18, color: AppTheme.primary),
                                  ),
                                  const SizedBox(width: 6),
                                  ElevatedButton(
                                    onPressed: _sendingMsg ? null : _sendMessage,
                                    child: const Icon(Icons.send_rounded, size: 18),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
    );
  }
}
