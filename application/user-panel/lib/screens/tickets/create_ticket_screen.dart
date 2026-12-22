import 'dart:io';

import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/session_manager.dart';
import '../amc/amc_plans_screen.dart';

class CreateTicketScreen extends StatefulWidget {
  final Map<String, dynamic>? prefillDevice;
  final String? prefillMessage;

  const CreateTicketScreen({
    super.key,
    this.prefillDevice,
    this.prefillMessage,
  });

  @override
  State<CreateTicketScreen> createState() => _CreateTicketScreenState();
}

class _CreateTicketScreenState extends State<CreateTicketScreen> {
  final _formKey = GlobalKey<FormState>();
  final _brandCtrl = TextEditingController();
  final _modelCtrl = TextEditingController();
  final _serialCtrl = TextEditingController();
  final _msgCtrl = TextEditingController();

  String _category = 'Laptop';
  String _callBillingType = 'Chargeable';
  String _serviceMode = 'On-Site';
  String _priority = 'NORMAL';
  File? _faultPhoto;
  bool _submitting = false;
  List<Map<String, dynamic>> _savedDevices = [];

  static const List<String> _categories = [
    'Laptop',
    'Desktop',
    'Printer',
    'Server',
    'Networking',
    'CCTV',
    'Other',
  ];

  static const Map<String, double> _modeRates = {
    'Online': 299,
    'Call': 199,
    'On-Site': 599,
    'AMC': 0,
  };

  @override
  void initState() {
    super.initState();
    final amcActive = SessionManager.instance.amcSubscription['is_amc_active'] == true;
    if (amcActive) {
      _callBillingType = 'AMC';
      _serviceMode = 'AMC';
    }
    if (widget.prefillDevice != null) {
      _applyDevice(widget.prefillDevice!);
    }
    if (widget.prefillMessage != null && widget.prefillMessage!.isNotEmpty) {
      _msgCtrl.text = widget.prefillMessage!;
    }
    _loadSavedDevices();
  }

