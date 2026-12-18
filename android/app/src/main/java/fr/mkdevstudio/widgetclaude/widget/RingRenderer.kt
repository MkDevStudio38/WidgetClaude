package fr.mkdevstudio.widgetclaude.widget

import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.RectF
import androidx.core.graphics.createBitmap

/**
 * Dessine des anneaux de progression (Glance n'a pas de jauge circulaire) : un anneau par seuil,
 * du plus grand au plus petit, chacun avec sa piste et son arc coloré, départ en haut, sens horaire.
 */
object RingRenderer {
    data class Ring(val fraction: Float, val color: Int)

    fun render(sizePx: Int, rings: List<Ring>, trackColor: Int, strokePx: Float, gapPx: Float): Bitmap {
        val size = sizePx.coerceIn(16, 600)
        val bitmap = createBitmap(size, size)
        val canvas = Canvas(bitmap)
        val paint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            style = Paint.Style.STROKE
            strokeWidth = strokePx
            strokeCap = Paint.Cap.ROUND
        }
        rings.forEachIndexed { index, ring ->
            val inset = strokePx / 2f + index * (strokePx + gapPx)
            val rect = RectF(inset, inset, size - inset, size - inset)
            if (rect.width() <= 0f) return@forEachIndexed
            paint.color = trackColor
            canvas.drawArc(rect, 0f, 360f, false, paint)
            val sweep = 360f * ring.fraction.coerceIn(0f, 1f)
            if (sweep > 0f) {
                paint.color = ring.color
                canvas.drawArc(rect, -90f, sweep, false, paint)
            }
        }
        return bitmap
    }
}
