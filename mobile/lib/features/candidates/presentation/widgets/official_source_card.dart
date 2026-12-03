import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../../core/theme/app_colors.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';

/// `consent-card` / `card-elevated` de trazabilidad: de dónde salió el dato público
/// y el botón "Ver fuente oficial" que abre la fuente en el navegador.
class OfficialSourceCard extends StatelessWidget {
  const OfficialSourceCard({
    super.key,
    required this.sourceUrl,
    this.sourceName,
    this.lastVerifiedAt,
    this.onLaunched,
    this.onError,
  });

  final String sourceUrl;
  final String? sourceName;
  final DateTime? lastVerifiedAt;
  final VoidCallback? onLaunched;
  final void Function(String message)? onError;

  Future<void> _openSource(BuildContext context) async {
    final Uri? uri = Uri.tryParse(sourceUrl.trim());

    if (uri == null || !uri.hasScheme) {
      onError?.call('La fuente oficial no tiene una URL válida.');
      return;
    }

    final bool opened = await launchUrl(uri, mode: LaunchMode.externalApplication);

    if (!context.mounted) return;

    if (opened) {
      onLaunched?.call();
    } else {
      onError?.call('No se pudo abrir la fuente oficial.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final String source = (sourceName ?? '').trim().isEmpty ? 'Fuente oficial' : sourceName!.trim();
    final String verified = lastVerifiedAt == null
        ? 'Datos de interés público'
        : 'Verificado el ${DateFormat("d 'de' MMMM 'de' y", 'es').format(lastVerifiedAt!.toLocal())}';

    return Container(
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.outlineVariant),
        boxShadow: AppColors.softShadow,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.verified_outlined, size: 18, color: AppColors.primary),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text('Fuente del dato', style: AppTypography.titleMd),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          Text(source, style: AppTypography.bodyMd),
          const SizedBox(height: 2),
          Text(verified, style: AppTypography.labelSm),
          const SizedBox(height: AppSpacing.md),
          OutlinedButton.icon(
            onPressed: () => _openSource(context),
            icon: const Icon(Icons.open_in_new_rounded, size: 18),
            label: const Text('Ver fuente oficial'),
          ),
        ],
      ),
    );
  }
}
