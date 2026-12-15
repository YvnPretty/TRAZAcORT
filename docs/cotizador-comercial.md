# Cotizador comercial

Ruta: **Administrador → Cotizador**. Calcula automáticamente al cambiar horas, tarifas, complejidad, costos indirectos o margen.

1. Costo directo = suma de horas × tarifa por rol.
2. Costo ajustado = costo directo × factor (baja 1.00, media 1.15, alta 1.30).
3. Costos indirectos = costo ajustado × porcentaje de indirectos.
4. Precio antes de impuestos = (costo ajustado + indirectos) ÷ (1 − margen).
5. Utilidad proyectada = precio − costo total estimado.

El ejemplo del profesor reproduce 370 h, $111,000 de costo directo, $127,650 ajustado,
$12,765 de indirectos, $46,805 de utilidad y $187,220 MXN antes de impuestos. No representa horas reales del equipo ni utilidades realizadas.

Los resultados son una simulación: no se guardan, no envían una cotización ni registran facturas o cobros. No sustituye el presupuesto interno del cliente. La estimación usa MXN; la conversión de divisas corresponde al módulo financiero existente.
