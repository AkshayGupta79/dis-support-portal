import 'dart:io';

import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/session_manager.dart';
import '../amc/amc_plans_screen.dart';
import '../products/orders_screen.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  final _fnameCtrl = TextEditingController();
  final _lnameCtrl = TextEditingController();
  final _mobileCtrl = TextEditingController();
  final _addressCtrl = TextEditingController();
  final _refCtrl = TextEditingController();
  final _companyCtrl = TextEditingController();
  final _kycNumCtrl = TextEditingController();
  final _passCtrl = TextEditingController();

  String _kycType = 'PAN';
  File? _newPhoto;
  File? _newKycFile;
  bool _saving = false;
  Map<String, dynamic>? _company;

  @override
  void initState() {
    super.initState();
    _syncFromSession();
    _loadCompany();
  }

  Future<void> _loadCompany() async {
    try {
      final res = await ApiClient.instance.get('/public/company.php');
      if (mounted && res.data is Map<String, dynamic>) {
        setState(() => _company = res.data as Map<String, dynamic>);
      }
    } catch (_) {}
  }

  void _syncFromSession() {
    final p = SessionManager.instance.profile;
    _fnameCtrl.text = (p['fname'] ?? '').toString();
    _lnameCtrl.text = (p['lname'] ?? '').toString();
    _mobileCtrl.text = (p['mobile'] ?? '').toString();
    _addressCtrl.text = (p['address'] ?? '').toString();
    _refCtrl.text = (p['reference_name'] ?? '').toString();
    _companyCtrl.text = (p['company_name'] ?? '').toString();
    _kycNumCtrl.text = (p['kyc_doc_number'] ?? '').toString();
    final dt = (p['kyc_doc_type'] ?? '').toString().toUpperCase();
    if (dt == 'PAN' || dt == 'AADHAAR') _kycType = dt;
  }

  @override
  void dispose() {
    _fnameCtrl.dispose();
    _lnameCtrl.dispose();
    _mobileCtrl.dispose();
    _addressCtrl.dispose();
    _refCtrl.dispose();
    _companyCtrl.dispose();
    _kycNumCtrl.dispose();
    _passCtrl.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    setState(() => _saving = true);
    try {
      final fields = {
        'fname': _fnameCtrl.text.trim(),
        'lname': _lnameCtrl.text.trim(),
        'mobile': _mobileCtrl.text.trim(),
        'address': _addressCtrl.text.trim(),
        'reference_name': _refCtrl.text.trim(),
        'company_name': _companyCtrl.text.trim(),
        'kyc_doc_type': _kycType,
        'kyc_doc_number': _kycNumCtrl.text.trim(),
      };
      if (_passCtrl.text.isNotEmpty) {
        fields['password'] = _passCtrl.text;
      }
      final files = <String, File>{};
      if (_newPhoto != null) files['profile_image'] = _newPhoto!;
      if (_newKycFile != null) files['kyc_doc_file'] = _newKycFile!;

      if (files.isNotEmpty) {
        await ApiClient.instance.postMultipart('/auth/profile.php', fields: fields, files: files);
      } else {
        await ApiClient.instance.post('/auth/profile.php', body: fields);
      }
      _passCtrl.clear();
      setState(() => _newKycFile = null);
      await SessionManager.instance.refreshMe();
      _syncFromSession();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Profile & KYC updated.')),
      );
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Color _kycColor(String status) {
    switch (status.toLowerCase()) {
      case 'verified':
        return AppTheme.primary;
      case 'rejected':
        return AppTheme.danger;
      default:
        return AppTheme.warning;
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = SessionManager.instance;
    final p = session.profile;
    final imgUrl = (p['profile_image_url'] ?? '').toString();
    final kycStatus = (p['kyc_status'] ?? 'pending').toString();
    final kycUrl = (p['kyc_doc_url'] ?? '').toString();
    final cg = session.companyGroup;
    final amc = session.amcSubscription;
    final planName = (amc['plan_name'] ?? 'Non-AMC').toString();
    final rem = int.tryParse('${amc['remaining_calls'] ?? 0}') ?? 0;
    final total = int.tryParse('${amc['total_calls'] ?? 0}') ?? 0;
    final isShared = amc['is_shared_pool'] == true;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
              children: [
                GestureDetector(
                  onTap: () async {
                    final picked = await ImagePicker().pickImage(
                      source: ImageSource.gallery,
                      imageQuality: 80,
                    );
                    if (picked != null) {
                      setState(() => _newPhoto = File(picked.path));
                    }
                  },
                  child: Stack(
                    children: [
                      CircleAvatar(
                        radius: 34,
                        backgroundColor: AppTheme.primary.withValues(alpha: 0.12),
                        backgroundImage: _newPhoto != null
                            ? FileImage(_newPhoto!) as ImageProvider
                            : (imgUrl.isNotEmpty ? NetworkImage(imgUrl) : null),
                        child: (_newPhoto == null && imgUrl.isEmpty)
                            ? const Icon(Icons.person, size: 32, color: AppTheme.primary)
                            : null,
                      ),
                      Positioned(
                        right: 0,
                        bottom: 0,
                        child: Container(
                          padding: const EdgeInsets.all(4),
                          decoration: const BoxDecoration(
                            color: AppTheme.primary,
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(Icons.camera_alt, size: 12, color: Colors.white),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        session.fullName,
                        style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700),
                      ),
                      Text(
                        (p['email'] ?? '').toString(),
                        style: TextStyle(fontSize: 12.5, color: Colors.grey.shade600),
                      ),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 6,
                        runSpacing: 6,
                        children: [
                          AppTheme.statusTag('KYC: ${kycStatus.toUpperCase()}', _kycColor(kycStatus)),
                          AppTheme.statusTag(
                            total > 0 ? '$planName ($rem/$total Calls)' : planName,
                            amc['is_amc_active'] == true ? AppTheme.primary : AppTheme.info,
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        if (cg != null || isShared)
          Card(
            margin: const EdgeInsets.only(bottom: 12),
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      const Icon(Icons.corporate_fare, size: 18, color: AppTheme.primary),
                      const SizedBox(width: 8),
                      const Text('Company Group & Shared AMC Pool', style: TextStyle(fontWeight: FontWeight.w700)),
                    ],
                  ),
                  const Divider(height: 16),
                  if (cg != null) ...[
                    Text('Group: ${cg['company_name'] ?? ''}'),
                    if ((cg['gst_number'] ?? '').toString().isNotEmpty)
                      Text('GST: ${cg['gst_number']}'),
                  ],
                  Text(
                    isShared
                        ? 'Shared Pool Active: $rem of $total calls remaining (Valid till ${amc['valid_till'] ?? 'N/A'})'
                        : 'Personal/Direct Plan: $rem of $total calls remaining',
                    style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600, color: AppTheme.primary),
                  ),
                ],
              ),
            ),
          ),
        Row(
          children: [
            Expanded(
              child: OutlinedButton.icon(
                onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const AmcPlansScreen()),
                ),
                icon: const Icon(Icons.verified_user_outlined, size: 18),
                label: const Text('AMC Plans'),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: OutlinedButton.icon(
                onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const OrdersScreen()),
                ),
                icon: const Icon(Icons.receipt_long_outlined, size: 18),
                label: const Text('My Orders'),
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text('Personal & KYC Details', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _fnameCtrl,
                        decoration: const InputDecoration(labelText: 'First Name'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: TextField(
                        controller: _lnameCtrl,
                        decoration: const InputDecoration(labelText: 'Last Name'),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _mobileCtrl,
                  keyboardType: TextInputType.phone,
                  decoration: const InputDecoration(labelText: 'Mobile'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _refCtrl,
                  decoration: const InputDecoration(labelText: 'Reference Name'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _companyCtrl,
                  decoration: const InputDecoration(labelText: 'Company Name'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _addressCtrl,
                  maxLines: 2,
                  decoration: const InputDecoration(labelText: 'Address'),
                ),
                const SizedBox(height: 14),
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        initialValue: _kycType,
                        decoration: const InputDecoration(labelText: 'KYC Type'),
                        items: const [
                          DropdownMenuItem(value: 'PAN', child: Text('PAN')),
                          DropdownMenuItem(value: 'AADHAAR', child: Text('Aadhaar')),
                        ],
                        onChanged: (v) => setState(() => _kycType = v ?? 'PAN'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      flex: 2,
                      child: TextField(
                        controller: _kycNumCtrl,
                        decoration: const InputDecoration(labelText: 'KYC Number'),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                OutlinedButton.icon(
                  onPressed: () async {
                    final picked = await ImagePicker().pickImage(
                      source: ImageSource.gallery,
                      imageQuality: 85,
                    );
                    if (picked != null) {
                      setState(() => _newKycFile = File(picked.path));
                    }
                  },
                  icon: const Icon(Icons.badge_outlined),
                  label: Text(_newKycFile != null
                      ? 'New KYC Doc: ${_newKycFile!.path.split('/').last}'
                      : (kycUrl.isNotEmpty ? 'Replace KYC Document' : 'Upload PAN / Aadhaar')),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _passCtrl,
                  obscureText: true,
                  decoration: const InputDecoration(labelText: 'New Password (Optional)'),
                ),
                const SizedBox(height: 16),
                ElevatedButton(
                  onPressed: _saving ? null : _save,
                  child: _saving
                      ? const SizedBox(
                          height: 20,
                          width: 20,
                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                        )
                      : const Text('Save Profile & KYC'),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        if (_company != null)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Support & Payment Info', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                  const Divider(height: 16),
                  if ((_company!['email'] ?? '').toString().isNotEmpty)
                    Text('Support Email: ${_company!['email']}'),
                  if ((_company!['mobile'] ?? '').toString().isNotEmpty)
                    Text('Helpline: ${_company!['mobile']}'),
                  if ((_company!['site_url'] ?? '').toString().isNotEmpty)
                    Text('Website: ${_company!['site_url']}'),
                  if ((_company!['payment_qr_url'] ?? '').toString().isNotEmpty) ...[
                    const SizedBox(height: 10),
                    Center(
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(8),
                        child: Image.network(
                          _company!['payment_qr_url'].toString(),
                          height: 140,
                          fit: BoxFit.contain,
                          errorBuilder: (_, _, _) => const SizedBox.shrink(),
                        ),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        const SizedBox(height: 14),
        OutlinedButton.icon(
          style: OutlinedButton.styleFrom(foregroundColor: AppTheme.danger),
          onPressed: () => SessionManager.instance.logout(),
          icon: const Icon(Icons.logout),
          label: const Text('Logout'),
        ),
      ],
    );
  }
}
