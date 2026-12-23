package fr.mkdevstudio.widgetclaude.data

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test
import java.time.Instant
import java.time.ZoneId

class UsageSnapshotTest {
    @Test
    fun parsesRelayResponse() {
        val json = """
            {"server_time":1797515518,"profiles":[
              {"profile":"Perso","five_hour":{"used_percentage":73.5,"resets_at":1797519116},
               "seven_day":{"used_percentage":41.2,"resets_at":1797915516},
               "session":{"cost_usd":0.42,"context_tokens":16700,"model":"Opus"},
               "client_version":"2.1.300","received_at":1797515516},
              {"profile":"Pro","five_hour":{"used_percentage":null,"resets_at":null},
               "seven_day":{"used_percentage":5,"resets_at":null},
               "session":{"cost_usd":null,"context_tokens":null,"model":null},
               "client_version":null,"received_at":1797515000}
            ]}
        """.trimIndent()

        val snapshot = UsageSnapshot.parse(json)

        assertEquals(2, snapshot.profiles.size)
        val perso = snapshot.profiles[0]
        assertEquals("Perso", perso.profile)
        assertEquals(73.5, perso.fiveHour.usedPercentage!!, 0.001)
        assertEquals(1797519116L, perso.fiveHour.resetsAt)
        assertEquals(16700L, perso.contextTokens)
        assertEquals("Opus", perso.model)
        val pro = snapshot.profiles[1]
        assertNull(pro.fiveHour.usedPercentage)
        assertNull(pro.model)
        assertEquals(5.0, pro.sevenDay.usedPercentage!!, 0.001)
    }

    @Test
    fun parsesTheProvider() {
        val snapshot = UsageSnapshot.parse(
            """{"server_time":1,"profiles":[
              {"profile":"Principal"},
              {"provider":"chatgpt","provider_label":"ChatGPT","profile":"Principal","seven_day":{"used_percentage":60,"resets_at":null}}
            ]}""",
        )

        assertEquals("claude" to "Claude", snapshot.profiles[0].let { it.provider to it.providerLabel })
        assertEquals("chatgpt" to "ChatGPT", snapshot.profiles[1].let { it.provider to it.providerLabel })
        assertNull(snapshot.profiles[1].fiveHour.usedPercentage)
    }

    @Test
    fun levels() {
        assertEquals(Level.NONE, levelOf(null))
        assertEquals(Level.LOW, levelOf(69.9))
        assertEquals(Level.MEDIUM, levelOf(70.0))
        assertEquals(Level.HIGH, levelOf(90.0))
    }

    @Test
    fun formatting() {
        val zone = ZoneId.of("Europe/Paris")
        val now = Instant.parse("2026-12-17T13:00:00Z")
        assertEquals("73 %", formatPercent(73.9))
        assertEquals("—", formatPercent(null))
        assertEquals("à 15:30", formatReset(Instant.parse("2026-12-17T14:30:00Z").epochSecond, zone, now))
        assertEquals("il y a 5 min", formatAgo(now.epochSecond - 300, now))
        assertEquals("il y a 2 h", formatAgo(now.epochSecond - 7300, now))
    }
}
