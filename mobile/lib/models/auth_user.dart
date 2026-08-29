/// Usuário autenticado (resumo).
class AuthUser {
  final int id;
  final String name;
  final String? email;
  final String? avatarUrl;

  const AuthUser({required this.id, required this.name, this.email, this.avatarUrl});

  factory AuthUser.fromJson(Map<String, dynamic> j) {
    return AuthUser(
      id: (j['id'] is num) ? (j['id'] as num).toInt() : int.tryParse('${j['id']}') ?? 0,
      name: (j['name'] ?? 'Jogador').toString(),
      email: j['email']?.toString(),
      avatarUrl: (j['avatar_url'] ?? j['avatar'])?.toString(),
    );
  }
}
