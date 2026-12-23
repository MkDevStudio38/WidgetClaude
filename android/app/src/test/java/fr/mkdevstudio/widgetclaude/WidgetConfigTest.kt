package fr.mkdevstudio.widgetclaude

import fr.mkdevstudio.widgetclaude.widget.GaugeLayout
import fr.mkdevstudio.widgetclaude.widget.WidgetBackground
import fr.mkdevstudio.widgetclaude.widget.WidgetConfig
import fr.mkdevstudio.widgetclaude.widget.WidgetFormat
import fr.mkdevstudio.widgetclaude.widget.WidgetStyle
import fr.mkdevstudio.widgetclaude.widget.WidgetWindow
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

class WidgetConfigTest {
    @Test
    fun defaultStyleIsAllowedForEveryFormat() {
        WidgetFormat.entries.forEach { format ->
            assertTrue(format.name, format.defaultStyle in format.styles)
            assertEquals(WidgetBackground.DARK, WidgetConfig.default(format).background)
        }
    }

    @Test
    fun barsAreOnlyOfferedWhenWide() {
        assertEquals(false, WidgetStyle.BARS in WidgetFormat.SMALL.styles)
        assertEquals(false, WidgetStyle.BARS in WidgetFormat.TALL.styles)
        assertTrue(WidgetStyle.BARS in WidgetFormat.WIDE.styles)
        assertTrue(WidgetStyle.BARS in WidgetFormat.LARGE.styles)
    }

    @Test
    fun sanitizeReplacesAStyleTheSizeCannotShow() {
        val config = WidgetConfig(WidgetStyle.BARS, WidgetWindow.BOTH, "", WidgetBackground.LIGHT)
        val fixed = WidgetConfig.sanitize(config, WidgetFormat.SMALL)
        assertEquals(WidgetFormat.SMALL.defaultStyle, fixed.style)
        assertEquals(WidgetBackground.LIGHT, fixed.background)
    }

    @Test
    fun singleGaugeAlwaysShowsOneWindow() {
        val config = WidgetConfig(WidgetStyle.GAUGE, WidgetWindow.BOTH, "", WidgetBackground.DARK)
        assertEquals(WidgetWindow.FIVE_HOUR, config.effectiveWindow)
        assertEquals(WidgetWindow.SEVEN_DAY, config.copy(window = WidgetWindow.SEVEN_DAY).effectiveWindow)
        assertEquals(WidgetWindow.BOTH, config.copy(style = WidgetStyle.DOUBLE_GAUGE, window = WidgetWindow.FIVE_HOUR).effectiveWindow)
    }

    @Test
    fun ringLayoutDependsOnTheSettingNotOnTheRefresh() {
        val auto = WidgetConfig(WidgetStyle.DOUBLE_GAUGE, WidgetWindow.BOTH, "", WidgetBackground.DARK)
        assertTrue(auto.nested(WidgetFormat.SMALL))
        assertEquals(false, auto.nested(WidgetFormat.WIDE))
        assertTrue(auto.copy(layout = GaugeLayout.NESTED).nested(WidgetFormat.WIDE))
        assertEquals(false, auto.copy(layout = GaugeLayout.SEPARATE).nested(WidgetFormat.SMALL))
    }
}
