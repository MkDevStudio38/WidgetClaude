package fr.mkdevstudio.widgetclaude.widget

import android.content.Context
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import fr.mkdevstudio.widgetclaude.data.ProfileUsage
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.map

/** Taille d'un widget, en cellules de l'écran d'accueil (largeur × hauteur). */
enum class WidgetFormat(val label: String, val styles: List<WidgetStyle>, val defaultStyle: WidgetStyle) {
    SMALL("1×1", listOf(WidgetStyle.TEXT, WidgetStyle.GAUGE, WidgetStyle.DOUBLE_GAUGE), WidgetStyle.DOUBLE_GAUGE),
    WIDE("2×1", listOf(WidgetStyle.TEXT, WidgetStyle.BARS, WidgetStyle.GAUGE, WidgetStyle.DOUBLE_GAUGE), WidgetStyle.TEXT),
    TALL("1×2", listOf(WidgetStyle.TEXT, WidgetStyle.GAUGE, WidgetStyle.DOUBLE_GAUGE), WidgetStyle.DOUBLE_GAUGE),
    LARGE("2×2", listOf(WidgetStyle.TEXT, WidgetStyle.BARS, WidgetStyle.GAUGE, WidgetStyle.DOUBLE_GAUGE), WidgetStyle.BARS),
}

enum class WidgetStyle(val label: String, val description: String) {
    TEXT("Texte", "Pourcentages seuls"),
    BARS("Barres", "Une barre horizontale par seuil"),
    GAUGE("Jauge simple", "Un anneau pour le seuil choisi"),
    DOUBLE_GAUGE("Jauge double", "Deux anneaux : 5 heures et 7 jours"),
}

/** Seuil affiché par les styles Texte et Jauge simple. */
enum class WidgetWindow(val label: String) {
    BOTH("5 heures et 7 jours"),
    FIVE_HOUR("5 heures"),
    SEVEN_DAY("7 jours"),
}

/** Disposition des deux anneaux du style Jauge double. */
enum class GaugeLayout(val label: String, val description: String) {
    AUTO("Automatique", "Imbriqués en 1×1, séparés sinon"),
    SEPARATE("Côte à côte", "Un anneau par seuil, côte à côte (ou l'un sous l'autre en hauteur)"),
    NESTED("Imbriqués", "Un anneau dans l'autre : 5 heures dehors, 7 jours dedans"),
}

enum class WidgetBackground(val label: String) {
    DARK("Sombre"),
    LIGHT("Clair"),
    TRANSPARENT("Transparent"),
    DYNAMIC("Couleurs du fond d'écran"),
}

/**
 * Réglages d'un widget posé sur l'écran d'accueil.
 * provider vide : toutes les IA. profile vide : premier profil (ou tous les profils qui tiennent en 2×2, styles Texte et Barres).
 */
data class WidgetConfig(
    val style: WidgetStyle,
    val window: WidgetWindow,
    val profile: String,
    val background: WidgetBackground,
    val layout: GaugeLayout = GaugeLayout.AUTO,
    val provider: String = "",
) {
    /** Profils que ce widget peut afficher. Une IA choisie n'est jamais remplacée par une autre. */
    fun select(profiles: List<ProfileUsage>): List<ProfileUsage> {
        val candidates = if (provider.isEmpty()) profiles else profiles.filter { it.provider == provider }
        if (profile.isEmpty()) return candidates
        return candidates.filter { it.profile == profile }.ifEmpty { candidates.take(1) }
    }

    /** Jauge double : anneaux l'un dans l'autre ? */
    fun nested(format: WidgetFormat): Boolean = when (layout) {
        GaugeLayout.AUTO -> format == WidgetFormat.SMALL
        GaugeLayout.NESTED -> true
        GaugeLayout.SEPARATE -> false
    }

    /** Le seuil choisi a-t-il un sens pour ce style ? (Jauge simple : un seul seuil.) */
    val effectiveWindow: WidgetWindow
        get() = when (style) {
            WidgetStyle.GAUGE -> if (window == WidgetWindow.BOTH) WidgetWindow.FIVE_HOUR else window
            WidgetStyle.TEXT -> window
            else -> WidgetWindow.BOTH
        }

    companion object {
        fun default(format: WidgetFormat) = WidgetConfig(format.defaultStyle, WidgetWindow.BOTH, "", WidgetBackground.DARK)

        /** Style ramené à un style permis par la taille (au cas où). */
        fun sanitize(config: WidgetConfig, format: WidgetFormat) =
            if (config.style in format.styles) config else config.copy(style = format.defaultStyle)
    }
}

private val Context.widgetConfigStore by preferencesDataStore(name = "widget_config")

/** Réglages de chaque widget, rangés par identifiant de widget Android. */
class WidgetConfigStore(private val context: Context) {
    private fun key(id: Int, name: String) = stringPreferencesKey("w${id}_$name")

    suspend fun get(appWidgetId: Int, format: WidgetFormat): WidgetConfig = flow(appWidgetId, format).first()

    /** Réglages du widget, relus à chaque modification (le widget se redessine aussitôt). */
    fun flow(appWidgetId: Int, format: WidgetFormat): Flow<WidgetConfig> = context.widgetConfigStore.data.map { prefs ->
        val default = WidgetConfig.default(format)
        fun <T : Enum<T>> read(name: String, values: Array<T>, fallback: T): T =
            prefs[key(appWidgetId, name)]?.let { v -> values.firstOrNull { it.name == v } } ?: fallback
        WidgetConfig.sanitize(
            WidgetConfig(
                style = read("style", WidgetStyle.entries.toTypedArray(), default.style),
                window = read("window", WidgetWindow.entries.toTypedArray(), default.window),
                profile = prefs[key(appWidgetId, "profile")] ?: default.profile,
                background = read("background", WidgetBackground.entries.toTypedArray(), default.background),
                layout = read("layout", GaugeLayout.entries.toTypedArray(), default.layout),
                provider = prefs[key(appWidgetId, "provider")] ?: default.provider,
            ),
            format,
        )
    }

    suspend fun save(appWidgetId: Int, config: WidgetConfig) {
        context.widgetConfigStore.edit { prefs ->
            prefs[key(appWidgetId, "style")] = config.style.name
            prefs[key(appWidgetId, "window")] = config.window.name
            prefs[key(appWidgetId, "profile")] = config.profile
            prefs[key(appWidgetId, "background")] = config.background.name
            prefs[key(appWidgetId, "layout")] = config.layout.name
            prefs[key(appWidgetId, "provider")] = config.provider
        }
    }

    suspend fun delete(appWidgetIds: IntArray) {
        context.widgetConfigStore.edit { prefs ->
            for (id in appWidgetIds) {
                listOf("style", "window", "profile", "background", "layout", "provider").forEach { prefs.remove(key(id, it)) }
            }
        }
    }
}
