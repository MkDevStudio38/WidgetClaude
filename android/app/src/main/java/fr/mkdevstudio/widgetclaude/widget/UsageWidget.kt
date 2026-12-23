package fr.mkdevstudio.widgetclaude.widget

import android.appwidget.AppWidgetManager
import android.content.Context
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.DpSize
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.glance.GlanceId
import androidx.glance.GlanceModifier
import androidx.glance.GlanceTheme
import androidx.glance.Image
import androidx.glance.ImageProvider
import androidx.glance.LocalContext
import androidx.glance.LocalSize
import androidx.glance.action.ActionParameters
import androidx.glance.action.actionStartActivity
import androidx.glance.action.clickable
import androidx.glance.appwidget.GlanceAppWidget
import androidx.glance.appwidget.GlanceAppWidgetManager
import androidx.glance.appwidget.LinearProgressIndicator
import androidx.glance.appwidget.SizeMode
import androidx.glance.appwidget.action.ActionCallback
import androidx.glance.appwidget.action.actionRunCallback
import androidx.glance.appwidget.cornerRadius
import androidx.glance.appwidget.provideContent
import androidx.glance.appwidget.updateAll
import androidx.glance.background
import androidx.glance.layout.Alignment
import androidx.glance.layout.Box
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
import androidx.glance.text.TextAlign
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
import kotlin.math.min

/** Au-delà de ce délai sans nouvel envoi, le widget signale que les chiffres sont anciens. */
const val STALE_AFTER_SECONDS = 3600L

/** Couleurs des niveaux (vert, orange, rouge), identiques à celles du site, quel que soit le fond. */
private object Levels {
    val low = Color(0xFF6CC28F)
    val mid = Color(0xFFE9B44C)
    val high = Color(0xFFEF6B5B)
}

/** Couleurs d'un fond de widget. track et trackArgb : piste des jauges. */
private class WidgetColors(
    val background: ColorProvider?,
    val text: ColorProvider,
    val muted: ColorProvider,
    val track: ColorProvider,
    val accent: ColorProvider,
    val trackArgb: Int,
)

private fun fixed(c: Color) = ColorProvider(c)

@Composable
private fun colorsFor(background: WidgetBackground, context: Context): WidgetColors = when (background) {
    WidgetBackground.DARK -> WidgetColors(
        fixed(Color(0xFF1B1F27)), fixed(Color(0xFFF2EFE9)), fixed(Color(0xFFA3A8B4)), fixed(Color(0xFF2F3542)),
        fixed(Color(0xFFE8875F)), Color(0xFF2F3542).toArgb(),
    )
    WidgetBackground.LIGHT -> WidgetColors(
        fixed(Color(0xFFF7F5F1)), fixed(Color(0xFF1B1F27)), fixed(Color(0xFF5F6573)), fixed(Color(0xFFE3DFD8)),
        fixed(Color(0xFFC5643C)), Color(0xFFE3DFD8).toArgb(),
    )
    WidgetBackground.TRANSPARENT -> WidgetColors(
        null, fixed(Color.White), fixed(Color(0xDDFFFFFF)), fixed(Color(0x55FFFFFF)),
        fixed(Color(0xFFF0A07E)), Color(0x55FFFFFF).toArgb(),
    )
    WidgetBackground.DYNAMIC -> {
        val c = GlanceTheme.colors
        WidgetColors(c.widgetBackground, c.onSurface, c.onSurfaceVariant, c.surfaceVariant, c.primary, c.surfaceVariant.getColor(context).toArgb())
    }
}

private fun levelColor(pct: Double?, colors: WidgetColors): ColorProvider = when (levelOf(pct)) {
    Level.HIGH -> fixed(Levels.high)
    Level.MEDIUM -> fixed(Levels.mid)
    Level.LOW -> fixed(Levels.low)
    Level.NONE -> colors.muted
}

private fun levelArgb(pct: Double?, colors: WidgetColors, context: Context): Int = when (levelOf(pct)) {
    Level.HIGH -> Levels.high.toArgb()
    Level.MEDIUM -> Levels.mid.toArgb()
    Level.LOW -> Levels.low.toArgb()
    Level.NONE -> colors.muted.getColor(context).toArgb()
}

