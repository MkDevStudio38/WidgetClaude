package fr.mkdevstudio.widgetclaude.data

import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

class AlertsTest {
    private val now = 1_797_500_000L
    private val reset = now + 7200
    private val settings = AlertSettings(enabled = true)

    private fun snapshot(fiveHour: Double?, resetsAt: Long? = reset, sevenDay: Double? = 10.0, profile: String = "Perso") =
        UsageSnapshot(
            now,
            listOf(ProfileUsage(profile, LimitWindow(fiveHour, resetsAt), LimitWindow(sevenDay, now + 400_000), null, null, null, now)),
        )

    private fun decide(snapshot: UsageSnapshot, sent: Map<String, SentAlert> = emptyMap(), at: Long = now, with: AlertSettings = settings) =
        decideAlerts(snapshot, with, sent, at)

    @Test
    fun nothingBelowFirstThreshold() {
        val decision = decide(snapshot(69.9))
        assertTrue(decision.alerts.isEmpty())
        assertTrue(decision.sent.isEmpty())
    }

    @Test
    fun oneAlertPerThreshold() {
        val first = decide(snapshot(70.0))
        assertEquals(1, first.alerts.size)
        assertEquals(AlertWindow.FIVE_HOUR, first.alerts[0].window)

        val same = decide(snapshot(85.0), first.sent)
        assertTrue(same.alerts.isEmpty())

        val second = decide(snapshot(91.0), same.sent)
        assertEquals(91.0, second.alerts.single().percentage, 0.001)
        assertTrue(decide(snapshot(99.0), second.sent).alerts.isEmpty())
    }

    @Test
    fun bothThresholdsAtOnceGiveOneAlert() {
        val decision = decide(snapshot(95.0))
        assertEquals(1, decision.alerts.size)
        assertEquals(90, decision.sent.values.single().threshold)
    }

    @Test
    fun newWindowRearms() {
        val sent = decide(snapshot(95.0)).sent
        val later = reset + 60
        val next = decide(snapshot(72.0, later + 18_000), sent, later)
        assertEquals(1, next.alerts.size)
        assertEquals(70, next.sent.values.single().threshold)
    }

    @Test
    fun smallResetDriftIsTheSameWindow() {
        val sent = decide(snapshot(75.0)).sent
        assertTrue(decide(snapshot(76.0, reset + 45), sent).alerts.isEmpty())
    }

    @Test
    fun percentageOfAFinishedWindowIsIgnored() {
        assertTrue(decide(snapshot(95.0), at = reset).alerts.isEmpty())
    }

    @Test
    fun withoutResetDateRearmsWhenUsageDrops() {
        val sent = decide(snapshot(75.0, null)).sent
        assertTrue(decide(snapshot(80.0, null), sent).alerts.isEmpty())
        val dropped = decide(snapshot(3.0, null), sent)
        assertEquals(1, decide(snapshot(71.0, null), dropped.sent).alerts.size)
    }

    @Test
    fun windowsAndProfilesAreIndependent() {
        val both = decide(snapshot(75.0, sevenDay = 92.0))
        assertEquals(listOf(AlertWindow.FIVE_HOUR, AlertWindow.SEVEN_DAY), both.alerts.map { it.window })
        assertEquals(1, decide(snapshot(75.0, profile = "Pro"), both.sent).alerts.size)
    }

    @Test
    fun sameProfileNameOnTwoProvidersGivesTwoAlerts() {
        val claude = snapshot(75.0).profiles.single()
        val chatGpt = claude.copy(provider = "chatgpt", providerLabel = "ChatGPT")
        val decision = decide(UsageSnapshot(now, listOf(claude, chatGpt)))
        assertEquals(setOf("FIVE_HOUR:Perso", "FIVE_HOUR:chatgpt:Perso"), decision.sent.keys)
        assertEquals(listOf("Claude", "ChatGPT"), decision.alerts.map { it.providerLabel })
        assertEquals("ChatGPT : 75 % des 5 heures", alertTitle(decision.alerts[1], withProfile = false))
    }

    @Test
    fun usesTheThresholdsOfEachWindow() {
        val custom = settings.copy(fiveHour = AlertThresholds(50, 50), sevenDay = AlertThresholds(80, 95))
        val decision = decide(snapshot(50.0, sevenDay = 79.0), with = custom)
        assertEquals(AlertWindow.FIVE_HOUR, decision.alerts.single().window)
        assertTrue(decide(snapshot(99.0, sevenDay = 79.0), decision.sent, with = custom).alerts.isEmpty())
    }

    @Test
    fun missingPercentageKeepsMemory() {
        val sent = decide(snapshot(75.0)).sent
        assertEquals(sent, decide(snapshot(null, null), sent).sent)
    }

    @Test
    fun sentAlertsSurviveStorage() {
        val sent = mapOf("FIVE_HOUR:Perso" to SentAlert(70, reset), "SEVEN_DAY:Pro" to SentAlert(90, null))
        assertEquals(sent, parseSent(sentToJson(sent)))
    }

    @Test
    fun wording() {
        val alert = UsageAlert("Perso", AlertWindow.FIVE_HOUR, 73.9, null)
        assertEquals("Claude : 73 % des 5 heures", alertTitle(alert, withProfile = false))
        assertEquals("Claude (Perso) : 73 % des 5 heures", alertTitle(alert, withProfile = true))
    }
}
