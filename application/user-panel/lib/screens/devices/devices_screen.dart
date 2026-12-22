import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../tickets/create_ticket_screen.dart';

class DevicesScreen extends StatefulWidget {
  const DevicesScreen({super.key});

  @override
  State<DevicesScreen> createState() => _DevicesScreenState();
}

class _DevicesScreenState extends State<DevicesScreen> {
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _devices = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.instance.get('/devices/index.php');
      setState(() {
        _devices = ((res.data as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
      });
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openEditor([Map<String, dynamic>? existing]) async {
    final nameCtrl = TextEditingController(text: (existing?['device_name'] ?? '').toString());
    final brandCtrl = TextEditingController(text: (existing?['device_brand'] ?? '').toString());
    final modelCtrl = TextEditingController(text: (existing?['device_model'] ?? '').toString());
    final serialCtrl = TextEditingController(text: (existing?['device_serial'] ?? '').toString());
    final warrantyCtrl = TextEditingController(text: (existing?['warranty_note'] ?? '').toString());
    String cat = (existing?['hardware_category'] ?? 'Laptop').toString();
    const categories = ['Laptop', 'Desktop', 'Printer', 'Server', 'Networking', 'CCTV', 'Other'];
    if (!categories.contains(cat)) cat = 'Laptop';

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: Text(existing == null ? 'Add Hardware Device' : 'Edit Device'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Device Nickname *')),
                const SizedBox(height: 10),
                DropdownButtonFormField<String>(
                  initialValue: cat,
                  decoration: const InputDecoration(labelText: 'Category'),
                  items: categories.map((c) => DropdownMenuItem(value: c, child: Text(c))).toList(),
                  onChanged: (v) => setS(() => cat = v ?? 'Laptop'),
                ),
                const SizedBox(height: 10),
                TextField(controller: brandCtrl, decoration: const InputDecoration(labelText: 'Brand')),
                const SizedBox(height: 10),
                TextField(controller: modelCtrl, decoration: const InputDecoration(labelText: 'Model')),
                const SizedBox(height: 10),
                TextField(controller: serialCtrl, decoration: const InputDecoration(labelText: 'Serial No.')),
                const SizedBox(height: 10),
                TextField(controller: warrantyCtrl, decoration: const InputDecoration(labelText: 'Warranty Note')),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () async {
                if (nameCtrl.text.trim().isEmpty) return;
                try {
                  final body = <String, dynamic>{
                    'device_name': nameCtrl.text.trim(),
                    'hardware_category': cat,
                    'device_brand': brandCtrl.text.trim(),
                    'device_model': modelCtrl.text.trim(),
                    'device_serial': serialCtrl.text.trim(),
                    'warranty_note': warrantyCtrl.text.trim(),
                  };
                  if (existing != null) {
                    body['id'] = existing['id'];
                  }
                  await ApiClient.instance.post('/devices/index.php', body: body);
                  if (ctx.mounted) Navigator.pop(ctx, true);
                } catch (e) {
                  if (ctx.mounted) {
                    ScaffoldMessenger.of(ctx).showSnackBar(
                      SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
                    );
                  }
                }
              },
              child: const Text('Save'),
            ),
          ],
        ),
      ),
    );
    if (saved == true) _load();
  }

  Future<void> _deleteDevice(int id) async {
    try {
      await ApiClient.instance.delete('/devices/index.php', body: {'id': id});
      _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        heroTag: 'devices_add_fab',
        backgroundColor: AppTheme.primary,
        foregroundColor: Colors.white,
        onPressed: () => _openEditor(),
        icon: const Icon(Icons.add),
        label: const Text('Add Device'),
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
                      ElevatedButton(onPressed: _load, child: const Text('Retry')),
                    ],
                  ),
                )
              : _devices.isEmpty
                  ? Center(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Icons.devices_other, size: 48, color: Colors.grey.shade400),
                          const SizedBox(height: 8),
                          Text(
                            'No saved devices yet. Tap Add Device!',
                            style: TextStyle(color: Colors.grey.shade600),
                          ),
                        ],
                      ),
                    )
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.builder(
                        padding: const EdgeInsets.fromLTRB(16, 12, 16, 88),
                        itemCount: _devices.length,
                        itemBuilder: (_, i) {
                          final d = _devices[i];
                          final id = int.tryParse('${d['id']}') ?? 0;
                          return Card(
                            margin: const EdgeInsets.only(bottom: 10),
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      const Icon(Icons.laptop_mac, color: AppTheme.primary),
                                      const SizedBox(width: 10),
                                      Expanded(
                                        child: Text(
                                          (d['device_name'] ?? '').toString(),
                                          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                                        ),
                                      ),
                                      IconButton(
                                        icon: const Icon(Icons.edit_outlined, size: 20),
                                        onPressed: () => _openEditor(d),
                                      ),
                                      IconButton(
                                        icon: const Icon(Icons.delete_outline, color: AppTheme.danger, size: 20),
                                        onPressed: () => _deleteDevice(id),
                                      ),
                                    ],
                                  ),
                                  Text(
                                    '${d['hardware_category'] ?? ''} • ${d['device_brand'] ?? ''} ${d['device_model'] ?? ''}'.trim(),
                                    style: TextStyle(color: Colors.grey.shade700, fontSize: 13),
                                  ),
                                  if ((d['device_serial'] ?? '').toString().isNotEmpty)
                                    Text('S/N: ${d['device_serial']}', style: const TextStyle(fontSize: 12)),
                                  if ((d['warranty_note'] ?? '').toString().isNotEmpty)
                                    Text('Warranty: ${d['warranty_note']}', style: TextStyle(fontSize: 12, color: Colors.grey.shade600)),
                                  const SizedBox(height: 10),
                                  Align(
                                    alignment: Alignment.centerRight,
                                    child: OutlinedButton.icon(
                                      icon: const Icon(Icons.build_outlined, size: 16),
                                      label: const Text('Raise Repair Ticket'),
                                      onPressed: () {
                                        Navigator.of(context).push(
                                          MaterialPageRoute(
                                            builder: (_) => CreateTicketScreen(prefillDevice: d),
                                          ),
                                        );
                                      },
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          );
                        },
                      ),
                    ),
    );
  }
}
