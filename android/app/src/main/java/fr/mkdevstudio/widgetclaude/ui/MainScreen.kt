package fr.mkdevstudio.widgetclaude.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import fr.mkdevstudio.widgetclaude.data.Level
import fr.mkdevstudio.widgetclaude.data.LimitWindow
import fr.mkdevstudio.widgetclaude.data.ProfileUsage
import fr.mkdevstudio.widgetclaude.data.SettingsStore
import fr.mkdevstudio.widgetclaude.data.UsageRefresher
import fr.mkdevstudio.widgetclaude.data.formatAgo
import fr.mkdevstudio.widgetclaude.data.formatPercent
import fr.mkdevstudio.widgetclaude.data.formatReset
import fr.mkdevstudio.widgetclaude.data.levelOf
import fr.mkdevstudio.widgetclaude.widget.WidgetFormat
import kotlinx.coroutines.launch

@Composable
fun MainScreen(
    onPinWidget: (WidgetFormat) -> Boolean,
    placedWidgets: () -> List<Pair<Int, WidgetFormat>>,
    onConfigure: (Int) -> Unit,
) {
    val context = LocalContext.current
    val store = remember { SettingsStore(context) }
    val state by store.state.collectAsState(initial = null)
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var message by remember { mutableStateOf<String?>(null) }

    fun refresh() {
        scope.launch {
            busy = true
            message = UsageRefresher.refresh(context)
            busy = false
        }
    }

    Scaffold(containerColor = MaterialTheme.colorScheme.background) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
                .safeDrawingPadding()
                .imePadding()
                .verticalScroll(rememberScrollState())
                .padding(16.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Column(modifier = Modifier.widthIn(max = 640.dp).fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(16.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text("Widget Claude", style = MaterialTheme.typography.headlineSmall, modifier = Modifier.weight(1f))
                    if (busy) {
                        CircularProgressIndicator(modifier = Modifier.size(24.dp), strokeWidth = 2.dp)
                    } else if (state?.hasToken == true) {
                        IconButton(onClick = ::refresh) { Icon(Icons.Filled.Refresh, contentDescription = "Actualiser") }
                    }
                }

                val current = state
                if (current != null) {
                    message?.let { Text(it, color = MaterialTheme.colorScheme.error) }
                    current.snapshot?.profiles?.forEach { ProfileCard(it) }
                    if (current.hasToken && current.snapshot?.profiles.isNullOrEmpty() && message == null) {
                        Text(
                            current.lastError ?: "Aucune donnée pour l'instant. Installe le script d'une de tes IA sur ton ordinateur : la marche à suivre est dans ton espace sur le site.",
                            color = MaterialTheme.colorScheme.onSurfaceVariant,
                        )
                    }
                    SettingsCard(
                        state = current,
                        onSave = { url, token ->
                            scope.launch {
                                store.saveCredentials(url, token)
                                refresh()
                            }
                        },
                    )
                    if (current.hasToken) {
                        AlertsCard()
                        WidgetsCard(
                            placedWidgets = placedWidgets,
                            onPin = { format ->
                                if (!onPinWidget(format)) {
                                    message = "Ajoute le widget depuis l'écran d'accueil : appui long, Widgets, puis Widget Claude."
                                }
                            },
                            onConfigure = onConfigure,
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun ProfileCard(profile: ProfileUsage) {
    Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface), modifier = Modifier.fillMaxWidth()) {
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text("${profile.providerLabel} · ${profile.profile}", style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                Text("Mis à jour ${formatAgo(profile.receivedAt)}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            // Certains forfaits n'ont qu'une des deux fenêtres.
            if (profile.fiveHour.usedPercentage != null) WindowGauge("Fenêtre de 5 heures", profile.fiveHour)
            if (profile.sevenDay.usedPercentage != null) WindowGauge("Semaine (7 jours)", profile.sevenDay)
            if (profile.contextTokens != null) {
                Text(
                    "Dernière session Claude Code${profile.model?.let { " ($it)" } ?: ""} : ${"%,d".format(profile.contextTokens).replace(',', ' ')} tokens en contexte",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
    }
}

@Composable
private fun WindowGauge(label: String, window: LimitWindow) {
    val pct = window.usedPercentage
    val tint = when (levelOf(pct)) {
        Level.HIGH -> High
        Level.MEDIUM -> Mid
        Level.LOW -> Low
        Level.NONE -> Muted
    }
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Row {
            Text(label, modifier = Modifier.weight(1f))
            Text(formatPercent(pct), fontWeight = FontWeight.Bold, color = tint)
        }
        LinearProgressIndicator(
            progress = { ((pct ?: 0.0) / 100.0).toFloat().coerceIn(0f, 1f) },
            modifier = Modifier.fillMaxWidth().height(8.dp).semantics { contentDescription = "$label : ${formatPercent(pct)}" },
            color = tint,
            trackColor = Track,
            drawStopIndicator = {},
        )
        Text("Remise à zéro ${formatReset(window.resetsAt)}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

@Composable
private fun SettingsCard(state: SettingsStore.State, onSave: (String, String?) -> Unit) {
    var url by rememberSaveable(state.baseUrl) { mutableStateOf(state.baseUrl) }
    var token by rememberSaveable { mutableStateOf("") }
    var showToken by rememberSaveable { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }

    Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface), modifier = Modifier.fillMaxWidth()) {
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Text("Connexion au site", style = MaterialTheme.typography.titleMedium)
            Text(
                "Crée un jeton « Téléphone » dans ton espace sur le site Widget Claude, puis saisis-le ici.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
            OutlinedTextField(
                value = url,
                onValueChange = { url = it; error = null },
                label = { Text("Adresse du site") },
                placeholder = { Text("https://widget.exemple.fr") },
                singleLine = true,
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri),
                modifier = Modifier.fillMaxWidth(),
            )
            OutlinedTextField(
                value = token,
                onValueChange = { token = it; error = null },
                label = { Text(if (state.hasToken) "Nouveau jeton (laisser vide pour garder l'actuel)" else "Jeton (wc_…)") },
                singleLine = true,
                visualTransformation = if (showToken) VisualTransformation.None else PasswordVisualTransformation(),
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
                trailingIcon = {
                    IconButton(onClick = { showToken = !showToken }) {
                        Icon(
                            if (showToken) Icons.Filled.VisibilityOff else Icons.Filled.Visibility,
                            contentDescription = if (showToken) "Masquer le jeton" else "Afficher le jeton",
                        )
                    }
                },
                modifier = Modifier.fillMaxWidth(),
            )
            error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            Spacer(Modifier.height(4.dp))
            Button(onClick = {
                val cleanUrl = url.trim().trimEnd('/')
                error = when {
                    !cleanUrl.startsWith("https://") -> "L'adresse doit commencer par https://"
                    !state.hasToken && token.isBlank() -> "Saisis ton jeton."
                    token.isNotBlank() && !Regex("^wc_[0-9a-f]{48}$").matches(token.trim()) -> "Le jeton commence par wc_ suivi de 48 caractères."
                    else -> null
                }
                if (error == null) {
                    onSave(cleanUrl, token.ifBlank { null })
                    token = ""
                    showToken = false
                }
            }) { Text("Enregistrer et tester") }
        }
    }
}

/** Ajout des quatre tailles de widget et réglages des widgets déjà posés. */
@Composable
private fun WidgetsCard(
    placedWidgets: () -> List<Pair<Int, WidgetFormat>>,
    onPin: (WidgetFormat) -> Unit,
    onConfigure: (Int) -> Unit,
) {
    // Relu à chaque retour sur l'écran : un widget a pu être ajouté ou retiré entre-temps.
    val lifecycle = androidx.lifecycle.compose.LocalLifecycleOwner.current.lifecycle
    var placed by remember { mutableStateOf(placedWidgets()) }
    androidx.compose.runtime.DisposableEffect(lifecycle) {
        val observer = androidx.lifecycle.LifecycleEventObserver { _, event ->
            if (event == androidx.lifecycle.Lifecycle.Event.ON_RESUME) placed = placedWidgets()
        }
        lifecycle.addObserver(observer)
        onDispose { lifecycle.removeObserver(observer) }
    }
    Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface), modifier = Modifier.fillMaxWidth()) {
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Text("Widgets", style = MaterialTheme.typography.titleMedium)
            Text(
                "Quatre tailles, chacune avec son style (texte, barres, jauge simple ou double), son profil et son fond.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                WidgetFormat.entries.forEach { format ->
                    OutlinedButton(onClick = { onPin(format) }, modifier = Modifier.weight(1f), contentPadding = androidx.compose.foundation.layout.PaddingValues(4.dp)) {
                        Text(format.label)
                    }
                }
            }
            if (placed.isNotEmpty()) {
                Text("Sur l'écran d'accueil", style = MaterialTheme.typography.labelLarge)
                placed.forEachIndexed { index, (id, format) ->
                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
                        Text("Widget ${format.label} n° ${index + 1}", modifier = Modifier.weight(1f))
                        androidx.compose.material3.TextButton(onClick = { onConfigure(id) }) { Text("Régler") }
                    }
                }
            }
        }
    }
}
