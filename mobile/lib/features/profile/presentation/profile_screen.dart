import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/widgets/avatar_circle.dart';
import '../../../core/widgets/status_badge.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/domain/auth_user.dart';

/// Pestaña "Mi perfil" (diseño 9): cabecera del ciudadano, avisos legales y
/// cierre de sesión.
class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final AuthUser? user = ref.watch(authControllerProvider).value;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Mi perfil'),
        actions: [
          IconButton(
            tooltip: 'Configuración',
            icon: const Icon(Icons.settings_outlined),
            onPressed: () => ScaffoldMessenger.of(context).showSnackBar(
              const SnackBar(content: Text('Configuración disponible próximamente.')),
            ),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(AppSpacing.lg, AppSpacing.sm, AppSpacing.lg, AppSpacing.xxl),
        children: [
          Row(
            children: [
              AvatarCircle(
                label: user?.initials ?? '?',
                size: 64,
                background: AppColors.primaryContainer,
                foreground: AppColors.onPrimaryContainer,
              ),
              const SizedBox(width: AppSpacing.lg),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(user?.name ?? 'Ciudadano', style: AppTypography.titleMd),
                    const SizedBox(height: AppSpacing.xs),
                    StatusBadge(
                      label: user == null ? 'Sesión no iniciada' : 'Ciudadano verificado',
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xl),
          Text('Privacidad', style: AppTypography.titleLg),
          const SizedBox(height: AppSpacing.md),
          _LinkRow(
            label: 'Aviso de privacidad',
            onTap: () => _showLegal(context, 'Aviso de privacidad', _privacyNotice),
          ),
          const SizedBox(height: AppSpacing.sm),
          _LinkRow(
            label: 'Términos de uso',
            onTap: () => _showLegal(context, 'Términos de uso', _termsNotice),
          ),
          const SizedBox(height: AppSpacing.xl),
          InkWell(
            borderRadius: BorderRadius.circular(12),
            onTap: () async {
              await ref.read(authControllerProvider.notifier).logout();
              if (context.mounted) context.go('/login');
            },
            child: Container(
              padding: const EdgeInsets.all(AppSpacing.lg),
              decoration: BoxDecoration(
                color: AppColors.surface,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: AppColors.outlineVariant),
              ),
              child: Row(
                children: [
                  const Icon(Icons.logout_rounded, size: 20, color: AppColors.error),
                  const SizedBox(width: AppSpacing.md),
                  Text('Cerrar sesión', style: AppTypography.labelLg.copyWith(color: AppColors.error)),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  void _showLegal(BuildContext context, String title, String body) {
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        backgroundColor: AppColors.surface,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: Text(title, style: AppTypography.titleLg),
        content: Text(body, style: AppTypography.bodyMd),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Cerrar')),
        ],
      ),
    );
  }
}

class _LinkRow extends StatelessWidget {
  const _LinkRow({required this.label, required this.onTap});

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.all(AppSpacing.lg),
        decoration: BoxDecoration(
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: AppColors.outlineVariant),
        ),
        child: Row(
          children: [
            Expanded(child: Text(label, style: AppTypography.bodyMd)),
            const Icon(Icons.chevron_right_rounded, size: 20, color: AppColors.textMuted),
          ],
        ),
      ),
    );
  }
}

const String _privacyNotice =
    'DemocraciaGT publica únicamente información de interés público de las candidaturas. '
    'No mostramos DPI, datos de contacto privados ni información de terceros. '
    'Las reseñas se publican de forma anónima y pasan por moderación.';

const String _termsNotice =
    'El uso de la aplicación implica respetar a las demás personas usuarias: no se permiten '
    'acusaciones sin fundamento, contenido de odio ni suplantación de identidad. '
    'La información electoral se ofrece como referencia y no sustituye a las fuentes oficiales.';
