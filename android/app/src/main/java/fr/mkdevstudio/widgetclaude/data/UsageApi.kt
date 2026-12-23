package fr.mkdevstudio.widgetclaude.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL

/** Erreur à afficher telle quelle à l'utilisateur. */
class UsageApiException(message: String) : Exception(message)

/** Appel de GET {adresse}/api/v1/usage (toutes les IA) avec le jeton dans l'en-tête Authorization. */
object UsageApi {
    suspend fun fetch(baseUrl: String, token: String): String = withContext(Dispatchers.IO) {
        val url = try {
            URL(baseUrl.trimEnd('/') + "/api/v1/usage?providers=all")
        } catch (e: Exception) {
            throw UsageApiException("Adresse du site invalide.")
        }
        if (url.protocol != "https" && url.host != "10.0.2.2" && url.host != "localhost") {
            throw UsageApiException("L'adresse doit commencer par https://")
        }
        val connection = url.openConnection() as HttpURLConnection
        try {
            connection.connectTimeout = 10_000
            connection.readTimeout = 10_000
            connection.setRequestProperty("Authorization", "Bearer $token")
            connection.setRequestProperty("Accept", "application/json")
            when (val code = connection.responseCode) {
                200 -> connection.inputStream.bufferedReader().use { it.readText() }
                401 -> throw UsageApiException("Jeton refusé. Crée un nouveau jeton dans ton espace Widget Claude.")
                404 -> throw UsageApiException("Le relais Widget Claude est introuvable à cette adresse.")
                else -> throw UsageApiException("Le site a répondu avec une erreur ($code). Réessaie plus tard.")
            }
        } catch (e: IOException) {
            throw UsageApiException("Connexion impossible. Vérifie l'adresse et ta connexion Internet.")
        } finally {
            connection.disconnect()
        }
    }
}
