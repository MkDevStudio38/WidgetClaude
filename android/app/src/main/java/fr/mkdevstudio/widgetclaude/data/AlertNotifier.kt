package fr.mkdevstudio.widgetclaude.data

import android.annotation.SuppressLint
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import androidx.core.app.NotificationChannelCompat
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import fr.mkdevstudio.widgetclaude.MainActivity
import fr.mkdevstudio.widgetclaude.R
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock

/** Compare les chiffres reçus aux seuils choisis et affiche les notifications. */
object AlertNotifier {
    private const val CHANNEL = "seuils"
    private const val NOTIFICATION_ID = 1

    /** Deux actualisations simultanées ne doivent pas envoyer deux fois la même alerte. */
    private val mutex = Mutex()

    /** Les notifications de l'application, et celles du canal des alertes, sont-elles permises ? */
    fun allowed(context: Context): Boolean {
        val manager = NotificationManagerCompat.from(context)
        val channel = manager.getNotificationChannelCompat(CHANNEL)
        return manager.areNotificationsEnabled() && channel?.importance != NotificationManagerCompat.IMPORTANCE_NONE
    }

    suspend fun check(context: Context, snapshot: UsageSnapshot) = mutex.withLock {
        val store = AlertStore(context)
        val settings = store.settings.first()
        // Notifications bloquées : rien n'est noté comme envoyé, l'alerte partira une fois l'autorisation donnée.
        if (!settings.enabled || !allowed(context)) return@withLock
        val now = System.currentTimeMillis() / 1000
        val sent = store.sent()
        val decision = decideAlerts(snapshot, settings, sent, now)
        if (decision.sent != sent) store.saveSent(decision.sent)
        decision.alerts.forEach { alert ->
            // Le nom du profil ne sert que si cette IA en a plusieurs.
            show(context, alert, snapshot.profiles.count { it.provider == alert.provider } > 1, now)
        }
    }

    @SuppressLint("MissingPermission") // Vérifié par allowed() juste avant.
    private fun show(context: Context, alert: UsageAlert, withProfile: Boolean, now: Long) {
        val manager = NotificationManagerCompat.from(context)
        manager.createNotificationChannel(
            NotificationChannelCompat.Builder(CHANNEL, NotificationManagerCompat.IMPORTANCE_DEFAULT)
                .setName(context.getString(R.string.alert_channel_name))
                .setDescription(context.getString(R.string.alert_channel_description))
                .build(),
        )
        val open = PendingIntent.getActivity(
            context,
            0,
            Intent(context, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
        )
        val builder = NotificationCompat.Builder(context, CHANNEL)
            .setSmallIcon(R.drawable.ic_notification)
            .setContentTitle(alertTitle(alert, withProfile))
            .setContentText(alertText(alert))
            .setContentIntent(open)
            .setAutoCancel(true)
        // Elle disparaît d'elle-même à la remise à zéro.
        alert.resetsAt?.let { builder.setTimeoutAfter((it - now) * 1000) }
        // Même étiquette pour une même fenêtre : le second seuil remplace le premier.
        manager.notify(alertKey(alert.provider, alert.profile, alert.window), NOTIFICATION_ID, builder.build())
    }
}

/** « Claude (Perso) : 73 % des 5 heures ». */
internal fun alertTitle(alert: UsageAlert, withProfile: Boolean): String {
    val name = if (withProfile) "${alert.providerLabel} (${alert.profile})" else alert.providerLabel
    val window = when (alert.window) {
        AlertWindow.FIVE_HOUR -> "des 5 heures"
        AlertWindow.SEVEN_DAY -> "de la semaine"
    }
    return "$name : ${formatPercent(alert.percentage)} $window"
}

internal fun alertText(alert: UsageAlert): String =
    if (alert.resetsAt == null) "Tu approches de la limite." else "Remise à zéro ${formatReset(alert.resetsAt)}"
