import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';

/// Two-step forgot-password flow matching thehashirapi's
/// auth/forgot_password.php (master prompt §26).
class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({super.key});

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  final _emailController = TextEditingController();
  final _tokenController = TextEditingController();
  final _newPasswordController = TextEditingController();
  bool _requested = false;
  bool _busy = false;

  Future<void> _requestReset() async {
    setState(() => _busy = true);
    try {
      await context.read<AppServices>().auth.requestPasswordReset(_emailController.text.trim());
      if (mounted) setState(() => _requested = true);
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _resetPassword() async {
    setState(() => _busy = true);
    try {
      await context.read<AppServices>().auth.resetPassword(email: _emailController.text.trim(), token: _tokenController.text.trim(), newPassword: _newPasswordController.text);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Password updated. Please log in.')));
        Navigator.of(context).pop();
      }
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Reset password')),
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              TextField(controller: _emailController, enabled: !_requested, decoration: const InputDecoration(labelText: 'Email')),
              const SizedBox(height: 16),
              if (!_requested)
                ElevatedButton(
                  onPressed: _busy ? null : _requestReset,
                  child: _busy ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : const Text('Send reset code'),
                )
              else ...[
                const Text('If that email is registered, a reset code has been sent. Enter it below along with a new password.'),
                const SizedBox(height: 16),
                TextField(controller: _tokenController, decoration: const InputDecoration(labelText: 'Reset code')),
                const SizedBox(height: 14),
                TextField(controller: _newPasswordController, obscureText: true, decoration: const InputDecoration(labelText: 'New password')),
                const SizedBox(height: 16),
                ElevatedButton(
                  onPressed: _busy ? null : _resetPassword,
                  child: _busy ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : const Text('Update password'),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
