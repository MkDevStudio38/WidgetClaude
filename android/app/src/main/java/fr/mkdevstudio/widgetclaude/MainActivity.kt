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
import fr.mkdevstudio.widgetclaude.widget.UsageWidgetReceiver

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        RefreshWorker.schedule(this)
        setContent {
            WidgetClaudeTheme {
                MainScreen(onPinWidget = ::pinWidget)
            }
        }
    }

    /** Propose d'ajouter le widget sur l'écran d'accueil (si le lanceur le permet). */
    private fun pinWidget(): Boolean {
        val manager = getSystemService(AppWidgetManager::class.java) ?: return false
        if (!manager.isRequestPinAppWidgetSupported) return false
        return manager.requestPinAppWidget(ComponentName(this, UsageWidgetReceiver::class.java), null, null)
    }
}