private fun fraction(pct: Double?) = ((pct ?: 0.0) / 100.0).toFloat().coerceIn(0f, 1f)

private data class Entry(val label: String, val window: LimitWindow)

/** Seuils à afficher. Certains forfaits n'ont qu'une fenêtre : elle remplace alors celle qui manque. */
private fun entries(profile: ProfileUsage, window: WidgetWindow): List<Entry> {
    val all = listOf(Entry("5 h", profile.fiveHour), Entry("7 j", profile.sevenDay))
    val known = all.filter { it.window.usedPercentage != null }.ifEmpty { all }
    return when (window) {
        WidgetWindow.BOTH -> known
        WidgetWindow.FIVE_HOUR -> listOf(known.first())
        WidgetWindow.SEVEN_DAY -> listOf(known.last())
    }
}

/**
 * Widget d'écran d'accueil : seuils 5 h et 7 jours d'un abonnement, toutes IA confondues (ou de plusieurs en 2×2).
 * Une classe pour les quatre tailles ; le style, le seuil, l'IA, le profil et le fond se règlent pour chaque widget.
 */
class UsageWidget(private val format: WidgetFormat) : GlanceAppWidget() {
    override val sizeMode = SizeMode.Exact

    override suspend fun provideGlance(context: Context, id: GlanceId) {
        val settings = SettingsStore(context)
        val configs = WidgetConfigStore(context)
        val appWidgetId = GlanceAppWidgetManager(context).getAppWidgetId(id)
        // Les quatre tailles partagent cette classe : updateAll() d'une instance redessine aussi les
        // widgets des autres tailles. La taille vient donc du récepteur du widget, pas de l'instance.
        val format = formatOf(context, appWidgetId) ?: this.format
        val initialState = settings.current()
        val initialConfig = configs.get(appWidgetId, format)
        provideContent {
            // Lus en continu : la session Glance reste ouverte un moment, et un simple update()
            // ne relance pas provideGlance. Sans cela, un nouveau style ou de nouveaux chiffres
            // n'apparaîtraient qu'à la session suivante.
            val state by settings.state.collectAsState(initial = initialState)
            val config by configs.flow(appWidgetId, format).collectAsState(initial = initialConfig)
            GlanceTheme {
                WidgetContent(format, config, state)
            }
        }
    }

    companion object {
        /** Redessine tous les widgets posés, de toutes les tailles (un seul appel : la classe est commune). */
        suspend fun updateAllFormats(context: Context) {
            UsageWidget(WidgetFormat.LARGE).updateAll(context)
        }

        /** Taille d'un widget posé, d'après le récepteur qui l'a créé ; null si Android ne le connaît pas. */
        fun formatOf(context: Context, appWidgetId: Int): WidgetFormat? =
            AppWidgetManager.getInstance(context).getAppWidgetInfo(appWidgetId)?.provider?.className
                ?.let { BaseUsageWidgetReceiver.formatOf(it) }
    }
}

