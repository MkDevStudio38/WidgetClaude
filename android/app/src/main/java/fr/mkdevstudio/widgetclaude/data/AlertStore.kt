package fr.mkdevstudio.widgetclaude.data

import android.content.Context
import androidx.datastore.preferences.core.Preferences
import androidx.datastore.preferences.core.booleanPreferencesKey
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.intPreferencesKey
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.map
import org.json.JSONObject

private val Context.alertStore by preferencesDataStore(name = "alertes")

/** Réglages des alertes et mémoire de celles déjà envoyées. */
class AlertStore(private val context: Context) {
    private object Keys {
        val ENABLED = booleanPreferencesKey("enabled")
        val SENT = stringPreferencesKey("sent_json")
        fun first(window: AlertWindow) = intPreferencesKey("${window.name}_first")
        fun second(window: AlertWindow) = intPreferencesKey("${window.name}_second")
    }

    val settings: Flow<AlertSettings> = context.alertStore.data.map { prefs ->
        AlertSettings(
            enabled = prefs[Keys.ENABLED] ?: false,
            fiveHour = thresholds(prefs, AlertWindow.FIVE_HOUR),
            sevenDay = thresholds(prefs, AlertWindow.SEVEN_DAY),
        )
    }

    private fun thresholds(prefs: Preferences, window: AlertWindow) = AlertThresholds(
        first = prefs[Keys.first(window)] ?: AlertSettings.DEFAULT_THRESHOLDS.first,
        second = prefs[Keys.second(window)] ?: AlertSettings.DEFAULT_THRESHOLDS.second,
    )

    suspend fun setEnabled(enabled: Boolean) {
        context.alertStore.edit { it[Keys.ENABLED] = enabled }
    }

    suspend fun setThresholds(window: AlertWindow, thresholds: AlertThresholds) {
        context.alertStore.edit {
            it[Keys.first(window)] = thresholds.first
            it[Keys.second(window)] = thresholds.second
        }
    }

    suspend fun sent(): Map<String, SentAlert> =
        context.alertStore.data.first()[Keys.SENT]?.let { runCatching { parseSent(it) }.getOrNull() }.orEmpty()

    suspend fun saveSent(sent: Map<String, SentAlert>) {
        context.alertStore.edit { it[Keys.SENT] = sentToJson(sent) }
    }
}

internal fun sentToJson(sent: Map<String, SentAlert>): String {
    val root = JSONObject()
    for ((key, alert) in sent) {
        root.put(key, JSONObject().put("threshold", alert.threshold).putOpt("resets_at", alert.resetsAt))
    }
    return root.toString()
}

internal fun parseSent(json: String): Map<String, SentAlert> {
    val root = JSONObject(json)
    return root.keys().asSequence().associateWith { key ->
        val o = root.getJSONObject(key)
        SentAlert(o.getInt("threshold"), if (o.isNull("resets_at")) null else o.getLong("resets_at"))
    }
}
