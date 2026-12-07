import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:hashir_app/ui/common/loading_view.dart';
import 'state/auth_provider.dart';
import 'ui/auth/login_screen.dart';
import 'ui/shell/app_shell.dart';

/// "Mosque Login" entry point — pushed from the consumer app's Profile
/// screen. Routes to the login form or straight to the signage dashboard
/// based on MosqueAuthProvider's session state (registered app-wide in
/// main.dart, same as every other provider here, so it — and
/// DisplayAppServices/ScreensProvider — stay reachable from any screen this
/// pushes further, not just this one). Mirrors what the standalone display
/// app's own AuthGate did as a whole separate app's home screen.
class MosqueAdminEntryScreen extends StatelessWidget {
  const MosqueAdminEntryScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Consumer<MosqueAuthProvider>(
      builder: (context, auth, _) {
        switch (auth.status) {
          case MosqueAuthStatus.unknown:
            return const Scaffold(body: LoadingView());
          case MosqueAuthStatus.unauthenticated:
            return const MosqueLoginScreen();
          case MosqueAuthStatus.authenticated:
            return const MosqueAdminShell();
        }
      },
    );
  }
}
