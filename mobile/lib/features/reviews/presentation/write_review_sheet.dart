import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/widgets/avatar_circle.dart';
import '../../../core/widgets/rating_stars.dart';
import '../../candidates/application/candidates_controller.dart';
import '../../candidates/domain/candidate.dart';
import '../application/my_reviews_controller.dart';

/// Hoja "Escribir reseña" (diseño 6a): calificación 1–5 + texto moderado.
Future<bool?> showWriteReviewSheet(BuildContext context, Candidate candidate) {
  return showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    backgroundColor: AppColors.surface,
    shape: const RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
    ),
    builder: (context) => Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: _WriteReviewSheet(candidate: candidate),
    ),
  );
}

class _WriteReviewSheet extends ConsumerStatefulWidget {
  const _WriteReviewSheet({required this.candidate});

  final Candidate candidate;

  @override
  ConsumerState<_WriteReviewSheet> createState() => _WriteReviewSheetState();
}

class _WriteReviewSheetState extends ConsumerState<_WriteReviewSheet> {
  final TextEditingController _body = TextEditingController();
  int _rating = 0;
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    _body.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_rating == 0) {
      setState(() => _error = 'Selecciona una calificación de 1 a 5 estrellas.');
      return;
    }
    if (_body.text.trim().length < 10) {
      setState(() => _error = 'Escribe al menos 10 caracteres.');
      return;
    }

    setState(() {
      _saving = true;
      _error = null;
    });

    try {
      await ref.read(myReviewsControllerProvider.notifier).submit(
            candidateId: widget.candidate.id,
            rating: _rating,
            body: _body.text,
          );
      ref.invalidate(candidateDetailProvider(widget.candidate.slug));
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } on ApiException catch (error) {
      setState(() {
        _saving = false;
        _error = error.firstErrorFor('body') ??
            error.firstErrorFor('candidate_id') ??
            error.message;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(AppSpacing.lg, AppSpacing.lg, AppSpacing.lg, AppSpacing.lg),
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 36,
                  height: 4,
                  decoration: BoxDecoration(
                    color: AppColors.outline,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              ),
              const SizedBox(height: AppSpacing.lg),
              Text('Escribir reseña', style: AppTypography.titleLg),
              const SizedBox(height: AppSpacing.md),
              Container(
                padding: const EdgeInsets.all(AppSpacing.md),
                decoration: BoxDecoration(
                  color: AppColors.background,
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: AppColors.outlineVariant),
                ),
                child: Row(
                  children: [
                    AvatarCircle(label: _initials(widget.candidate.fullName), size: 40),
                    const SizedBox(width: AppSpacing.md),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(widget.candidate.fullName, style: AppTypography.titleMd),
                          if (widget.candidate.party != null)
                            Text(
                              '${widget.candidate.party!.acronym} · ${widget.candidate.officeLabel}',
                              style: AppTypography.labelMd.copyWith(color: AppColors.textMuted),
                            ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: AppSpacing.lg),
              Text('Tu calificación', style: AppTypography.labelLg),
              const SizedBox(height: AppSpacing.xs),
              RatingInput(value: _rating, onChanged: (value) => setState(() => _rating = value)),
              const SizedBox(height: AppSpacing.lg),
              TextField(
                controller: _body,
                minLines: 4,
                maxLines: 6,
                maxLength: 5000,
                style: AppTypography.bodyLg,
                decoration: const InputDecoration(
                  hintText: 'Comparte tu opinión sobre la gestión pública de este candidato. '
                      'Evita acusaciones sin pruebas.',
                ),
              ),
              Text(
                'Las reseñas son moderadas antes de publicarse. No se permiten acusaciones de delitos '
                'sin fundamento.',
                style: AppTypography.labelSm,
              ),
              if (_error != null) ...[
                const SizedBox(height: AppSpacing.md),
                Text(_error!, style: AppTypography.labelMd.copyWith(color: AppColors.error)),
              ],
              const SizedBox(height: AppSpacing.lg),
              FilledButton(
                onPressed: _saving ? null : _submit,
                child: _saving
                    ? const SizedBox(
                        width: 20,
                        height: 20,
                        child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                      )
                    : const Text('Enviar reseña'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

String _initials(String name) {
  final List<String> parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
  if (parts.isEmpty) return '?';
  if (parts.length == 1) return parts.first.substring(0, 1).toUpperCase();
  return (parts.first.substring(0, 1) + parts[1].substring(0, 1)).toUpperCase();
}
