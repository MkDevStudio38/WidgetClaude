package fr.mkdevstudio.widgetclaude.data

import android.content.Context
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.longPreferencesKey
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.map

private val Context.dataStore by preferencesDataStore(name = "widget_claude")

/** Réglages (adresse, jeton chiffré) et dernière réponse du relais, gardée pour l'affichage hors ligne. */
class SettingsStore(private val context: Context) {
    data class State(
        val baseUrl: String,
        val hasToken: Boolean,
        val snapshot: UsageSnapshot?,
        val lastSuccessAt: Long?,
        val lastError: String?,
    )

    private object Keys {
        val URL = stringPreferencesKey("base_url")
        val TOKEN = stringPreferencesKey("token_encrypted")
        val SNAPSHOT = stringPreferencesKey("snapshot_json")
        val LAST_SUCCESS = longPreferencesKey("last_success_at")
        val LAST_ERROR = stringPreferencesKey("last_error")
    }

    val state: Flow<State> = context.dataStore.data.map { prefs ->
        State(
            baseUrl = prefs[Keys.URL].orEmpty(),
            hasToken = prefs[Keys.TOKEN] != null,
            snapshot = prefs[Keys.SNAPSHOT]?.let { runCatching { UsageSnapshot.parse(it) }.getOrNull() },
            lastSuccessAt = prefs[Keys.LAST_SUCCESS],
            lastError = prefs[Keys.LAST_ERROR],
        )
    }

    suspend fun current(): State = state.first()

    suspend fun credentials(): Pair<String, String>? {
        val prefs = context.dataStore.data.first()
        val url = prefs[Keys.URL] ?: return null
        val token = prefs[Keys.TOKEN]?.let { TokenCipher.decrypt(it) } ?: return null
        return url to token
    }

    /** Enregistre l'adresse, et le jeton s'il est fourni (vide : on garde l'actuel). */
    suspend fun saveCredentials(baseUrl: String, token: String?) {
        context.dataStore.edit { prefs ->
            if (prefs[Keys.URL] != baseUrl) {
                prefs.remove(Keys.SNAPSHOT)
            }
            prefs[Keys.URL] = baseUrl
            if (!token.isNullOrBlank()) {
                prefs[Keys.TOKEN] = TokenCipher.encrypt(token.trim())
                prefs.remove(Keys.SNAPSHOT)
            }
        }
    }

    suspend fun saveSnapshot(json: String, at: Long) {
        context.dataStore.edit { prefs ->
            prefs[Keys.SNAPSHOT] = json
            prefs[Keys.LAST_SUCCESS] = at
            prefs.remove(Keys.LAST_ERROR)
        }
    }

    suspend fun saveError(message: String) {
        context.dataStore.edit { it[Keys.LAST_ERROR] = message }
    }

    suspend fun clear() {
        context.dataStore.edit { it.clear() }
    }
}
