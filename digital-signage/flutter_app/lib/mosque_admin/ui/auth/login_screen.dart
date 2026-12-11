import 'package:flutter/material.dart';
import '../player/player_screen.dart';
import 'package:provider/provider.dart';
import '../../core/theme/app_theme.dart';
import '../../state/auth_provider.dart';

class MosqueLoginScreen extends StatefulWidget {
  const MosqueLoginScreen({super.key});

  @override
  State<MosqueLoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<MosqueLoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _usernameController = TextEditingController();
  final _passwordController = TextEditingController();
  bool _obscure = true;

  @override
  void dispose() {
    _usernameController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    final auth = context.read<MosqueAuthProvider>();
    final ok = await auth.login(_usernameController.text.trim(), _passwordController.text);
    if (!ok && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(auth.error ?? 'Login failed.')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<MosqueAuthProvider>();
    return Scaffold(
      backgroundColor: DisplayColors.background,
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 400),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Icon(Icons.mosque_rounded, size: 56, color: DisplayColors.primary),
                    const SizedBox(height: 16),
                    Text('The Hashir', style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.bold), textAlign: TextAlign.center),
                    const Text('Digital Signage for your mosque', textAlign: TextAlign.center, style: TextStyle(color: DisplayColors.textMuted)),
                    const SizedBox(height: 32),
                    TextFormField(
                      controller: _usernameController,
                      decoration: const InputDecoration(labelText: 'Mosque / venue username', prefixIcon: Icon(Icons.person_outline)),
                      textInputAction: TextInputAction.next,
                      validator: (v) => (v == null || v.trim().isEmpty) ? 'Enter your username' : null,
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: _passwordController,
                      obscureText: _obscure,
                      decoration: InputDecoration(
                        labelText: 'Password',
                        prefixIcon: const Icon(Icons.lock_outline),
                        suffixIcon: IconButton(
                          icon: Icon(_obscure ? Icons.visibility_off : Icons.visibility),
                          onPressed: () => setState(() => _obscure = !_obscure),
                        ),
                      ),
                      onFieldSubmitted: (_) => _submit(),
                      validator: (v) => (v == null || v.isEmpty) ? 'Enter your password' : null,
                    ),
                    const SizedBox(height: 24),
                    ElevatedButton(
                      onPressed: auth.isLoading ? null : _submit,
                      child: auth.isLoading
                          ? const SizedBox(height: 20, width: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                          : const Text('Sign in'),
                    ),
                    const SizedBox(height: 12),
                    const Text(
                      'Use the same username/password as your mosque\'s The Hashir account.',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: DisplayColors.textMuted, fontSize: 12),
                    ),
                    const SizedBox(height: 28),
                    const Divider(),
                    const SizedBox(height: 8),
                    // A TV / tablet that only plays a screen doesn't sign in:
                    // it pairs with the code from "Connect a TV".
                    OutlinedButton.icon(
                      onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const SignagePlayerScreen())),
                      icon: const Icon(Icons.tv_rounded),
                      label: const Text('Use this device as a display'),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
