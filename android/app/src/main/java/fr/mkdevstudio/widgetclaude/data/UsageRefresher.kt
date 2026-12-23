package fr.mkdevstudio.widgetclaude.data

import android.content.Context
import fr.mkdevstudio.widgetclaude.widget.UsageWidget

/** Interroge le relais, enregistre la réponse, envoie les alertes de seuil et redessine les widgets. */
object UsageRefresher {
    /** @return null si tout s'est bien passé, sinon le message d'erreur. */
    suspend fun refresh(context: Context): String? {
        val store = SettingsStore(context)
        val (url, token) = store.credentials() ?: return "Saisis l'adresse du site et ton jeton dans l'application."
        val error = try {
            val json = UsageApi.fetch(url, token)
            val snapshot = UsageSnapshot.parse(json)
            store.saveSnapshot(json, System.currentTimeMillis() / 1000)
            AlertNotifier.check(context, snapshot)
            null
        } catch (e: UsageApiException) {
            e.message
        } catch (e: org.json.JSONException) {
            "Réponse inattendue du site. Vérifie que l'adresse est celle du relais Widget Claude."
        }
        if (error != null) store.saveError(error)
        UsageWidget.updateAllFormats(context)
        return error
    }
}
