# Flutter / engine
-keep class io.flutter.app.** { *; }
-keep class io.flutter.plugin.** { *; }
-keep class io.flutter.util.** { *; }
-keep class io.flutter.view.** { *; }
-keep class io.flutter.** { *; }
-keep class io.flutter.plugins.** { *; }

# Mantém anotações e assinaturas genéricas (reflexão de plugins)
-keepattributes *Annotation*
-keepattributes Signature
-keepattributes EnclosingMethod
-keepattributes InnerClasses

# flutter_secure_storage usa o Keystore do Android; nada a ofuscar de especial,
# mas evitamos remover classes referenciadas por reflexão.
-keep class androidx.security.crypto.** { *; }

# Suprime warnings de classes opcionais ausentes (Play Core etc.)
-dontwarn com.google.android.play.core.**