@Composable
private fun WidgetContent(format: WidgetFormat, config: WidgetConfig, state: SettingsStore.State) {
    val context = LocalContext.current
    val size = LocalSize.current
    val colors = colorsFor(config.background, context)
    val all = state.snapshot?.profiles.orEmpty()
    val chosen = config.select(all)
    val severalProviders = all.distinctBy { it.provider }.size > 1
    val multi = format == WidgetFormat.LARGE && config.profile.isEmpty() &&
        (config.style == WidgetStyle.TEXT || config.style == WidgetStyle.BARS)
    val shown = if (multi) chosen.take(if (size.height >= 200.dp) 3 else 2) else chosen.take(1)
    val latest = shown.mapNotNull { it.receivedAt }.maxOrNull()
    val stale = latest != null && System.currentTimeMillis() / 1000 - latest > STALE_AFTER_SECONDS
    val showHeader = size.height >= 96.dp && size.width >= 100.dp
    val pad = if (min(size.width.value, size.height.value) < 80f) 6.dp else 10.dp
    val headerHeight = if (showHeader) 32.dp else 0.dp
    // Sans en-tête, le nom de l'IA s'affiche en petit dès qu'il y en a plusieurs : les widgets se ressemblent.
    val showCaption = !showHeader && severalProviders && shown.isNotEmpty() && size.height >= 60.dp
    val captionHeight = if (showCaption) 14.dp else 0.dp
    val footerHeight = if (!showHeader && stale) 14.dp else 0.dp
    // Place réellement disponible pour le contenu : sans les marges, l'en-tête et l'alerte.
    val body = DpSize(
        (size.width - pad * 2).coerceAtLeast(20.dp),
        (size.height - pad * 2 - headerHeight - captionHeight - footerHeight).coerceAtLeast(20.dp),
    )

    var root = GlanceModifier.fillMaxSize().cornerRadius(18.dp).padding(pad).clickable(actionStartActivity<MainActivity>())
    colors.background?.let { root = GlanceModifier.fillMaxSize().background(it).cornerRadius(18.dp).padding(pad).clickable(actionStartActivity<MainActivity>()) }

    Column(modifier = root) {
        if (showHeader) {
            Row(modifier = GlanceModifier.fillMaxWidth().height(28.dp), verticalAlignment = Alignment.CenterVertically) {
                Text(widgetTitle(shown), style = TextStyle(color = colors.text, fontWeight = FontWeight.Medium, fontSize = 13.sp))
                Spacer(GlanceModifier.width(6.dp))
                Text(
                    text = if (latest == null) "" else (if (stale) "⚠ " else "") + formatAgo(latest),
                    style = TextStyle(color = if (stale) fixed(Levels.mid) else colors.muted, fontSize = 11.sp),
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
        }

        if (showCaption) {
            Text(
                widgetTitle(shown),
                style = TextStyle(color = colors.muted, fontSize = 10.sp, textAlign = TextAlign.Center),
                modifier = GlanceModifier.fillMaxWidth().height(captionHeight),
                maxLines = 1,
            )
        }

        val small = !showHeader
        when {
            !state.hasToken -> Message(if (small) "Configurer" else "Touche pour configurer l'adresse du site et ton jeton.", colors)
            shown.isEmpty() && state.lastError != null -> Message(if (small) "Erreur" else state.lastError, colors)
            shown.isEmpty() -> Message(if (small) "Aucune donnée" else "Aucune donnée pour l'instant.", colors)
            else -> {
                Box(modifier = GlanceModifier.defaultWeight().fillMaxWidth()) {
                    when (config.style) {
                        WidgetStyle.TEXT -> TextStyleBody(shown, config.effectiveWindow, multi, severalProviders, colors, body)
                        WidgetStyle.BARS -> BarsBody(shown, multi, severalProviders, colors, body)
                        WidgetStyle.GAUGE -> GaugeBody(shown.first(), config.effectiveWindow, colors, body)
                        WidgetStyle.DOUBLE_GAUGE -> DoubleGaugeBody(shown.first(), config.nested(format), colors, body)
                    }
                }
                if (!showHeader && stale) {
                    Text(
                        "⚠ " + formatAgo(latest),
                        style = TextStyle(color = fixed(Levels.mid), fontSize = 10.sp, textAlign = TextAlign.Center),
                        modifier = GlanceModifier.fillMaxWidth(),
                        maxLines = 1,
                    )
                }
            }
        }
    }
}

/** Nom de l'IA affichée, ou « Mes IA » si le widget en montre plusieurs. */
internal fun widgetTitle(shown: List<ProfileUsage>): String =
    shown.map { it.providerLabel }.distinct().let { if (it.size > 1) "Mes IA" else it.firstOrNull() ?: "Widget Claude" }

@Composable
private fun Message(text: String, colors: WidgetColors) {
    Text(text = text, style = TextStyle(color = colors.muted, fontSize = 12.sp))
}

@Composable
private fun ProfileName(profile: ProfileUsage, withProvider: Boolean, colors: WidgetColors) {
    Text(if (withProvider) "${profile.providerLabel} · ${profile.profile}" else profile.profile, style = TextStyle(color = colors.accent, fontSize = 12.sp, fontWeight = FontWeight.Medium), maxLines = 1)
}

/** Taille de police adaptée à la place disponible. */
private fun fontFor(space: Dp, ratio: Float, minSp: Float, maxSp: Float): TextUnit = (space.value * ratio).coerceIn(minSp, maxSp).sp

/** Style Texte : pourcentages seuls, avec l'heure de remise à zéro quand la place le permet. */
@Composable
private fun TextStyleBody(profiles: List<ProfileUsage>, window: WidgetWindow, multi: Boolean, withProvider: Boolean, colors: WidgetColors, size: DpSize) {
    if (multi) {
        Column(modifier = GlanceModifier.fillMaxSize()) {
            profiles.forEachIndexed { i, profile ->
                if (i > 0) Spacer(GlanceModifier.height(6.dp))
                if (profiles.size > 1) ProfileName(profile, withProvider, colors)
                Row(modifier = GlanceModifier.fillMaxWidth()) {
                    entries(profile, window).forEach { e -> TextEntry(e, colors, 22.sp, showReset = true, GlanceModifier.defaultWeight()) }
                }
            }
        }
        return
    }
    val list = entries(profiles.first(), window)
    val horizontal = size.width > size.height * 1.3f
    val cell = if (horizontal) min(size.width.value / list.size, size.height.value) else min(size.width.value, size.height.value / list.size)
    val big = fontFor(cell.dp, 0.34f, 14f, 40f)
    val showReset = cell >= 70f
    if (horizontal) {
        Row(modifier = GlanceModifier.fillMaxSize(), verticalAlignment = Alignment.CenterVertically) {
            list.forEach { TextEntry(it, colors, big, showReset, GlanceModifier.defaultWeight()) }
        }
    } else {
        Column(modifier = GlanceModifier.fillMaxSize(), verticalAlignment = Alignment.CenterVertically, horizontalAlignment = Alignment.CenterHorizontally) {
            list.forEach { TextEntry(it, colors, big, showReset, GlanceModifier.fillMaxWidth()) }
        }
    }
}

@Composable
private fun TextEntry(e: Entry, colors: WidgetColors, fontSize: TextUnit, showReset: Boolean, modifier: GlanceModifier) {
    val pct = e.window.usedPercentage
    Column(modifier = modifier, horizontalAlignment = Alignment.CenterHorizontally) {
        Text(e.label, style = TextStyle(color = colors.muted, fontSize = 11.sp, textAlign = TextAlign.Center))
        Text(
            formatPercent(pct),
            style = TextStyle(color = levelColor(pct, colors), fontSize = fontSize, fontWeight = FontWeight.Bold, textAlign = TextAlign.Center),
            maxLines = 1,
        )
        if (showReset) {
            Text(formatReset(e.window.resetsAt), style = TextStyle(color = colors.muted, fontSize = 10.sp, textAlign = TextAlign.Center), maxLines = 1)
        }
    }
}

/** Style Barres : une barre horizontale par seuil, avec pourcentage et remise à zéro. */
@Composable
private fun BarsBody(profiles: List<ProfileUsage>, multi: Boolean, withProvider: Boolean, colors: WidgetColors, size: DpSize) {
    val showReset = size.height >= 90.dp || multi
    Column(modifier = GlanceModifier.fillMaxSize(), verticalAlignment = Alignment.CenterVertically) {
        profiles.forEachIndexed { i, profile ->
            if (i > 0) Spacer(GlanceModifier.height(8.dp))
            if (multi && profiles.size > 1) ProfileName(profile, withProvider, colors)
            entries(profile, WidgetWindow.BOTH).forEachIndexed { j, e ->
                if (j > 0) Spacer(GlanceModifier.height(if (showReset) 6.dp else 4.dp))
                Bar(e, colors, showReset)
            }
        }
    }
}

@Composable
private fun Bar(e: Entry, colors: WidgetColors, showReset: Boolean) {
    val pct = e.window.usedPercentage
    Column(modifier = GlanceModifier.fillMaxWidth()) {
        Row(modifier = GlanceModifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            Text(e.label, style = TextStyle(color = colors.muted, fontSize = 12.sp))
            Spacer(GlanceModifier.width(6.dp))
            Text(
                if (showReset) "remise ${formatReset(e.window.resetsAt)}" else "",
                style = TextStyle(color = colors.muted, fontSize = 11.sp),
                modifier = GlanceModifier.defaultWeight(),
                maxLines = 1,
            )
            Text(formatPercent(pct), style = TextStyle(color = levelColor(pct, colors), fontSize = 15.sp, fontWeight = FontWeight.Bold))
        }
        Spacer(GlanceModifier.height(3.dp))
        LinearProgressIndicator(
            progress = fraction(pct),
            modifier = GlanceModifier.fillMaxWidth().height(6.dp).semantics { contentDescription = "${e.label} : ${formatPercent(pct)}" },
            color = levelColor(pct, colors),
            backgroundColor = colors.track,
        )
    }
}

/** Anneau(x) dessiné(s) en image, avec le texte centré par-dessus. */
@Composable
private fun Ring(rings: List<Pair<Double?, Int>>, ringSize: Dp, colors: WidgetColors, description: String, center: @Composable () -> Unit) {
    val context = LocalContext.current
    val density = context.resources.displayMetrics.density
    val px = (ringSize.value * density).toInt()
    val stroke = (ringSize.value * density * (if (rings.size > 1) 0.08f else 0.1f)).coerceAtLeast(3f)
    val bitmap = RingRenderer.render(
        px,
        rings.map { (pct, argb) -> RingRenderer.Ring(fraction(pct), argb) },
        colors.trackArgb,
        stroke,
        stroke * 0.35f,
    )
    Box(modifier = GlanceModifier.size(ringSize), contentAlignment = Alignment.Center) {
        Image(provider = ImageProvider(bitmap), contentDescription = description, modifier = GlanceModifier.size(ringSize))
        center()
    }
}

/** Style Jauge simple : un anneau pour le seuil choisi. */
@Composable
private fun GaugeBody(profile: ProfileUsage, window: WidgetWindow, colors: WidgetColors, size: DpSize) {
    val context = LocalContext.current
    val e = entries(profile, window).first()
    val pct = e.window.usedPercentage
    val horizontal = size.width > size.height * 1.5f
    val showLabel = min(size.width.value, size.height.value) >= 70f
    val ringSize = (if (horizontal) min(size.height.value, size.width.value * 0.45f) else min(size.width.value, size.height.value - if (showLabel) 20f else 0f)).coerceAtLeast(24f).dp
    val ring = @Composable {
        Ring(listOf(pct to levelArgb(pct, colors, context)), ringSize, colors, "${e.label} : ${formatPercent(pct)}") {
            Text(
                formatPercent(pct),
                style = TextStyle(color = colors.text, fontSize = fontFor(ringSize, 0.19f, 9f, 26f), fontWeight = FontWeight.Bold, textAlign = TextAlign.Center),
                maxLines = 1,
            )
        }
    }
    if (horizontal) {
        Row(modifier = GlanceModifier.fillMaxSize(), verticalAlignment = Alignment.CenterVertically) {
            ring()
            Spacer(GlanceModifier.width(10.dp))
            Column(modifier = GlanceModifier.defaultWeight()) {
                Text(if (e.label == "5 h") "5 heures" else "7 jours", style = TextStyle(color = colors.text, fontSize = 13.sp, fontWeight = FontWeight.Medium))
                Text("remise ${formatReset(e.window.resetsAt)}", style = TextStyle(color = colors.muted, fontSize = 11.sp), maxLines = 1)
            }
        }
    } else {
        Column(modifier = GlanceModifier.fillMaxSize(), verticalAlignment = Alignment.CenterVertically, horizontalAlignment = Alignment.CenterHorizontally) {
            ring()
            if (showLabel) {
                Spacer(GlanceModifier.height(4.dp))
                Text("${e.label} · ${formatReset(e.window.resetsAt)}", style = TextStyle(color = colors.muted, fontSize = 11.sp, textAlign = TextAlign.Center), maxLines = 1)
            }
        }
    }
}

/**
 * Style Jauge double : anneaux 5 h et 7 j, l'un dans l'autre (nested) ou séparés,
 * côte à côte si le widget est plus large que haut, empilés sinon.
 */
@Composable
private fun DoubleGaugeBody(profile: ProfileUsage, nested: Boolean, colors: WidgetColors, size: DpSize) {
    if (entries(profile, WidgetWindow.BOTH).size == 1) {
        GaugeBody(profile, WidgetWindow.BOTH, colors, size)
        return
    }
    val context = LocalContext.current
    val five = profile.fiveHour.usedPercentage
    val seven = profile.sevenDay.usedPercentage
    if (nested) {
        val ringSize = min(size.width.value, size.height.value).coerceAtLeast(24f).dp
        // Assez de place : chaque pourcentage porte le nom de son anneau (5 h dehors, 7 j dedans).
        val labelled = ringSize >= 84.dp
        Box(modifier = GlanceModifier.fillMaxSize(), contentAlignment = Alignment.Center) {
            Ring(
                listOf(five to levelArgb(five, colors, context), seven to levelArgb(seven, colors, context)),
                ringSize, colors, "5 heures : ${formatPercent(five)}, 7 jours : ${formatPercent(seven)}",
            ) {
                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                    Text((if (labelled) "5 h " else "") + formatPercent(five), style = TextStyle(color = levelColor(five, colors), fontSize = fontFor(ringSize, 0.15f, 8f, 18f), fontWeight = FontWeight.Bold), maxLines = 1)
                    Text((if (labelled) "7 j " else "") + formatPercent(seven), style = TextStyle(color = levelColor(seven, colors), fontSize = fontFor(ringSize, 0.11f, 7f, 14f), fontWeight = FontWeight.Medium), maxLines = 1)
                }
            }
        }
        return
    }
    val horizontal = size.width >= size.height
    val slot = if (horizontal) min(size.width.value / 2f - 8f, size.height.value - 18f) else min(size.width.value - 4f, size.height.value / 2f - 18f)
    val ringSize = slot.coerceAtLeast(24f).dp
    val one = @Composable { label: String, window: LimitWindow, modifier: GlanceModifier ->
        val pct = window.usedPercentage
        Column(modifier = modifier, horizontalAlignment = Alignment.CenterHorizontally, verticalAlignment = Alignment.CenterVertically) {
            Ring(listOf(pct to levelArgb(pct, colors, context)), ringSize, colors, "$label : ${formatPercent(pct)}") {
                Text(formatPercent(pct), style = TextStyle(color = colors.text, fontSize = fontFor(ringSize, 0.19f, 9f, 24f), fontWeight = FontWeight.Bold), maxLines = 1)
            }
            Text("$label · ${formatReset(window.resetsAt)}", style = TextStyle(color = colors.muted, fontSize = 10.sp, textAlign = TextAlign.Center), maxLines = 1)
        }
    }
    if (horizontal) {
        Row(modifier = GlanceModifier.fillMaxSize(), verticalAlignment = Alignment.CenterVertically) {
            one("5 h", profile.fiveHour, GlanceModifier.defaultWeight())
            one("7 j", profile.sevenDay, GlanceModifier.defaultWeight())
        }
    } else {
        Column(modifier = GlanceModifier.fillMaxSize(), horizontalAlignment = Alignment.CenterHorizontally) {
            one("5 h", profile.fiveHour, GlanceModifier.defaultWeight().fillMaxWidth())
            one("7 j", profile.sevenDay, GlanceModifier.defaultWeight().fillMaxWidth())
        }
    }
}

/** Bouton « Actualiser » du widget. */
class RefreshAction : ActionCallback {
    override suspend fun onAction(context: Context, glanceId: GlanceId, parameters: ActionParameters) {
        RefreshWorker.refreshNow(context)
    }
}
