package fr.mkdevstudio.widgetclaude

import android.appwidget.AppWidgetManager
import android.content.ComponentName
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import fr.mkdevstudio.widgetclaude.data.RefreshWorker
import fr.mkdevstudio.widgetclaude.ui.MainScreen
import fr.mkdevstudio.widgetclaude.ui.WidgetClaudeTheme
import android.content.Intent
import fr.mkdevstudio.widgetclaude.widget.BaseUsageWidgetReceiver
import fr.mkdevstudio.widgetclaude.widget.WidgetConfigActivity
import fr.mkdevstudio.widgetclaude.widget.WidgetFormat

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        RefreshWorker.schedule(this)
        setContent {
            WidgetClaudeTheme {
                MainScreen(onPinWidget = ::pinWidget, placedWidgets = ::placedWidgets, onConfigure = ::configure)
            }
        }
    }

    /** Propose d'ajouter le widget sur l'écran d'accueil (si le lanceur le permet). */
    private fun pinWidget(format: WidgetFormat): Boolean {
        val manager = getSystemService(AppWidgetManager::class.java) ?: return false
        if (!manager.isRequestPinAppWidgetSupported) return false
        return manager.requestPinAppWidget(ComponentName(this, BaseUsageWidgetReceiver.receiverOf(format)), null, null)
    }

    /** Widgets déjà posés : identifiant et taille. */
    private fun placedWidgets(): List<Pair<Int, WidgetFormat>> {
        val manager = AppWidgetManager.getInstance(this)
        return WidgetFormat.entries.flatMap { format ->
            manager.getAppWidgetIds(ComponentName(this, BaseUsageWidgetReceiver.receiverOf(format))).map { it to format }
        }
    }

    private fun configure(appWidgetId: Int) {
        startActivity(Intent(this, WidgetConfigActivity::class.java).putExtra(AppWidgetManager.EXTRA_APPWIDGET_ID, appWidgetId))
    }
}
