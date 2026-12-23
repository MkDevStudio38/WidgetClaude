package fr.mkdevstudio.widgetclaude.data

import org.json.JSONObject

/** Une fenêtre de limite (5 heures ou 7 jours) : pourcentage consommé et remise à zéro (secondes Unix). */
data class LimitWindow(val usedPercentage: Double?, val resetsAt: Long?)

/** IA d'une réponse sans champ provider (site pas encore à jour). */
const val DEFAULT_PROVIDER = "claude"
const val DEFAULT_PROVIDER_LABEL = "Claude"

/** Dernier état connu d'un abonnement, tel que renvoyé par le relais. */
data class ProfileUsage(
    val profile: String,
    val fiveHour: LimitWindow,
    val sevenDay: LimitWindow,
    val contextTokens: Long?,
    val costUsd: Double?,
    val model: String?,
    val receivedAt: Long?,
    /** Identifiant de l'IA (« claude », « chatgpt »…) et son nom à afficher, fourni par le relais. */
    val provider: String = DEFAULT_PROVIDER,
    val providerLabel: String = DEFAULT_PROVIDER_LABEL,
)

data class UsageSnapshot(val serverTime: Long, val profiles: List<ProfileUsage>) {
    companion object {
        /** Lit la réponse de GET /api/v1/usage. Lève JSONException si le format est inattendu. */
        fun parse(json: String): UsageSnapshot {
            val root = JSONObject(json)
            val list = root.getJSONArray("profiles")
            val profiles = (0 until list.length()).map { i ->
                val p = list.getJSONObject(i)
                val session = p.optJSONObject("session")
                val provider = p.optStringOrNull("provider") ?: DEFAULT_PROVIDER
                ProfileUsage(
                    profile = p.getString("profile"),
                    fiveHour = window(p.optJSONObject("five_hour")),
                    sevenDay = window(p.optJSONObject("seven_day")),
                    contextTokens = session?.optLongOrNull("context_tokens"),
                    costUsd = session?.optDoubleOrNull("cost_usd"),
                    model = session?.optStringOrNull("model"),
                    receivedAt = p.optLongOrNull("received_at"),
                    provider = provider,
                    providerLabel = p.optStringOrNull("provider_label") ?: if (provider == DEFAULT_PROVIDER) DEFAULT_PROVIDER_LABEL else provider,
                )
            }
            return UsageSnapshot(root.optLong("server_time", 0L), profiles)
        }

        private fun window(o: JSONObject?) = LimitWindow(o?.optDoubleOrNull("used_percentage"), o?.optLongOrNull("resets_at"))

        private fun JSONObject.optDoubleOrNull(key: String): Double? = if (isNull(key)) null else optDouble(key).takeIf { !it.isNaN() }
        private fun JSONObject.optLongOrNull(key: String): Long? = if (isNull(key)) null else optLong(key)
        private fun JSONObject.optStringOrNull(key: String): String? = if (isNull(key)) null else optString(key).ifEmpty { null }
    }
}

/** Niveau d'alerte d'un pourcentage, pour la couleur des jauges. */
enum class Level { NONE, LOW, MEDIUM, HIGH }

fun levelOf(percentage: Double?): Level = when {
    percentage == null -> Level.NONE
    percentage >= 90 -> Level.HIGH
    percentage >= 70 -> Level.MEDIUM
    else -> Level.LOW
}