  @override
  void dispose() {
    _brandCtrl.dispose();
    _modelCtrl.dispose();
    _serialCtrl.dispose();
    _msgCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadSavedDevices() async {
    try {
      final res = await ApiClient.instance.get('/devices/index.php');
      if (!mounted) return;
      setState(() {
        _savedDevices = ((res.data as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
      });
    } catch (_) {}
  }

  void _applyDevice(Map<String, dynamic> d) {
    final cat = (d['hardware_category'] ?? 'Laptop').toString();
    setState(() {
      _category = _categories.contains(cat) ? cat : 'Other';
      _brandCtrl.text = (d['device_brand'] ?? '').toString();
      _modelCtrl.text = (d['device_model'] ?? '').toString();
      _serialCtrl.text = (d['device_serial'] ?? '').toString();
    });
  }

  Future<void> _pickPhoto() async {
    final picked = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      imageQuality: 80,
    );
    if (picked != null) {
      setState(() => _faultPhoto = File(picked.path));
    }
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _submitting = true);
    try {
      final uuid = ApiClient.instance.generateClientUuid();
      final fields = {
        'hardware_category': _category,
        'call_billing_type': _callBillingType,
        'service_mode': _serviceMode,
        'priority': _priority,
        'device_brand': _brandCtrl.text.trim(),
        'device_model': _modelCtrl.text.trim(),
        'device_serial': _serialCtrl.text.trim(),
        'message': _msgCtrl.text.trim(),
      };
      if (_faultPhoto != null) {
        await ApiClient.instance.postMultipart(
          '/tickets/create.php',
          fields: fields,
          files: {'fault_photo': _faultPhoto!},
          clientUuid: uuid,
        );
      } else {
        await ApiClient.instance.post('/tickets/create.php', body: fields, clientUuid: uuid);
      }
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Ticket created successfully!')),
      );
      Navigator.of(context).pop(true);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final amc = SessionManager.instance.amcSubscription;
    final amcActive = amc['is_amc_active'] == true;
    final rem = int.tryParse('${amc['remaining_calls'] ?? 0}') ?? 0;
    final total = int.tryParse('${amc['total_calls'] ?? 0}') ?? 0;

    final estimatedCharge = (_callBillingType == 'AMC' && amcActive) || _callBillingType == 'Other'
        ? 0.0
        : (_modeRates[_serviceMode] ?? 599.0);

    return Scaffold(
      appBar: AppBar(title: const Text('Raise Support Ticket')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Card(
                margin: const EdgeInsets.only(bottom: 14),
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Row(
                    children: [
                      Icon(
                        amcActive ? Icons.verified_user : Icons.payments_outlined,
                        color: amcActive ? AppTheme.primary : AppTheme.warning,
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              amcActive
                                  ? 'AMC Active: $rem of $total Calls Left'
                                  : 'Pay-Per-Call Mode (No Active AMC Calls)',
                              style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5),
                            ),
                            Text(
                              amcActive
                                  ? 'Select AMC ₹0 below to use 1 call from your plan.'
                                  : 'Online ₹299 • Call ₹199 • On-Site ₹599',
                              style: TextStyle(fontSize: 12, color: Colors.grey.shade600, fontFeatures: AppTheme.tabularNums),
                            ),
                          ],
                        ),
                      ),
                      if (!amcActive)
                        TextButton(
                          onPressed: () => Navigator.of(context).push(
                            MaterialPageRoute(builder: (_) => const AmcPlansScreen()),
                          ),
                          child: const Text('Buy AMC'),
                        ),
                    ],
                  ),
                ),
              ),
              if (_savedDevices.isNotEmpty) ...[
                DropdownButtonFormField<int>(
                  decoration: const InputDecoration(
                    labelText: 'Quick-Fill from My Devices (Optional)',
                    prefixIcon: Icon(Icons.devices_other),
                  ),
                  items: _savedDevices
                      .map((d) => DropdownMenuItem<int>(
                            value: int.tryParse('${d['id']}') ?? 0,
                            child: Text('${d['device_name']} (${d['device_brand'] ?? ''} ${d['device_model'] ?? ''})'),
                          ))
                      .toList(),
                  onChanged: (id) {
                    if (id == null) return;
                    final dev = _savedDevices.firstWhere((e) => int.tryParse('${e['id']}') == id);
                    _applyDevice(dev);
                  },
                ),
                const SizedBox(height: 14),
              ],
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      DropdownButtonFormField<String>(
                        initialValue: _callBillingType,
                        decoration: const InputDecoration(labelText: 'Call Type'),
                        items: [
                          if (amcActive) const DropdownMenuItem(value: 'AMC', child: Text('AMC (Included Call)')),
                          const DropdownMenuItem(value: 'Non-AMC Yearly', child: Text('Non-AMC Yearly')),
                          const DropdownMenuItem(value: 'Chargeable', child: Text('Chargeable (Pay-Per-Call)')),
                          const DropdownMenuItem(value: 'Other', child: Text('Other (Without Charge)')),
                        ],
                        onChanged: (v) {
                          setState(() {
                            _callBillingType = v ?? 'Chargeable';
                            if (_callBillingType == 'AMC' && amcActive) {
                              _serviceMode = 'AMC';
                            } else if (_serviceMode == 'AMC') {
                              _serviceMode = 'On-Site';
                            }
                          });
                        },
                      ),
                      const SizedBox(height: 12),
                      DropdownButtonFormField<String>(
                        initialValue: _serviceMode,
                        decoration: const InputDecoration(labelText: 'Service Mode & Rate'),
                        items: [
                          if (amcActive) const DropdownMenuItem(value: 'AMC', child: Text('AMC (₹0)')),
                          const DropdownMenuItem(value: 'Online', child: Text('Online Remote (₹299)')),
                          const DropdownMenuItem(value: 'Call', child: Text('Phone Call Support (₹199)')),
                          const DropdownMenuItem(value: 'On-Site', child: Text('On-Site Visit (₹599)')),
                        ],
                        onChanged: (v) => setState(() => _serviceMode = v ?? 'On-Site'),
                      ),
                      const SizedBox(height: 12),
                      Row(
                        children: [
                          Expanded(
                            child: DropdownButtonFormField<String>(
                              initialValue: _category,
                              decoration: const InputDecoration(labelText: 'Category'),
                              items: _categories
                                  .map((c) => DropdownMenuItem(value: c, child: Text(c)))
                                  .toList(),
                              onChanged: (v) => setState(() => _category = v ?? 'Laptop'),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: DropdownButtonFormField<String>(
                              initialValue: _priority,
                              decoration: const InputDecoration(labelText: 'Priority'),
                              items: const [
                                DropdownMenuItem(value: 'LOW', child: Text('Low')),
                                DropdownMenuItem(value: 'NORMAL', child: Text('Normal')),
                                DropdownMenuItem(value: 'HIGH', child: Text('High')),
                                DropdownMenuItem(value: 'URGENT', child: Text('Urgent')),
                              ],
                              onChanged: (v) => setState(() => _priority = v ?? 'NORMAL'),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      Row(
                        children: [
                          Expanded(
                            child: TextFormField(
                              controller: _brandCtrl,
                              decoration: const InputDecoration(labelText: 'Brand'),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: TextFormField(
                              controller: _modelCtrl,
                              decoration: const InputDecoration(labelText: 'Model'),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: _serialCtrl,
                        decoration: const InputDecoration(labelText: 'Serial Number'),
                      ),
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: _msgCtrl,
                        maxLines: 4,
                        decoration: const InputDecoration(
                          labelText: 'Problem Description *',
                          alignLabelWithHint: true,
                        ),
                        validator: (v) => (v == null || v.trim().isEmpty)
                            ? 'Please describe the issue'
                            : null,
                      ),
                      const SizedBox(height: 12),
                      OutlinedButton.icon(
                        onPressed: _pickPhoto,
                        icon: const Icon(Icons.add_a_photo_outlined),
                        label: Text(_faultPhoto == null
                            ? 'Attach Fault Photo (Optional)'
                            : 'Photo: ${_faultPhoto!.path.split('/').last}'),
                      ),
                      if (_faultPhoto != null) ...[
                        const SizedBox(height: 8),
                        ClipRRect(
                          borderRadius: BorderRadius.circular(8),
                          child: Image.file(_faultPhoto!, height: 130, fit: BoxFit.cover),
                        ),
                      ],
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 14),
              ElevatedButton(
                onPressed: _submitting ? null : _submit,
                child: _submitting
                    ? const SizedBox(
                        height: 20,
                        width: 20,
                        child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                      )
                    : Text(
                        'Submit Ticket • ₹${estimatedCharge.toStringAsFixed(0)}',
                        style: const TextStyle(fontFeatures: AppTheme.tabularNums),
                      ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
