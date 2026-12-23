package fr.mkdevstudio.widgetclaude.ui

import android.Manifest
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.os.Build
import android.provider.Settings
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.selection.toggleable
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.RangeSlider
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import fr.mkdevstudio.widgetclaude.data.AlertNotifier
import fr.mkdevstudio.widgetclaude.data.AlertStore
import fr.mkdevstudio.widgetclaude.data.AlertThresholds
import fr.mkdevstudio.widgetclaude.data.AlertWindow
import kotlinx.coroutines.launch
import kotlin.math.roundToInt

private const val MIN_THRESHOLD = 10
private const val MAX_THRESHOLD = 95
private const val STEP = 5

/** Alertes à l'approche d'un seuil : activation, autorisation Android et seuils des deux fenêtres. */
@Composable
fun AlertsCard() {
    val context = LocalContext.current
    val store = remember { AlertStore(context) }
    val settings = store.settings.collectAsState(initial = null).value ?: return
    val scope = rememberCoroutineScope()
    var allowed by remember { mutableStateOf(AlertNotifier.allowed(context)) }
    val askPermission = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) {
        allowed = AlertNotifier.allowed(context)
    }
    // L'autorisation a pu changer dans les réglages Android.
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) { allowed = AlertNotifier.allowed(context) }

    Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface), modifier = Modifier.fillMaxWidth()) {
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(16.dp),
                modifier = Modifier.fillMaxWidth().toggleable(value = settings.enabled, role = Role.Switch) { enabled ->
                    scope.launch { store.setEnabled(enabled) }
                    if (enabled && !allowed && Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                        askPermission.launch(Manifest.permission.POST_NOTIFICATIONS)
                    }
                },
            ) {
                Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    Text("Alertes", style = MaterialTheme.typography.titleMedium)
                    Text(
                        "Une notification quand la consommation atteint chacun de tes seuils.",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                }
                Switch(checked = settings.enabled, onCheckedChange = null)
            }
            if (settings.enabled) {
                if (!allowed) {
                    Text("Android bloque les notifications de Widget Claude.", color = MaterialTheme.colorScheme.error)
                    OutlinedButton(onClick = { openNotificationSettings(context) }) { Text("Autoriser les notifications") }
                }
                ThresholdSlider("Fenêtre de 5 heures", settings.fiveHour) {
                    scope.launch { store.setThresholds(AlertWindow.FIVE_HOUR, it) }
                }
                ThresholdSlider("Semaine (7 jours)", settings.sevenDay) {
                    scope.launch { store.setThresholds(AlertWindow.SEVEN_DAY, it) }
                }
                Text(
                    "L'alerte suit les relevés : elle peut arriver avec 45 minutes de retard, parfois plus si le téléphone est en veille.",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
    }
}

@Composable
private fun ThresholdSlider(label: String, thresholds: AlertThresholds, onChange: (AlertThresholds) -> Unit) {
    var range by remember(thresholds) { mutableStateOf(thresholds.first.toFloat()..thresholds.second.toFloat()) }
    val first = snap(range.start)
    val second = snap(range.endInclusive)
    val summary = if (first == second) "$first %" else "$first % et $second %"
    Column {
        Row {
            Text(label, modifier = Modifier.weight(1f))
            Text(summary, fontWeight = FontWeight.Bold)
        }
        RangeSlider(
            value = range,
            onValueChange = { range = it },
            onValueChangeFinished = { onChange(AlertThresholds(snap(range.start), snap(range.endInclusive))) },
            valueRange = MIN_THRESHOLD.toFloat()..MAX_THRESHOLD.toFloat(),
            steps = (MAX_THRESHOLD - MIN_THRESHOLD) / STEP - 1,
            modifier = Modifier.semantics { contentDescription = "Seuils d'alerte, $label : $summary" },
        )
    }
}

/** Multiple de 5 le plus proche. */
private fun snap(value: Float): Int = (value / STEP).roundToInt() * STEP

private fun openNotificationSettings(context: Context) {
    try {
        context.startActivity(
            Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, context.packageName),
        )
    } catch (e: ActivityNotFoundException) {
        context.startActivity(Intent(Settings.ACTION_SETTINGS))
    }
}
