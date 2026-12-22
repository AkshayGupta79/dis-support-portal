import 'dart:async';
import 'dart:io';

import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/api_config.dart';
import '../../core/app_theme.dart';
import '../../core/location_helper.dart';
import '../../widgets/repair_step_bar.dart';

class TicketDetailScreen extends StatefulWidget {
  final String ticketId;

  const TicketDetailScreen({super.key, required this.ticketId});

  @override
  State<TicketDetailScreen> createState() => _TicketDetailScreenState();
}

class _TicketDetailScreenState extends State<TicketDetailScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabs;
  final _msgCtrl = TextEditingController();
  final _scrollCtrl = ScrollController();

  bool _loading = true;
  bool _sending = false;
  bool _sendingLoc = false;
  String? _error;

  Map<String, dynamic> _ticket = {};
  Map<String, dynamic>? _diagnosis;
  Map<String, dynamic>? _vendorTicket;
  List<Map<String, dynamic>> _problems = [];
  List<Map<String, dynamic>> _queries = [];
  List<Map<String, dynamic>> _messages = [];
  int _repairStep = 1;
  int _lastSno = 0;
  File? _pendingImage;
  Timer? _pollTimer;

  @override
  void initState() {
    super.initState();
    _tabs = TabController(length: 3, vsync: this);
    _loadAll();
    _pollTimer = Timer.periodic(const Duration(seconds: 6), (_) => _pollMessages());
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _tabs.dispose();
    _msgCtrl.dispose();
    _scrollCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadAll() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final showRes = await ApiClient.instance.get(
        '/tickets/show.php',
        query: {'ticket_id': widget.ticketId},
      );
      final showData = showRes.data as Map<String, dynamic>;

      final msgRes = await ApiClient.instance.get(
        '/tickets/messages.php',
        query: {'ticket_id': widget.ticketId, 'limit': '100'},
      );
      final msgs = ((msgRes.data as List?) ?? [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();

      int step = 1;
      Map<String, dynamic>? trackVendor;
      try {
        final trackRes = await ApiClient.instance.get(
          '/public/track.php',
          query: {'ticket_id': widget.ticketId},
        );
        final td = trackRes.data as Map<String, dynamic>;
        step = int.tryParse('${td['current_step'] ?? 1}') ?? 1;
        trackVendor = td['vendor_ticket'] as Map<String, dynamic>?;
      } catch (_) {}

      if (!mounted) return;
      setState(() {
        _ticket = (showData['ticket'] as Map<String, dynamic>?) ?? {};
        _diagnosis = showData['diagnosis'] as Map<String, dynamic>?;
        _vendorTicket = (showData['vendor_ticket'] as Map<String, dynamic>?) ?? trackVendor;
        _problems = ((showData['problems'] as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _queries = ((showData['queries'] as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _messages = msgs;
        _repairStep = step;
        _lastSno = msgs.isNotEmpty
            ? (int.tryParse('${msgs.last['sno']}') ?? 0)
            : 0;
      });
      _scrollToBottom();
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _pollMessages() async {
    if (_loading || _lastSno <= 0) return;
    try {
      final res = await ApiClient.instance.get(
        '/tickets/messages.php',
        query: {
          'ticket_id': widget.ticketId,
          'after_sno': '$_lastSno',
          'limit': '50',
        },
      );
      final incoming = ((res.data as List?) ?? [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
      if (incoming.isNotEmpty && mounted) {
        setState(() {
          _messages.addAll(incoming);
          _lastSno = int.tryParse('${_messages.last['sno']}') ?? _lastSno;
        });
        _scrollToBottom();
      }
    } catch (_) {}
  }

  void _scrollToBottom() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scrollCtrl.hasClients) {
        _scrollCtrl.animateTo(
          _scrollCtrl.position.maxScrollExtent,
          duration: const Duration(milliseconds: 250),
          curve: Curves.easeOut,
        );
      }
    });
  }

  Future<void> _sendMessage() async {
    final text = _msgCtrl.text.trim();
    if (text.isEmpty && _pendingImage == null) return;
    setState(() => _sending = true);
    try {
      final uuid = ApiClient.instance.generateClientUuid();
      if (_pendingImage != null) {
        await ApiClient.instance.postMultipart(
          '/tickets/messages.php',
          fields: {'ticket_id': widget.ticketId, 'message': text},
          files: {'image': _pendingImage!},
          clientUuid: uuid,
        );
      } else {
        await ApiClient.instance.post(
          '/tickets/messages.php',
          body: {'ticket_id': widget.ticketId, 'message': text},
          clientUuid: uuid,
        );
      }
      _msgCtrl.clear();
      setState(() => _pendingImage = null);
      await _pollMessages();
      if (_lastSno == 0) await _loadAll();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
        );
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _sendLocation() async {
    setState(() => _sendingLoc = true);
    try {
      final pos = await LocationHelper.getCurrentPosition();
      final text = _msgCtrl.text.trim();
      final uuid = ApiClient.instance.generateClientUuid();
      await ApiClient.instance.post(
        '/tickets/messages.php',
        body: {
          'ticket_id': widget.ticketId,
          'message': text,
          'latitude': pos.latitude,
          'longitude': pos.longitude,
        },
        clientUuid: uuid,
      );
      _msgCtrl.clear();
      await _pollMessages();
      if (_lastSno == 0) await _loadAll();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Live location shared in chat.')),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
        );
      }
    } finally {
      if (mounted) setState(() => _sendingLoc = false);
    }
  }

  Future<void> _payQuery(int qid, String amount) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Pay Query Online'),
        content: Text('Proceed to pay ₹$amount for Query #$qid?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Pay Now')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ApiClient.instance.post('/tickets/pay_query.php', body: {'query_id': qid});
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Payment submitted for Back-Office verification.')),
      );
      _loadAll();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    }
  }

  Future<void> _reviewQuotation(int problemSno, String decision) async {
    try {
      await ApiClient.instance.post('/problems/level2_review.php', body: {
        'sno': problemSno,
        'decision': decision,
      });
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Quotation ${decision}d.')),
      );
      _loadAll();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    }
  }

  Future<void> _closeTicket() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Close Ticket?'),
        content: const Text('Are you sure you want to mark this ticket as closed?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Close')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ApiClient.instance.post('/tickets/close.php', body: {
        'ticket_id': widget.ticketId,
        'message': 'Closed by client from mobile app.',
      });
      _loadAll();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    }
  }

  Future<void> _submitCsat() async {
    int rating = int.tryParse('${_ticket['csat_rating'] ?? 5}') ?? 5;
    if (rating < 1 || rating > 5) rating = 5;
    final fbCtrl = TextEditingController(text: (_ticket['csat_feedback'] ?? '').toString());
    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('Rate Our Service'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: List.generate(5, (i) {
                  final star = i + 1;
                  return IconButton(
                    icon: Icon(
                      star <= rating ? Icons.star : Icons.star_border,
                      color: AppTheme.warning,
                      size: 30,
                    ),
                    onPressed: () => setS(() => rating = star),
                  );
                }),
              ),
              TextField(
                controller: fbCtrl,
                maxLines: 3,
                decoration: const InputDecoration(labelText: 'Feedback (Optional)'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                try {
                  await ApiClient.instance.post('/tickets/csat.php', body: {
                    'ticket_id': widget.ticketId,
                    'csat_rating': rating,
                    'csat_feedback': fbCtrl.text.trim(),
                  });
                  if (ctx.mounted) Navigator.pop(ctx, true);
                } catch (e) {
                  if (ctx.mounted) {
                    ScaffoldMessenger.of(ctx).showSnackBar(
                      SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
                    );
                  }
                }
              },
              child: const Text('Submit'),
            ),
          ],
        ),
      ),
    );
    if (saved == true) _loadAll();
  }

  Future<void> _reopenTicket() async {
    final reasonCtrl = TextEditingController();
    final newTid = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Reopen Ticket (7-Day Window)'),
        content: TextField(
          controller: reasonCtrl,
          maxLines: 3,
          decoration: const InputDecoration(labelText: 'Reason for reopening *'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              if (reasonCtrl.text.trim().isEmpty) return;
              try {
                final res = await ApiClient.instance.post('/tickets/reopen.php', body: {
                  'ticket_id': widget.ticketId,
                  'reason': reasonCtrl.text.trim(),
                });
                final tid = ((res.data as Map)['ticket_id'] ?? '').toString();
                if (ctx.mounted) Navigator.pop(ctx, tid);
              } catch (e) {
                if (ctx.mounted) {
                  ScaffoldMessenger.of(ctx).showSnackBar(
                    SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
                  );
                }
              }
            },
            child: const Text('Reopen'),
          ),
        ],
      ),
    );
    if (newTid != null && newTid.isNotEmpty && mounted) {
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(builder: (_) => TicketDetailScreen(ticketId: newTid)),
      );
    }
  }

  Future<void> _showGatePass() async {
    try {
      final res = await ApiClient.instance.get(
        '/tickets/gate_pass.php',
        query: {'ticket_id': widget.ticketId},
      );
      if (!mounted) return;
      final gp = res.data as Map<String, dynamic>;
      final t = (gp['ticket'] as Map?) ?? {};
      final cust = (gp['customer'] as Map?) ?? {};
      final eng = (gp['assigned_technician'] as Map?) ?? {};
      final bill = (gp['billing'] as Map?) ?? {};
      showModalBottomSheet(
        context: context,
        isScrollControlled: true,
        builder: (ctx) => Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Gate Pass • ${widget.ticketId}',
                style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: AppTheme.primary),
              ),
              const Divider(height: 20),
              _kv('Customer', '${cust['name'] ?? ''} (${cust['mobile'] ?? ''})'),
              _kv('Device', '${t['device_brand'] ?? ''} ${t['device_model'] ?? ''} (${t['device_serial'] ?? ''})'),
              _kv('Service Mode', '${t['service_mode'] ?? ''}'),
              _kv('Technician', '${eng['name'] ?? 'Unassigned'}'),
              _kv('Billing Status', '${bill['payment_status'] ?? 'N/A'} • ₹${bill['total_amount'] ?? 0}'),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton(
                  onPressed: () => Navigator.pop(ctx),
                  child: const Text('Close'),
                ),
              ),
            ],
          ),
        ),
      );
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    }
  }

  Widget _kv(String k, String v) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 110,
            child: Text(k, style: TextStyle(color: Colors.grey.shade600, fontWeight: FontWeight.w600)),
          ),
          Expanded(child: Text(v)),
        ],
      ),
    );
  }

  String _queryTypeLabel(String type) {
    switch (type) {
      case 'part_purchase':
        return 'Part Purchase';
      case 'service_charge':
        return 'Service Charge';
      case 'repair_intake':
        return 'Repair Intake';
      case 'courtesy_zero':
        return 'Courtesy ₹0 Verified';
      default:
        return type;
    }
  }

  @override
  Widget build(BuildContext context) {
    final status = int.tryParse('${_ticket['status'] ?? 0}') ?? 0;
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.ticketId),
        actions: [
          IconButton(
            icon: const Icon(Icons.qr_code_2),
            tooltip: 'Gate Pass',
            onPressed: _showGatePass,
          ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _loadAll,
          ),
        ],
        bottom: TabBar(
          controller: _tabs,
          labelColor: AppTheme.primary,
          indicatorColor: AppTheme.primary,
          tabs: const [
            Tab(text: 'Chat'),
            Tab(text: 'Track & Diag'),
            Tab(text: 'Quotes & Pay'),
          ],
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_error!),
                      const SizedBox(height: 10),
                      ElevatedButton(onPressed: _loadAll, child: const Text('Retry')),
                    ],
                  ),
                )
              : TabBarView(
                  controller: _tabs,
                  children: [
                    _buildChatTab(status),
                    _buildTrackTab(),
                    _buildActionsTab(status),
                  ],
                ),
    );
  }

  Widget _buildChatTab(int status) {
    return Column(
      children: [
        Expanded(
          child: _messages.isEmpty
              ? const Center(child: Text('No messages yet.'))
              : ListView.builder(
                  controller: _scrollCtrl,
                  padding: const EdgeInsets.all(14),
                  itemCount: _messages.length,
                  itemBuilder: (_, i) {
                    final m = _messages[i];
                    final isUser = (m['user_type'] ?? '').toString().trim().toLowerCase() == 'user';
                    final sender = (m['sender_name'] ?? m['user_type'] ?? '').toString();
                    final raw = (m['message'] ?? '').toString();
                    final plain = (m['plain_message'] ?? '').toString().trim();
                    final imgUrls = _extractImageUrls(raw);
                    final cleanText = plain.isNotEmpty ? plain : _stripHtml(raw);
                    final loc = m['location'] is Map
                        ? Map<String, dynamic>.from(m['location'] as Map)
                        : null;

                    return Align(
                      alignment: isUser ? Alignment.centerRight : Alignment.centerLeft,
                      child: Container(
                        margin: const EdgeInsets.only(bottom: 10),
                        padding: const EdgeInsets.all(12),
                        constraints: BoxConstraints(
                          maxWidth: MediaQuery.of(context).size.width * 0.78,
                        ),
                        decoration: BoxDecoration(
                          color: isUser ? AppTheme.primary : Theme.of(context).cardTheme.color,
                          borderRadius: BorderRadius.circular(10),
                          border: isUser ? null : Border.all(color: AppTheme.lightBorder),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              sender,
                              style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w700,
                                color: isUser ? Colors.white70 : AppTheme.primary,
                              ),
                            ),
                            if (cleanText.isNotEmpty) ...[
                              const SizedBox(height: 4),
                              Text(
                                cleanText,
                                style: TextStyle(color: isUser ? Colors.white : null),
                              ),
                            ],
                            if (loc != null) ...[
                              const SizedBox(height: 8),
                              InkWell(
                                borderRadius: BorderRadius.circular(8),
                                onTap: () async {
                                  final url = (loc['maps_url'] ?? '').toString();
                                  if (url.isNotEmpty) {
                                    final ok = await LocationHelper.openMapsUrl(url);
                                    if (!ok && mounted) {
                                      ScaffoldMessenger.of(context).showSnackBar(
                                        const SnackBar(content: Text('Could not open Google Maps.')),
                                      );
                                    }
                                  }
                                },
                                child: Container(
                                  padding: const EdgeInsets.all(10),
                                  decoration: BoxDecoration(
                                    color: isUser
                                        ? Colors.white.withValues(alpha: 0.16)
                                        : AppTheme.primary.withValues(alpha: 0.08),
                                    borderRadius: BorderRadius.circular(8),
                                    border: Border.all(
                                      color: isUser
                                          ? Colors.white24
                                          : AppTheme.primary.withValues(alpha: 0.25),
                                    ),
                                  ),
                                  child: Row(
                                    children: [
                                      Icon(
                                        Icons.location_on,
                                        color: isUser ? Colors.white : AppTheme.primary,
                                        size: 20,
                                      ),
                                      const SizedBox(width: 8),
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              'Shared Location • Google Maps',
                                              style: TextStyle(
                                                fontSize: 12,
                                                fontWeight: FontWeight.w700,
                                                color: isUser ? Colors.white : AppTheme.primary,
                                              ),
                                            ),
                                            Text(
                                              '${loc['latitude']}, ${loc['longitude']}',
                                              style: TextStyle(
                                                fontSize: 11,
                                                color: isUser ? Colors.white70 : Colors.grey.shade600,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      Icon(
                                        Icons.open_in_new,
                                        size: 16,
                                        color: isUser ? Colors.white : AppTheme.primary,
                                      ),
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
                                  height: 150,
                                  fit: BoxFit.cover,
                                  errorBuilder: (_, _, _) => Text(
                                    url,
                                    style: TextStyle(
                                      fontSize: 11,
                                      color: isUser ? Colors.white70 : AppTheme.info,
                                    ),
                                  ),
                                ),
                              ),
                            ],
                            const SizedBox(height: 4),
                            Text(
                              (m['date_time'] ?? '').toString(),
                              style: TextStyle(
                                fontSize: 10,
                                color: isUser ? Colors.white60 : Colors.grey.shade500,
                              ),
                            ),
                          ],
                        ),
                      ),
                    );
                  },
                ),
        ),
        if (status == 2)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(12),
            color: Colors.grey.withValues(alpha: 0.12),
            child: const Text(
              'This ticket is closed. Reopen it from Quotes & Pay if needed.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 12),
            ),
          )
        else
          SafeArea(
            top: false,
            child: Container(
              padding: const EdgeInsets.fromLTRB(10, 8, 10, 8),
              decoration: const BoxDecoration(
                border: Border(top: BorderSide(color: AppTheme.lightBorder)),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (_pendingImage != null)
                    Row(
                      children: [
                        const Icon(Icons.image, size: 16, color: AppTheme.primary),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            _pendingImage!.path.split('/').last,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontSize: 12),
                          ),
                        ),
                        IconButton(
                          icon: const Icon(Icons.close, size: 18),
                          onPressed: () => setState(() => _pendingImage = null),
                        ),
                      ],
                    ),
                  Row(
                    children: [
                      IconButton(
                        tooltip: 'Attach Photo',
                        icon: const Icon(Icons.attach_file),
                        onPressed: () async {
                          final picked = await ImagePicker().pickImage(
                            source: ImageSource.gallery,
                            imageQuality: 80,
                          );
                          if (picked != null) {
                            setState(() => _pendingImage = File(picked.path));
                          }
                        },
                      ),
                      IconButton(
                        tooltip: 'Share Live Location',
                        onPressed: _sendingLoc ? null : _sendLocation,
                        icon: _sendingLoc
                            ? const SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(strokeWidth: 2),
                              )
                            : const Icon(Icons.my_location, color: AppTheme.primary),
                      ),
                      Expanded(
                        child: TextField(
                          controller: _msgCtrl,
                          minLines: 1,
                          maxLines: 3,
                          decoration: const InputDecoration(
                            hintText: 'Write a message...',
                            isDense: true,
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      IconButton.filled(
                        style: IconButton.styleFrom(backgroundColor: AppTheme.primary),
                        onPressed: _sending ? null : _sendMessage,
                        icon: _sending
                            ? const SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                              )
                            : const Icon(Icons.send, color: Colors.white),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
      ],
    );
  }

  Widget _buildTrackTab() {
    final faultUrl = (_ticket['fault_photo_url'] ?? '').toString();
    final photos = ((_diagnosis?['photos'] as List?) ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    final vendorStatus = _vendorTicket?['status']?.toString();

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Repair Progress', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                const SizedBox(height: 12),
                RepairStepBar(currentStep: _repairStep, vendorStatus: vendorStatus),
                if (_vendorTicket != null) ...[
                  const Divider(height: 20),
                  Row(
                    children: [
                      const Icon(Icons.precision_manufacturing_outlined, size: 18, color: AppTheme.primary),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Linked Vendor: ${RepairStepBar.vendorLabel(vendorStatus ?? '')}',
                          style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                        ),
                      ),
                    ],
                  ),
                  if ((_vendorTicket!['eta_date'] ?? '').toString().isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(
                        'Vendor ETA: ${_vendorTicket!['eta_date']}',
                        style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                      ),
                    ),
                ],
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Ticket & Device Info', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                const Divider(height: 18),
                _kv('Stage', '${_ticket['call_type_name'] ?? 'Open'}'),
                _kv('Priority', '${_ticket['priority'] ?? 'NORMAL'}'),
                _kv('Service Mode', '${_ticket['service_mode'] ?? 'On-Site'} (₹${_ticket['non_amc_charge'] ?? 0})'),
                _kv('Device', '${_ticket['hardware_category'] ?? ''} • ${_ticket['device_brand'] ?? ''} ${_ticket['device_model'] ?? ''}'),
                _kv('Serial No.', '${_ticket['device_serial'] ?? 'N/A'}'),
                _kv('Engineer', '${_ticket['m_fname'] ?? 'Unassigned'} ${_ticket['m_lname'] ?? ''}'.trim()),
                if (faultUrl.isNotEmpty) ...[
                  const SizedBox(height: 10),
                  ClipRRect(
                    borderRadius: BorderRadius.circular(8),
                    child: Image.network(faultUrl, height: 160, fit: BoxFit.cover),
                  ),
                ],
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Engineer Diagnosis', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                const Divider(height: 18),
                if (_diagnosis == null)
                  const Text('No diagnosis logged yet.')
                else ...[
                  Text((_diagnosis!['diagnosis_notes'] ?? '').toString()),
                  if (photos.isNotEmpty) ...[
                    const SizedBox(height: 12),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: photos
                          .map((p) => ClipRRect(
                                borderRadius: BorderRadius.circular(8),
                                child: Image.network(
                                  (p['url'] ?? '').toString(),
                                  width: 96,
                                  height: 96,
                                  fit: BoxFit.cover,
                                ),
                              ))
                          .toList(),
                    ),
                  ],
                ],
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildActionsTab(int status) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        const Text('Ticket Sub-Queries & Payments', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
        const SizedBox(height: 8),
        if (_queries.isEmpty)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(16),
              child: Text('No sub-queries raised on this ticket.'),
            ),
          )
        else
          ..._queries.map((q) {
            final qid = int.tryParse('${q['id']}') ?? 0;
            final qtype = (q['query_type'] ?? '').toString();
            final qstatus = (q['status'] ?? 'pending_quote').toString();
            final amt = (q['amount'] ?? '0').toString();
            final isCourtesy = qtype == 'courtesy_zero' || qstatus == 'courtesy_verified';
            final isPaid = qstatus == 'paid' || qstatus == 'verified';

            return Card(
              margin: const EdgeInsets.only(bottom: 10),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(_queryTypeLabel(qtype), style: const TextStyle(fontWeight: FontWeight.w700)),
                        AppTheme.statusTag(
                          qstatus.replaceAll('_', ' ').toUpperCase(),
                          isCourtesy || isPaid ? AppTheme.primary : AppTheme.warning,
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      isCourtesy ? '₹0 (Courtesy Verified)' : 'Amount: ₹$amt',
                      style: const TextStyle(fontWeight: FontWeight.w600, fontFeatures: AppTheme.tabularNums),
                    ),
                    if ((q['notes'] ?? '').toString().isNotEmpty) ...[
                      const SizedBox(height: 4),
                      Text((q['notes'] ?? '').toString(), style: TextStyle(fontSize: 12.5, color: Colors.grey.shade600)),
                    ],
                    if (qstatus == 'pending_payment') ...[
                      const SizedBox(height: 10),
                      SizedBox(
                        width: double.infinity,
                        child: ElevatedButton.icon(
                          onPressed: () => _payQuery(qid, amt),
                          icon: const Icon(Icons.payment, size: 18),
                          label: Text('Pay Online • ₹$amt'),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            );
          }),
        const SizedBox(height: 16),
        const Text('Approved Quotations', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
        const SizedBox(height: 8),
        if (_problems.isEmpty)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(16),
              child: Text('No quotations published for this ticket yet.'),
            ),
          )
        else
          ..._problems.map((p) {
            final sno = int.tryParse('${p['sno']}') ?? 0;
            final l1 = int.tryParse('${p['level1_manager_approval'] ?? 0}') ?? 0;
            final l2 = int.tryParse('${p['level2_client_approval'] ?? 0}') ?? 0;
            final payStatus = (p['payment_status'] ?? 'PENDING').toString();
            return Card(
              margin: const EdgeInsets.only(bottom: 10),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      (p['problem'] ?? p['title'] ?? 'Repair Estimate').toString(),
                      style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                    ),
                    const SizedBox(height: 6),
                    Text('Amount: ₹${p['total_amount'] ?? 0} • Payment: $payStatus'),
                    if (l2 == 1)
                      const Padding(
                        padding: EdgeInsets.only(top: 8),
                        child: Text('Authorized & Paid', style: TextStyle(color: AppTheme.primary, fontWeight: FontWeight.w700)),
                      )
                    else if (l2 == 2)
                      const Padding(
                        padding: EdgeInsets.only(top: 8),
                        child: Text('Declined by you', style: TextStyle(color: AppTheme.danger, fontWeight: FontWeight.w700)),
                      )
                    else if (l1 == 1) ...[
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          Expanded(
                            child: ElevatedButton(
                              onPressed: () => _reviewQuotation(sno, 'authorize'),
                              child: const Text('Authorize & Pay'),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: OutlinedButton(
                              onPressed: () => _reviewQuotation(sno, 'decline'),
                              child: const Text('Decline', style: TextStyle(color: AppTheme.danger)),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ],
                ),
              ),
            );
          }),
        const SizedBox(height: 16),
        const Text('Ticket Actions', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
        const SizedBox(height: 8),
        if (status != 2)
          ElevatedButton.icon(
            style: ElevatedButton.styleFrom(backgroundColor: AppTheme.danger),
            onPressed: _closeTicket,
            icon: const Icon(Icons.check_circle_outline),
            label: const Text('Close Ticket'),
          )
        else ...[
          ElevatedButton.icon(
            onPressed: _submitCsat,
            icon: const Icon(Icons.star_outline),
            label: Text((_ticket['csat_rating'] != null)
                ? 'Update CSAT Rating (${_ticket['csat_rating']}/5)'
                : 'Rate Service (CSAT)'),
          ),
          const SizedBox(height: 10),
          OutlinedButton.icon(
            onPressed: _reopenTicket,
            icon: const Icon(Icons.replay),
            label: const Text('Reopen Ticket (Within 7 Days)'),
          ),
        ],
      ],
    );
  }

  List<String> _extractImageUrls(String html) {
    final matches = RegExp(r'''src=["']([^"']+)["']''', caseSensitive: false).allMatches(html);
    return matches
        .map((m) => ApiConfig.resolveMediaUrl(m.group(1)))
        .where((u) => u.isNotEmpty)
        .toList();
  }

  String _stripHtml(String html) {
    return html
        .replaceAll(RegExp(r'<br\s*/?>', caseSensitive: false), '\n')
        .replaceAll(RegExp(r'<[^>]*>'), ' ')
        .replaceAll(RegExp(r'\s+'), ' ')
        .trim();
  }
}
