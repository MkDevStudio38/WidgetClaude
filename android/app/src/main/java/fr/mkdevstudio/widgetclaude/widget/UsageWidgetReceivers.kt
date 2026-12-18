package fr.mkdevstudio.widgetclaude.widget

import android.content.Context
import androidx.glance.appwidget.GlanceAppWidget
import androidx.glance.appwidget.GlanceAppWidgetReceiver
import fr.mkdevstudio.widgetclaude.data.RefreshWorker
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch

/** Un récepteur par taille : chacun apparaît séparément dans le sélecteur de widgets d'Android. */
abstract class BaseUsageWidgetReceiver(val format: WidgetFormat) : GlanceAppWidgetReceiver() {
    override val glanceAppWidget: GlanceAppWidget = UsageWidget(format)

    override fun onEnabled(context: Context) {
        super.onEnabled(context)
        RefreshWorker.schedule(context)
        RefreshWorker.refreshNow(context)
    }

    override fun onDeleted(context: Context, appWidgetIds: IntArray) {
        super.onDeleted(context, appWidgetIds)
        val pending = goAsync()
        CoroutineScope(Dispatchers.IO).launch {
            try {
                WidgetConfigStore(context).delete(appWidgetIds)
            } finally {
                pending.finish()
            }
        }
    }

    companion object {
        fun formatOf(className: String?): WidgetFormat = when (className) {
            UsageWidget1x1Receiver::class.java.name -> WidgetFormat.SMALL
            UsageWidget2x1Receiver::class.java.name -> WidgetFormat.WIDE
            UsageWidget1x2Receiver::class.java.name -> WidgetFormat.TALL
            else -> WidgetFormat.LARGE
        }

        fun receiverOf(format: WidgetFormat): Class<out BaseUsageWidgetReceiver> = when (format) {
            WidgetFormat.SMALL -> UsageWidget1x1Receiver::class.java
            WidgetFormat.WIDE -> UsageWidget2x1Receiver::class.java
            WidgetFormat.TALL -> UsageWidget1x2Receiver::class.java
            WidgetFormat.LARGE -> UsageWidgetReceiver::class.java
        }
    }
}

/** 2×2 : garde le nom du premier widget pour que les widgets déjà posés continuent de fonctionner. */
class UsageWidgetReceiver : BaseUsageWidgetReceiver(WidgetFormat.LARGE)
class UsageWidget1x1Receiver : BaseUsageWidgetReceiver(WidgetFormat.SMALL)
class UsageWidget2x1Receiver : BaseUsageWidgetReceiver(WidgetFormat.WIDE)
class UsageWidget1x2Receiver : BaseUsageWidgetReceiver(WidgetFormat.TALL)
