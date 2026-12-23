package fr.mkdevstudio.widgetclaude.data

import kotlin.math.abs

/** Fenêtre surveillée par les alertes. */
enum class AlertWindow(val label: String) {
    FIVE_HOUR("5 heures"),
    SEVEN_DAY("semaine"),
}

/** Deux seuils en pourcentage. S'ils sont égaux, une seule alerte est envoyée. */
data class AlertThresholds(val first: Int, val second: Int)

data class AlertSettings(
    val enabled: Boolean = false,
    val fiveHour: AlertThresholds = DEFAULT_THRESHOLDS,
    val sevenDay: AlertThresholds = DEFAULT_THRESHOLDS,
) {
    fun thresholds(window: AlertWindow) = when (window) {
        AlertWindow.FIVE_HOUR -> fiveHour
        AlertWindow.SEVEN_DAY -> sevenDay
    }

    companion object {
        /** Mêmes paliers que les couleurs des jauges (voir levelOf). */
        val DEFAULT_THRESHOLDS = AlertThresholds(70, 90)
    }
}

/** Dernier seuil signalé pour une fenêtre, repérée par sa remise à zéro. */
data class SentAlert(val threshold: Int, val resetsAt: Long?)

/** Notification à afficher. */
data class UsageAlert(
    val profile: String,
    val window: AlertWindow,
    val percentage: Double,
    val resetsAt: Long?,
    val provider: String = DEFAULT_PROVIDER,
    val providerLabel: String = DEFAULT_PROVIDER_LABEL,
)

data class AlertDecision(val alerts: List<UsageAlert>, val sent: Map<String, SentAlert>)

/** La date de remise à zéro peut varier un peu d'un relevé à l'autre pour une même fenêtre. */
private const val SAME_WINDOW_SECONDS = 3600L

/** Clé d'une fenêtre. Celle de Claude reste sans nom d'IA. */
fun alertKey(provider: String, profile: String, window: AlertWindow) =
    if (provider == DEFAULT_PROVIDER) "${window.name}:$profile" else "${window.name}:$provider:$profile"

/**
 * Décide des alertes à envoyer : une par seuil et par fenêtre. Si deux seuils sont franchis d'un coup,
 * seul le plus haut est signalé.
 *
 * @param sent alertes déjà envoyées, par [alertKey]
 * @param now heure actuelle (secondes Unix)
 */
fun decideAlerts(snapshot: UsageSnapshot, settings: AlertSettings, sent: Map<String, SentAlert>, now: Long): AlertDecision {
    val alerts = mutableListOf<UsageAlert>()
    val updated = sent.filterValues { it.resetsAt == null || it.resetsAt > now }.toMutableMap()
    for (profile in snapshot.profiles) {
        for (window in AlertWindow.entries) {
            val limit = when (window) {
                AlertWindow.FIVE_HOUR -> profile.fiveHour
                AlertWindow.SEVEN_DAY -> profile.sevenDay
            }
            val percentage = limit.usedPercentage ?: continue
            // Fenêtre déjà remise à zéro : le pourcentage est celui d'avant.
            if (limit.resetsAt != null && limit.resetsAt <= now) continue

            val key = alertKey(profile.provider, profile.profile, window)
            val thresholds = settings.thresholds(window)
            val previous = updated[key]?.takeIf { sameWindow(it, limit, percentage, thresholds) }
            if (previous == null) updated.remove(key)

            val crossed = listOf(thresholds.first, thresholds.second).filter { percentage >= it }.maxOrNull() ?: continue
            if (previous != null && crossed <= previous.threshold) continue
            alerts += UsageAlert(profile.profile, window, percentage, limit.resetsAt, profile.provider, profile.providerLabel)
            updated[key] = SentAlert(crossed, limit.resetsAt)
        }
    }
    return AlertDecision(alerts, updated)
}

private fun sameWindow(sent: SentAlert, limit: LimitWindow, percentage: Double, thresholds: AlertThresholds): Boolean =
    if (sent.resetsAt != null && limit.resetsAt != null) {
        abs(limit.resetsAt - sent.resetsAt) < SAME_WINDOW_SECONDS
    } else {
        // Sans date, un pourcentage redescendu sous le premier seuil signale une nouvelle fenêtre.
        percentage >= minOf(thresholds.first, thresholds.second)
    }
