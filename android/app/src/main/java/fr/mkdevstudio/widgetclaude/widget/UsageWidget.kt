package fr.mkdevstudio.widgetclaude.widget

import android.content.Context
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.DpSize
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.glance.GlanceId
import androidx.glance.GlanceModifier
import androidx.glance.GlanceTheme
import androidx.glance.Image
import androidx.glance.ImageProvider
import androidx.glance.LocalSize
import androidx.glance.action.ActionParameters
import androidx.glance.action.clickable
import androidx.glance.appwidget.GlanceAppWidget
import androidx.glance.appwidget.GlanceAppWidgetReceiver
import androidx.glance.appwidget.LinearProgressIndicator
import androidx.glance.appwidget.SizeMode
import androidx.glance.appwidget.action.ActionCallback
import androidx.glance.appwidget.action.actionRunCallback
import androidx.glance.action.actionStartActivity
import androidx.glance.appwidget.cornerRadius
import androidx.glance.appwidget.provideContent
import androidx.glance.background
import androidx.glance.layout.Alignment
import androidx.glance.layout.Column
import androidx.glance.layout.Row
import androidx.glance.layout.Spacer
import androidx.glance.layout.fillMaxSize
import androidx.glance.layout.fillMaxWidth
import androidx.glance.layout.height
import androidx.glance.layout.padding
import androidx.glance.layout.size
import androidx.glance.layout.width
import androidx.glance.semantics.contentDescription
import androidx.glance.semantics.semantics
import androidx.glance.text.FontWeight
import androidx.glance.text.Text
import androidx.glance.text.TextStyle
import androidx.glance.unit.ColorProvider
import fr.mkdevstudio.widgetclaude.MainActivity
import fr.mkdevstudio.widgetclaude.R
import fr.mkdevstudio.widgetclaude.data.Level
import fr.mkdevstudio.widgetclaude.data.LimitWindow
import fr.mkdevstudio.widgetclaude.data.ProfileUsage
import fr.mkdevstudio.widgetclaude.data.RefreshWorker
import fr.mkdevstudio.widgetclaude.data.SettingsStore
import fr.mkdevstudio.widgetclaude.data.formatAgo
import fr.mkdevstudio.widgetclaude.data.formatPercent
import fr.mkdevstudio.widgetclaude.data.formatReset
import fr.mkdevstudio.widgetclaude.data.levelOf

/** Couleurs fixes (thème sombre), identiques à celles du site. */
private object Palette {
    val background = Color(0xFF1B1F27)
    val text = Color(0xFFF2EFE9)
    val muted = Color(0xFFA3A8B4)
    val track = Color(0xFF2F3542)
    val low = Color(0xFF6CC28F)
    val mid = Color(0xFFE9B44C)
    val high = Color(0xFFEF6B5B)
    val accent = Color(0xFFE8875F)
}

private fun color(c: Color) = ColorProvider(c)

private fun levelColor(level: Level) = when (level) {
    Level.HIGH -> Palette.high
    Level.MEDIUM -> Palette.mid
    Level.LOW -> Palette.low
    Level.NONE -> Palette.muted
}

/**
 * Widget d'écran d'accueil : seuils 5 h et 7 jours de chaque profil (abonnement), avec l'heure de remise à zéro.
 * Petit format : pourcentages seuls. Format moyen ou grand : jauges et heures de remise à zéro.
 */
class UsageWidget : GlanceAppWidget() {
    companion object {
        private val SMALL = DpSize(120.dp, 60.dp)
        private val MEDIUM = DpSize(200.dp, 110.dp)
        private val LARGE = DpSize(250.dp, 200.dp)
    }

    override val sizeMode = SizeMode.Responsive(setOf(SMALL, MEDIUM, LARGE))

    override suspend fun provideGlance(context: Context, id: GlanceId) {
        val state = SettingsStore(context).current()
        provideContent {
            GlanceTheme {
                WidgetContent(state)
            }
        }
    }
}

