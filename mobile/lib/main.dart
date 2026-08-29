import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'core/theme.dart';
import 'router.dart';
import 'screens/splash_screen.dart';
import 'state/auth_controller.dart';

void main() {
  runApp(const NpShopApp());
}

class NpShopApp extends StatelessWidget {
  const NpShopApp({super.key});

  @override
  Widget build(BuildContext context) {
    return ChangeNotifierProvider(
      create: (_) => AuthController()..bootstrap(),
      child: Consumer<AuthController>(
        builder: (context, auth, _) {
          if (auth.status == AuthStatus.unknown) {
            return MaterialApp(
              title: 'NPShop',
              debugShowCheckedModeBanner: false,
              theme: NpTheme.light(),
              darkTheme: NpTheme.dark(),
              themeMode: ThemeMode.system,
              home: const SplashScreen(),
            );
          }
          return MaterialApp.router(
            title: 'NPShop',
            debugShowCheckedModeBanner: false,
            theme: NpTheme.light(),
            darkTheme: NpTheme.dark(),
            themeMode: ThemeMode.system,
            routerConfig: buildRouter(auth),
          );
        },
      ),
    );
  }
}
