import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../application/auth_controller.dart';

/// Pantalla de acceso (diseño 2a) con variante de registro (2b) en la misma hoja.
class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();
  final TextEditingController _name = TextEditingController();
  final TextEditingController _email = TextEditingController();
  final TextEditingController _password = TextEditingController();
  final TextEditingController _confirm = TextEditingController();

  bool _isRegister = false;
  bool _obscure = true;
  String? _serverError;

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _serverError = null);
    if (!(_formKey.currentState?.validate() ?? false)) return;

    final AuthController controller = ref.read(authControllerProvider.notifier);
    if (_isRegister) {
      await controller.register(
        name: _name.text.trim(),
        email: _email.text.trim(),
        password: _password.text,
        passwordConfirmation: _confirm.text,
      );
    } else {
      await controller.login(email: _email.text.trim(), password: _password.text);
    }

    if (!mounted) return;
    final AsyncValue<Object?> state = ref.read(authControllerProvider);
    if (state.hasError) {
      final Object error = state.error!;
      setState(() {
        _serverError = error is ApiException ? error.message : 'No se pudo iniciar sesión.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final AsyncValue<Object?> auth = ref.watch(authControllerProvider);
    final bool isLoading = auth.isLoading;

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(horizontal: AppSpacing.xl, vertical: AppSpacing.xl),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Container(
                        width: 28,
                        height: 28,
                        decoration: BoxDecoration(
                          color: AppColors.primary,
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: const Icon(Icons.how_to_vote_rounded, size: 18, color: Colors.white),
                      ),
                      const SizedBox(width: AppSpacing.sm),
                      Text('DemocraciaGT', style: AppTypography.titleMd.copyWith(color: AppColors.primary)),
                    ],
                  ),
                  const SizedBox(height: AppSpacing.xl),
                  Text(
                    _isRegister ? 'Crea tu cuenta' : 'Bienvenido',
                    style: AppTypography.headlineMd,
                  ),
                  const SizedBox(height: AppSpacing.xs),
                  Text(
                    _isRegister
                        ? 'Regístrate para calificar a tus candidatos.'
                        : 'Información cívica verificada para Guatemala.',
                    style: AppTypography.bodyMd.copyWith(color: AppColors.textMuted),
                  ),
                  const SizedBox(height: AppSpacing.xl),
                  Form(
                    key: _formKey,
                    child: Column(
                      children: [
                        if (_isRegister) ...[
                          TextFormField(
                            controller: _name,
                            textInputAction: TextInputAction.next,
                            style: AppTypography.bodyMd,
                            decoration: const InputDecoration(labelText: 'Nombre completo'),
                            validator: (value) =>
                                (value == null || value.trim().length < 3) ? 'Escribe tu nombre' : null,
                          ),
                          const SizedBox(height: AppSpacing.md),
                        ],
                        TextFormField(
                          controller: _email,
                          keyboardType: TextInputType.emailAddress,
                          textInputAction: TextInputAction.next,
                          autofillHints: const [AutofillHints.email],
                          style: AppTypography.bodyMd,
                          decoration: const InputDecoration(labelText: 'Correo electrónico'),
                          validator: (value) {
                            final String email = (value ?? '').trim();
                            if (email.isEmpty) return 'Escribe tu correo';
                            if (!RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(email)) {
                              return 'Correo no válido';
                            }
                            return null;
                          },
                        ),
                        const SizedBox(height: AppSpacing.md),
                        TextFormField(
                          controller: _password,
                          obscureText: _obscure,
                          textInputAction: TextInputAction.done,
                          style: AppTypography.bodyMd,
                          decoration: InputDecoration(
                            labelText: 'Contraseña',
                            suffixIcon: IconButton(
                              tooltip: _obscure ? 'Mostrar contraseña' : 'Ocultar contraseña',
                              icon: Icon(
                                _obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined,
                                size: 20,
                              ),
                              onPressed: () => setState(() => _obscure = !_obscure),
                            ),
                          ),
                          validator: (value) =>
                              (value == null || value.length < 8) ? 'Mínimo 8 caracteres' : null,
                          onFieldSubmitted: (_) => _submit(),
                        ),
                        if (_isRegister) ...[
                          const SizedBox(height: AppSpacing.md),
                          TextFormField(
                            controller: _confirm,
                            obscureText: _obscure,
                            style: AppTypography.bodyMd,
                            decoration: const InputDecoration(labelText: 'Confirmar contraseña'),
                            validator: (value) =>
                                value != _password.text ? 'Las contraseñas no coinciden' : null,
                          ),
                        ],
                      ],
                    ),
                  ),
                  if (_serverError != null) ...[
                    const SizedBox(height: AppSpacing.md),
                    Container(
                      padding: const EdgeInsets.all(AppSpacing.md),
                      decoration: BoxDecoration(
                        color: AppColors.errorContainer,
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Row(
                        children: [
                          const Icon(Icons.error_outline_rounded, size: 18, color: AppColors.error),
                          const SizedBox(width: AppSpacing.sm),
                          Expanded(
                            child: Text(
                              _serverError!,
                              style: AppTypography.labelMd.copyWith(color: AppColors.error),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                  const SizedBox(height: AppSpacing.xl),
                  FilledButton(
                    onPressed: isLoading ? null : _submit,
                    child: isLoading
                        ? const SizedBox(
                            width: 20,
                            height: 20,
                            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                          )
                        : Text(_isRegister ? 'Crear cuenta' : 'Iniciar sesión'),
                  ),
                  if (!_isRegister) ...[
                    const SizedBox(height: AppSpacing.lg),
                    Row(
                      children: [
                        const Expanded(child: Divider()),
                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md),
                          child: Text('o', style: AppTypography.labelSm),
                        ),
                        const Expanded(child: Divider()),
                      ],
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    OutlinedButton.icon(
                      onPressed: null, // Deshabilitado: aún no hay OAuth configurado.
                      icon: const Icon(Icons.g_mobiledata_rounded, size: 26),
                      label: const Text('Continuar con Google'),
                    ),
                  ],
                  const SizedBox(height: AppSpacing.xl),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Flexible(
                        child: Text(
                          _isRegister ? '¿Ya tienes cuenta?' : '¿No tienes cuenta?',
                          style: AppTypography.bodyMd.copyWith(color: AppColors.textMuted),
                          textAlign: TextAlign.end,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                      TextButton(
                        onPressed: isLoading
                            ? null
                            : () => setState(() {
                                  _isRegister = !_isRegister;
                                  _serverError = null;
                                }),
                        child: Text(
                          _isRegister ? 'Inicia sesión' : 'Regístrate',
                          style: AppTypography.labelLg.copyWith(color: AppColors.primary),
                        ),
                      ),
                    ],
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
