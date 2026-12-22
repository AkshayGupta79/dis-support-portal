import 'dart:io';

import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/app_theme.dart';
import '../../core/session_manager.dart';

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _formKey = GlobalKey<FormState>();
  final _fnameCtrl = TextEditingController();
  final _lnameCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _mobileCtrl = TextEditingController();
  final _passCtrl = TextEditingController();
  final _addressCtrl = TextEditingController();
  final _refCtrl = TextEditingController();
  final _companyNameCtrl = TextEditingController();
  final _companyAddrCtrl = TextEditingController();
  final _kycNumberCtrl = TextEditingController();

  String _type = 'direct_user';
  String _kycType = 'PAN';
  File? _kycFile;
  bool _loading = false;

  @override
  void dispose() {
    _fnameCtrl.dispose();
    _lnameCtrl.dispose();
    _emailCtrl.dispose();
    _mobileCtrl.dispose();
    _passCtrl.dispose();
    _addressCtrl.dispose();
    _refCtrl.dispose();
    _companyNameCtrl.dispose();
    _companyAddrCtrl.dispose();
    _kycNumberCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickKyc() async {
    final picked = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      imageQuality: 85,
    );
    if (picked != null) {
      setState(() => _kycFile = File(picked.path));
    }
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _loading = true);
    try {
      await SessionManager.instance.register(
        fname: _fnameCtrl.text,
        lname: _lnameCtrl.text,
        email: _emailCtrl.text,
        mobile: _mobileCtrl.text,
        password: _passCtrl.text,
        type: _type,
        address: _addressCtrl.text,
        referenceName: _refCtrl.text,
        companyName: _companyNameCtrl.text,
        companyAddress: _companyAddrCtrl.text,
        kycDocType: _kycType,
        kycDocNumber: _kycNumberCtrl.text,
        kycDocFile: _kycFile,
      );
      if (mounted) Navigator.of(context).pop();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Create Client Account')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Form(
              key: _formKey,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  SegmentedButton<String>(
                    segments: const [
                      ButtonSegment(value: 'direct_user', label: Text('Direct User')),
                      ButtonSegment(value: 'company_user', label: Text('Company User')),
                    ],
                    selected: {_type},
                    onSelectionChanged: (s) => setState(() => _type = s.first),
                  ),
                  const SizedBox(height: 16),
                  Row(
                    children: [
                      Expanded(
                        child: TextFormField(
                          controller: _fnameCtrl,
                          decoration: const InputDecoration(labelText: 'First Name *'),
                          validator: (v) => (v == null || v.trim().isEmpty) ? 'Required' : null,
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextFormField(
                          controller: _lnameCtrl,
                          decoration: const InputDecoration(labelText: 'Last Name *'),
                          validator: (v) => (v == null || v.trim().isEmpty) ? 'Required' : null,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _emailCtrl,
                    keyboardType: TextInputType.emailAddress,
                    decoration: const InputDecoration(labelText: 'Email *'),
                    validator: (v) => (v == null || !v.contains('@')) ? 'Valid email required' : null,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _mobileCtrl,
                    keyboardType: TextInputType.phone,
                    decoration: const InputDecoration(labelText: '10-Digit Mobile *'),
                    validator: (v) {
                      final digits = (v ?? '').replaceAll(RegExp(r'\D'), '');
                      if (digits.length < 10) return 'Valid 10-digit mobile required';
                      return null;
                    },
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _passCtrl,
                    obscureText: true,
                    decoration: const InputDecoration(labelText: 'Password (min 6 chars) *'),
                    validator: (v) => (v == null || v.length < 6) ? 'Min 6 characters' : null,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _addressCtrl,
                    maxLines: 2,
                    decoration: const InputDecoration(labelText: 'Address'),
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _refCtrl,
                    decoration: const InputDecoration(labelText: 'Reference Name (Optional)'),
                  ),
                  if (_type == 'company_user') ...[
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _companyNameCtrl,
                      decoration: const InputDecoration(labelText: 'Company Name'),
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _companyAddrCtrl,
                      maxLines: 2,
                      decoration: const InputDecoration(labelText: 'Company Address'),
                    ),
                  ],
                  const SizedBox(height: 16),
                  const Text('KYC Verification (PAN / Aadhaar)', style: TextStyle(fontWeight: FontWeight.w700)),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          initialValue: _kycType,
                          decoration: const InputDecoration(labelText: 'Doc Type'),
                          items: const [
                            DropdownMenuItem(value: 'PAN', child: Text('PAN Card')),
                            DropdownMenuItem(value: 'AADHAAR', child: Text('Aadhaar')),
                          ],
                          onChanged: (v) => setState(() => _kycType = v ?? 'PAN'),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        flex: 2,
                        child: TextFormField(
                          controller: _kycNumberCtrl,
                          decoration: const InputDecoration(labelText: 'Document Number'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  OutlinedButton.icon(
                    onPressed: _pickKyc,
                    icon: const Icon(Icons.upload_file),
                    label: Text(_kycFile == null
                        ? 'Upload PAN / Aadhaar Photo (Optional)'
                        : 'Selected: ${_kycFile!.path.split('/').last}'),
                  ),
                  const SizedBox(height: 20),
                  ElevatedButton(
                    onPressed: _loading ? null : _submit,
                    child: _loading
                        ? const SizedBox(
                            height: 20,
                            width: 20,
                            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                          )
                        : const Text('Register & Continue'),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
