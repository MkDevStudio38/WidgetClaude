package fr.mkdevstudio.widgetclaude.widget

import android.app.Activity
import android.appwidget.AppWidgetManager
import android.content.Intent
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.unit.dp
import androidx.glance.appwidget.GlanceAppWidgetManager
import fr.mkdevstudio.widgetclaude.data.ProfileUsage
import fr.mkdevstudio.widgetclaude.data.SettingsStore
import fr.mkdevstudio.widgetclaude.ui.WidgetClaudeTheme
import kotlinx.coroutines.launch

/**
 * Réglages d'un widget : style (selon sa taille), seuil, IA, profil et fond.
 * Ouvert à l'ajout du widget, par un appui long sur le widget (Android 12 et plus) ou depuis l'application.
 */
class WidgetConfigActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val appWidgetId = intent?.extras?.getInt(AppWidgetManager.EXTRA_APPWIDGET_ID, AppWidgetManager.INVALID_APPWIDGET_ID)
            ?: AppWidgetManager.INVALID_APPWIDGET_ID
        // Sans enregistrement, le widget n'est pas ajouté (comportement attendu par Android).
        setResult(Activity.RESULT_CANCELED, Intent().putExtra(AppWidgetManager.EXTRA_APPWIDGET_ID, appWidgetId))
        if (appWidgetId == AppWidgetManager.INVALID_APPWIDGET_ID) {
            finish()
            return
        }
        val provider = AppWidgetManager.getInstance(this).getAppWidgetInfo(appWidgetId)?.provider?.className
        val format = BaseUsageWidgetReceiver.formatOf(provider)
        enableEdgeToEdge()
        setContent {
            WidgetClaudeTheme {
                ConfigScreen(format, appWidgetId, onDone = { saved ->
                    if (saved) setResult(Activity.RESULT_OK, Intent().putExtra(AppWidgetManager.EXTRA_APPWIDGET_ID, appWidgetId))
                    finish()
                })
            }
        }
    }
}

@Composable
private fun ConfigScreen(format: WidgetFormat, appWidgetId: Int, onDone: (Boolean) -> Unit) {
    val context = androidx.compose.ui.platform.LocalContext.current
    val store = remember { WidgetConfigStore(context) }
    val scope = rememberCoroutineScope()
    var config by remember { mutableStateOf<WidgetConfig?>(null) }
    var profiles by remember { mutableStateOf(emptyList<ProfileUsage>()) }

    LaunchedEffect(appWidgetId) {
        config = store.get(appWidgetId, format)
        profiles = SettingsStore(context).current().snapshot?.profiles.orEmpty()
    }

    Scaffold(containerColor = MaterialTheme.colorScheme.background) { padding ->
        val current = config ?: return@Scaffold
        Column(
            modifier = Modifier.fillMaxSize().padding(padding).safeDrawingPadding().verticalScroll(rememberScrollState()).padding(16.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Column(modifier = Modifier.widthIn(max = 560.dp).fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(16.dp)) {
                Text("Widget ${format.label}", style = MaterialTheme.typography.headlineSmall)

                Choices("Style", format.styles, current.style, { it.label }, { it.description }) { config = current.copy(style = it) }

                when (current.style) {
                    WidgetStyle.TEXT -> Choices("Seuil affiché", WidgetWindow.entries, current.window, { it.label }) { config = current.copy(window = it) }
                    WidgetStyle.GAUGE -> Choices(
                        "Seuil affiché",
                        listOf(WidgetWindow.FIVE_HOUR, WidgetWindow.SEVEN_DAY),
                        current.effectiveWindow,
                        { it.label },
                    ) { config = current.copy(window = it) }
                    WidgetStyle.DOUBLE_GAUGE -> Choices("Disposition des anneaux", GaugeLayout.entries, current.layout, { it.label }, { it.description }) {
                        config = current.copy(layout = it)
                    }
                    else -> Unit
                }

                val providers = profiles.associate { it.provider to it.providerLabel }
                if (providers.size > 1 || current.provider.isNotEmpty()) {
                    Choices(
                        "IA",
                        (listOf("") + providers.keys + current.provider).distinct(),
                        current.provider,
                        { if (it.isEmpty()) "Automatique" else providers[it] ?: it },
                    ) { config = current.copy(provider = it, profile = "") }
                }

                val available = profiles.filter { current.provider.isEmpty() || it.provider == current.provider }
                val profileOptions = (listOf("") + available.map { it.profile }).distinct()
                val autoLabel = if (format == WidgetFormat.LARGE) "Automatique (tous les profils qui tiennent)" else "Automatique (premier profil)"
                Choices(
                    "Profil (abonnement)",
                    profileOptions,
                    current.profile.takeIf { it in profileOptions } ?: "",
                    { it.ifEmpty { autoLabel } },
                ) { config = current.copy(profile = it) }

                Choices("Fond", WidgetBackground.entries.filter { it != WidgetBackground.DYNAMIC || Build.VERSION.SDK_INT >= Build.VERSION_CODES.S },
                    current.background, { it.label }) { config = current.copy(background = it) }

                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    Button(onClick = {
                        scope.launch {
                            store.save(appWidgetId, current)
                            val glanceId = GlanceAppWidgetManager(context).getGlanceIdBy(appWidgetId)
                            UsageWidget(format).update(context, glanceId)
                            onDone(true)
                        }
                    }) { Text("Enregistrer") }
                    TextButton(onClick = { onDone(false) }) { Text("Annuler") }
                }
            }
        }
    }
}

@Composable
private fun <T> Choices(
    title: String,
    options: List<T>,
    selected: T,
    label: (T) -> String,
    description: ((T) -> String)? = null,
    onSelect: (T) -> Unit,
) {
    Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface), modifier = Modifier.fillMaxWidth()) {
        Column(modifier = Modifier.padding(vertical = 8.dp).selectableGroup()) {
            Text(title, style = MaterialTheme.typography.titleMedium, modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp))
            options.forEach { option ->
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .selectable(selected = option == selected, onClick = { onSelect(option) }, role = Role.RadioButton)
                        .padding(horizontal = 16.dp, vertical = 6.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    RadioButton(selected = option == selected, onClick = null)
                    Column(modifier = Modifier.padding(start = 12.dp)) {
                        Text(label(option))
                        description?.let {
                            Text(it(option), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
            }
        }
    }
}
