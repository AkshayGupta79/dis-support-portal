import 'package:material_ui/material_ui.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';
import '../../core/api_client.dart';

class DiagnoseScreen extends StatefulWidget {
  final String ticketId;
  const DiagnoseScreen({super.key, required this.ticketId});

  @override
  State<DiagnoseScreen> createState() => _DiagnoseScreenState();
}

class _DiagnoseScreenState extends State<DiagnoseScreen> {
  final _notesCtrl = TextEditingController();
  final _errorCtrl = TextEditingController();
  final _resCtrl = TextEditingController();
  final _partsCtrl = TextEditingController();
  final _costCtrl = TextEditingController(text: '0');

  String _hwCategory = 'Laptop';
  String _outcome = 'resolved';
  final List<XFile> _files = [];
  bool _submitting = false;

  static const _categories = ['RAM', 'SSD', 'CCTV', 'Laptop', 'Keyboard', 'Mouse', 'Stand', 'Other'];

  @override
  void dispose() {
    _notesCtrl.dispose();
    _errorCtrl.dispose();
    _resCtrl.dispose();
    _partsCtrl.dispose();
    _costCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickPhoto(ImageSource src) async {
    final picker = ImagePicker();
    final picked = await picker.pickImage(source: src, imageQuality: 80);
    if (picked != null) {
      setState(() => _files.add(picked));
    }
  }

  Future<void> _submit() async {
    if (_notesCtrl.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Diagnosis notes are required.')),
      );
      return;
    }
    setState(() => _submitting = true);
    try {
      final multipartFiles = <http.MultipartFile>[];
      for (final f in _files) {
        multipartFiles.add(await http.MultipartFile.fromPath('evidence_files[]', f.path));
      }
      await ApiClient.postMultipart(
        '/diagnosis/create.php',
        fields: {
          'ticket_id': widget.ticketId,
          'hardware_category': _hwCategory,
          'diagnosis_notes': _notesCtrl.text.trim(),
          'error_description': _errorCtrl.text.trim(),
          'resolution_notes': _resCtrl.text.trim(),
          'outcome': _outcome,
          'parts_description': _partsCtrl.text.trim(),
          'estimated_cost': _costCtrl.text.trim(),
        },
        files: multipartFiles,
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Diagnosis submitted (+10 reward points)!')),
      );
      Navigator.pop(context, true);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('On-Site Diagnosis • ${widget.ticketId}')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          DropdownButtonFormField<String>(
            initialValue: _hwCategory,
            decoration: const InputDecoration(labelText: 'Hardware Category'),
            items: _categories.map((c) => DropdownMenuItem(value: c, child: Text(c))).toList(),
            onChanged: (v) => setState(() => _hwCategory = v ?? 'Other'),
          ),
          const SizedBox(height: 14),
          DropdownButtonFormField<String>(
            initialValue: _outcome,
            decoration: const InputDecoration(labelText: 'Diagnosis Outcome'),
            items: const [
              DropdownMenuItem(value: 'resolved', child: Text('Resolved On-Site')),
              DropdownMenuItem(value: 'parts_required', child: Text('Parts Required')),
              DropdownMenuItem(value: 'escalated', child: Text('Escalated')),
            ],
            onChanged: (v) => setState(() => _outcome = v ?? 'resolved'),
          ),
          const SizedBox(height: 14),
          TextField(
            controller: _notesCtrl,
            maxLines: 3,
            decoration: const InputDecoration(labelText: 'Diagnosis Notes *'),
          ),
          const SizedBox(height: 14),
          TextField(
            controller: _errorCtrl,
            maxLines: 2,
            decoration: const InputDecoration(labelText: 'Observed Fault / Error Description'),
          ),
          const SizedBox(height: 14),
          TextField(
            controller: _resCtrl,
            maxLines: 2,
            decoration: const InputDecoration(labelText: 'Resolution / Action Taken'),
          ),
          if (_outcome == 'parts_required') ...[
            const SizedBox(height: 14),
            TextField(
              controller: _partsCtrl,
              decoration: const InputDecoration(labelText: 'Required Parts Description'),
            ),
            const SizedBox(height: 14),
            TextField(
              controller: _costCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Estimated Cost (INR)'),
            ),
          ],
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: () => _pickPhoto(ImageSource.camera),
                  icon: const Icon(Icons.camera_alt_outlined),
                  label: const Text('Camera'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: () => _pickPhoto(ImageSource.gallery),
                  icon: const Icon(Icons.photo_library_outlined),
                  label: const Text('Gallery'),
                ),
              ),
            ],
          ),
          if (_files.isNotEmpty) ...[
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: _files
                  .asMap()
                  .entries
                  .map((e) => Chip(
                        label: Text('Photo ${e.key + 1}', style: const TextStyle(fontSize: 12)),
                        onDeleted: () => setState(() => _files.removeAt(e.key)),
                      ))
                  .toList(),
            ),
          ],
          const SizedBox(height: 22),
          ElevatedButton.icon(
            onPressed: _submitting ? null : _submit,
            icon: const Icon(Icons.check_circle_outline),
            label: _submitting
                ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                : const Text('Submit Diagnosis (+10 pts)'),
          ),
        ],
      ),
    );
  }
}
