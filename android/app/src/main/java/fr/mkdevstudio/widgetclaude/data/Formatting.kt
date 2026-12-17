package fr.mkdevstudio.widgetclaude.data

import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.time.temporal.ChronoUnit
import java.util.Locale
import kotlin.math.floor

private val FRENCH = Locale.FRENCH
private val TIME = DateTimeFormatter.ofPattern("HH:mm", FRENCH)
private val DAY_TIME = DateTimeFormatter.ofPattern("EEE HH:mm", FRENCH)

/** « 73 % », ou « — » sans donnée. */
fun formatPercent(value: Double?): String = if (value == null) "—" else "${floor(value).toInt()} %"

/** « à 15:51 » aujourd'hui, sinon « lun. 05:58 ». */
fun formatReset(epochSeconds: Long?, zone: ZoneId = ZoneId.systemDefault(), now: Instant = Instant.now()): String {
    if (epochSeconds == null) return "—"
    val reset = Instant.ofEpochSecond(epochSeconds).atZone(zone)
    val today = now.atZone(zone).toLocalDate()
    return if (reset.toLocalDate() == today) "à " + reset.format(TIME) else reset.format(DAY_TIME)
}

/** « à l'instant », « il y a 12 min », « il y a 3 h », « il y a 2 j ». */
fun formatAgo(epochSeconds: Long?, now: Instant = Instant.now()): String {
    if (epochSeconds == null) return "jamais"
    val minutes = ChronoUnit.MINUTES.between(Instant.ofEpochSecond(epochSeconds), now).coerceAtLeast(0)
    return when {
        minutes < 1 -> "à l'instant"
        minutes < 60 -> "il y a $minutes min"
        minutes < 1440 -> "il y a ${minutes / 60} h"
        else -> "il y a ${minutes / 1440} j"
    }
}