@Composable
private fun WidgetContent(state: SettingsStore.State) {
    val size = LocalSize.current
    val detailed = size.height >= 110.dp && size.width >= 180.dp
    val profiles = state.snapshot?.profiles.orEmpty()
    val maxProfiles = when {
        size.height >= 200.dp -> 3
        size.height >= 150.dp && !detailed -> 3
        size.height >= 150.dp -> 2
        else -> 1
    }

    Column(
        modifier = GlanceModifier
            .fillMaxSize()
            .background(Palette.background)
            .cornerRadius(18.dp)
            .padding(12.dp)
            .clickable(actionStartActivity<MainActivity>()),
    ) {
        Row(modifier = GlanceModifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            Text(
                text = "Claude",
                style = TextStyle(color = color(Palette.text), fontWeight = FontWeight.Medium, fontSize = 13.sp),
            )
            Spacer(GlanceModifier.width(6.dp))
            Text(
                text = state.lastSuccessAt?.let { formatAgo(profiles.mapNotNull { p -> p.receivedAt }.maxOrNull() ?: it) } ?: "",
                style = TextStyle(color = color(Palette.muted), fontSize = 11.sp),
                modifier = GlanceModifier.defaultWeight(),
                maxLines = 1,
            )
            Image(
                provider = ImageProvider(R.drawable.ic_refresh),
                contentDescription = "Actualiser",
                modifier = GlanceModifier.size(28.dp).padding(4.dp).clickable(actionRunCallback<RefreshAction>()),
            )
        }
        Spacer(GlanceModifier.height(4.dp))

        when {
            !state.hasToken -> Message("Touche pour configurer l'adresse du site et ton jeton.")
            profiles.isEmpty() && state.lastError != null -> Message(state.lastError)
            profiles.isEmpty() -> Message("Aucune donnée : installe le script de status line sur ton ordinateur.")
            else -> profiles.take(maxProfiles).forEachIndexed { index, profile ->
                if (index > 0) Spacer(GlanceModifier.height(8.dp))
                ProfileBlock(profile, showName = profiles.size > 1, detailed = detailed)
            }
        }
    }
}

@Composable
private fun Message(text: String) {
    Text(text = text, style = TextStyle(color = color(Palette.muted), fontSize = 12.sp))
}

@Composable
private fun ProfileBlock(profile: ProfileUsage, showName: Boolean, detailed: Boolean) {
    Column(modifier = GlanceModifier.fillMaxWidth()) {
        if (showName) {
            Text(
                text = profile.profile,
                style = TextStyle(color = color(Palette.accent), fontSize = 12.sp, fontWeight = FontWeight.Medium),
                maxLines = 1,
            )
        }
        if (detailed) {
            Gauge("5 h", profile.fiveHour)
            Spacer(GlanceModifier.height(6.dp))
            Gauge("7 j", profile.sevenDay)
        } else {
            Row(modifier = GlanceModifier.fillMaxWidth()) {
                Compact("5 h", profile.fiveHour, GlanceModifier.defaultWeight())
                Compact("7 j", profile.sevenDay, GlanceModifier.defaultWeight())
            }
        }
    }
}

@Composable
private fun Compact(label: String, window: LimitWindow, modifier: GlanceModifier) {
    Column(modifier = modifier) {
        Text(text = label, style = TextStyle(color = color(Palette.muted), fontSize = 11.sp))
        Text(
            text = formatPercent(window.usedPercentage),
            style = TextStyle(color = color(levelColor(levelOf(window.usedPercentage))), fontSize = 20.sp, fontWeight = FontWeight.Bold),
        )
    }
}

@Composable
private fun Gauge(label: String, window: LimitWindow) {
    val pct = window.usedPercentage
    val tint = levelColor(levelOf(pct))
    Column(modifier = GlanceModifier.fillMaxWidth()) {
        Row(modifier = GlanceModifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            Text(text = label, style = TextStyle(color = color(Palette.muted), fontSize = 12.sp))
            Spacer(GlanceModifier.width(6.dp))
            Text(
                text = "remise ${formatReset(window.resetsAt)}",
                style = TextStyle(color = color(Palette.muted), fontSize = 11.sp),
                modifier = GlanceModifier.defaultWeight(),
                maxLines = 1,
            )
            Text(
                text = formatPercent(pct),
                style = TextStyle(color = color(tint), fontSize = 15.sp, fontWeight = FontWeight.Bold),
            )
        }
        Spacer(GlanceModifier.height(3.dp))
        LinearProgressIndicator(
            progress = ((pct ?: 0.0) / 100.0).toFloat().coerceIn(0f, 1f),
            modifier = GlanceModifier.fillMaxWidth().height(6.dp).semantics { contentDescription = "$label : ${formatPercent(pct)}" },
            color = color(tint),
            backgroundColor = color(Palette.track),
        )
    }
}

/** Bouton « Actualiser » du widget. */
class RefreshAction : ActionCallback {
    override suspend fun onAction(context: Context, glanceId: GlanceId, parameters: ActionParameters) {
        RefreshWorker.refreshNow(context)
    }
}

class UsageWidgetReceiver : GlanceAppWidgetReceiver() {
    override val glanceAppWidget: GlanceAppWidget = UsageWidget()

    override fun onEnabled(context: Context) {
        super.onEnabled(context)
        RefreshWorker.schedule(context)
        RefreshWorker.refreshNow(context)
    }
}
