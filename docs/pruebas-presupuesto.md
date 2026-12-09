# Guía de prueba del estimador

Abre `index.html` → **Ver pantallas de diseño** → **Estimar presupuesto**. No se necesita una cuenta ni un servidor.

| Caso | Qué probar | Resultado esperado |
| --- | --- | --- |
| Desglose | 8 horas, tarifa 100, gastos 50, recargo 5% | Mano de obra: 800; gastos: 50; base: 850; recargo: 42.50; total: 892.50 MXN |
| Tope opcional | Repite con topes de 800, 892.50 y 1000 MXN | Se excede por 92.50; coincide; sobran 107.50, respectivamente |
| CSV | Calcula, descarga y abre el archivo | El archivo contiene el mismo desglose en MXN |
| Resultado obsoleto | Cambia un monto sin recalcular y después pulsa Limpiar | Se deshabilita la descarga y al limpiar se muestra «Sin calcular» |
| Entrada inválida | Mete un gasto negativo e intenta calcular | El formulario no lo acepta ni permite descargar ese cálculo |

Los datos son ejemplos para verificar la fórmula. El estimador no guarda registros ni aprueba un presupuesto.
