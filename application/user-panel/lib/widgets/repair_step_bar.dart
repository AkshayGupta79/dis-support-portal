import 'package:material_ui/material_ui.dart';

import '../core/app_theme.dart';

/// 6-step visual repair stage progress bar synced with ticket & linked Vendor stages.
class RepairStepBar extends StatelessWidget {
  final int currentStep;
  final String? vendorStatus;
  final bool compact;

  const RepairStepBar({
    super.key,
    required this.currentStep,
    this.vendorStatus,
    this.compact = false,
  });

  static const List<String> _labels = [
    'Logged',
    'Assigned',
    'Diagnosed',
    'Quoted',
    'Repaired',
    'Closed',
  ];

  static const Map<String, int> _vendorStepMap = {
    'assigned': 2,
    'diagnosed_quoted': 3,
    'ok_signal_sent': 4,
    'in_repair': 4,
    'completed_sent_to_office': 5,
    'received_at_office': 5,
  };

  static String vendorLabel(String status) {
    switch (status) {
      case 'assigned':
        return 'Vendor Assigned';
      case 'diagnosed_quoted':
        return 'Vendor Diagnosed & Quoted';
      case 'ok_signal_sent':
        return 'OK Signal Sent to Vendor';
      case 'in_repair':
        return 'Vendor Repair in Progress';
      case 'completed_sent_to_office':
        return 'Completed & Sent to Office';
      case 'received_at_office':
        return 'Received at Office';
      default:
        return status;
    }
  }

  @override
  Widget build(BuildContext context) {
    final vendorStep = vendorStatus != null ? (_vendorStepMap[vendorStatus!] ?? 0) : 0;
    final step = (vendorStep > currentStep ? vendorStep : currentStep).clamp(1, 6);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: List.generate(6, (i) {
            final idx = i + 1;
            final active = idx <= step;
            return Expanded(
              child: Container(
                height: compact ? 5 : 7,
                margin: EdgeInsets.only(right: i < 5 ? 4 : 0),
                decoration: BoxDecoration(
                  color: active ? AppTheme.primary : Colors.grey.shade300,
                  borderRadius: BorderRadius.circular(4),
                ),
              ),
            );
          }),
        ),
        const SizedBox(height: 6),
        if (!compact)
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: List.generate(6, (i) {
              final idx = i + 1;
              final active = idx <= step;
              return Text(
                _labels[i],
                style: TextStyle(
                  fontSize: 10,
                  fontWeight: idx == step ? FontWeight.w700 : FontWeight.w500,
                  color: active ? AppTheme.primary : Colors.grey.shade500,
                ),
              );
            }),
          )
        else
          Text(
            vendorStatus != null && vendorStatus!.isNotEmpty
                ? 'Stage $step/6: ${vendorLabel(vendorStatus!)}'
                : 'Stage $step/6: ${_labels[step - 1]}',
            style: TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w600,
              color: Colors.grey.shade600,
              fontFeatures: AppTheme.tabularNums,
            ),
          ),
      ],
    );
  }
}
