import 'package:go_router/go_router.dart';

import 'screens/discover_screen.dart';
import 'screens/game_detail_screen.dart';
import 'screens/home_screen.dart';
import 'screens/library_screen.dart';
import 'screens/login_screen.dart';
import 'screens/profile_screen.dart';
import 'screens/search_screen.dart';
import 'screens/shell_screen.dart';
import 'state/auth_controller.dart';

GoRouter buildRouter(AuthController auth) {
  return GoRouter(
    initialLocation: '/',
    refreshListenable: auth,
    redirect: (context, state) {
      final authed = auth.status == AuthStatus.authenticated;
      final atLogin = state.matchedLocation == '/login';
      if (!authed) return atLogin ? null : '/login';
      if (authed && atLogin) return '/';
      return null;
    },
    routes: [
      GoRoute(path: '/login', builder: (_, __) => const LoginScreen()),
      GoRoute(path: '/jogo/:tid', builder: (_, s) => GameDetailScreen(titleId: s.pathParameters['tid']!)),
      GoRoute(path: '/buscar', builder: (_, __) => const SearchScreen()),
      ShellRoute(
        builder: (_, __, child) => ShellScreen(child: child),
        routes: [
          GoRoute(path: '/', builder: (_, __) => const HomeScreen()),
          GoRoute(path: '/descobrir', builder: (_, __) => const DiscoverScreen()),
          GoRoute(path: '/biblioteca', builder: (_, __) => const LibraryScreen()),
          GoRoute(path: '/perfil', builder: (_, __) => const ProfileScreen()),
        ],
      ),
    ],
  );
}
