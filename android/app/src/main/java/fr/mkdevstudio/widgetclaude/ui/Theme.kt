package fr.mkdevstudio.widgetclaude.ui

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

val Accent = Color(0xFFE8875F)
val Low = Color(0xFF6CC28F)
val Mid = Color(0xFFE9B44C)
val High = Color(0xFFEF6B5B)
val Track = Color(0xFF2F3542)
val Muted = Color(0xFFA3A8B4)

private val colors = darkColorScheme(
    primary = Accent,
    onPrimary = Color(0xFF1B1208),
    background = Color(0xFF12151B),
    onBackground = Color(0xFFF2EFE9),
    surface = Color(0xFF1B1F27),
    onSurface = Color(0xFFF2EFE9),
    surfaceVariant = Color(0xFF232834),
    onSurfaceVariant = Muted,
    outline = Track,
    error = Color(0xFFFF8F80),
)

@Composable
fun WidgetClaudeTheme(content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = colors, content = content)
}
