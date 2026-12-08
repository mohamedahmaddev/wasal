import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'api/api_client.dart';
import 'app_state.dart';
import 'push/deep_link.dart';
import 'push/push_service.dart';
import 'calls/call_manager.dart';
import 'screens/call_screen.dart';
import 'screens/home_shell.dart';
import 'screens/login_screen.dart';
import 'strings.dart';
import 'theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final state = AppState(api: ApiClient());
  await state.load();
  if (state.signedIn) {
    // Already signed in from last time: the phone can start listening again.
    await PushService.start(state.api);
  }
  runApp(WasalApp(state: state));
}

class WasalApp extends StatelessWidget {
  const WasalApp({super.key, required this.state, this.fontFamily, this.fontFamilyFallback});

  final AppState state;

  /// Only set by the golden tests; the shipped app uses the platform font.
  final String? fontFamily;
  final List<String>? fontFamilyFallback;

  @override
  Widget build(BuildContext context) {
    return AppScope(
      state: state,
      child: AnimatedBuilder(
        animation: state,
        builder: (context, _) {
          final t = T(state.lang);
          return MaterialApp(
            title: t('app'),
            navigatorKey: DeepLink.navigatorKey,
            debugShowCheckedModeBanner: false,
            locale: Locale(state.lang),
            supportedLocales: const [Locale('ar'), Locale('en')],
            localizationsDelegates: const [
              GlobalMaterialLocalizations.delegate,
              GlobalWidgetsLocalizations.delegate,
              GlobalCupertinoLocalizations.delegate,
            ],
            theme: wasalTheme(Brightness.light, fontFamily: fontFamily, fontFamilyFallback: fontFamilyFallback),
            darkTheme: wasalTheme(Brightness.dark, fontFamily: fontFamily, fontFamilyFallback: fontFamilyFallback),
            themeMode: switch (state.themeMode) {
              'light' => ThemeMode.light,
              'system' => ThemeMode.system,
              _ => ThemeMode.dark,
            },
            builder: (context, child) => AuroraBackground(child: child ?? const SizedBox.shrink()),
            home: state.signedIn
                ? CallHost(manager: CallManager.of(state.api), child: const HomeShell())
                : const LoginScreen(),
          );
        },
      ),
    );
  }
}
